<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Events {
	public const UNVERIFIED_REFUND = 'Erstattungsreferenz nicht nachgewiesen';
	private static array $pending_rates = array();
	private static array $guest_refunds = array();

	public static function remember_rates( $booking, $rooms, $rates ): void {
		// VikBooking assigns the new ID to this same object after the hook.
		self::$pending_rates = array( $booking, $rates );
	}

	public static function before_invoice( $booking, $args ): void {
		self::archive_invoice( (int) ( $booking['id'] ?? 0 ) );
	}

	private static function archive_invoice( int $booking, ?int $history = null, string $label = '', array $lines = array() ): void {
		if ( $booking < 1 ) {
			return;
		}
		try {
			$rows = VikBooking::invoices( $booking );
			if ( ! $rows && ! $history ) {
				return;
			}
			if ( count( $rows ) !== 1 || ( $history && '#' . $rows[0]['number'] !== $label ) ) {
				throw new \RuntimeException();
			}
			$row = $rows[0];
			Documents::store( VikBooking::invoice_path( $row['file_name'] ), $row, $history ?? Journal::invoice_history( $row ), $lines );
		} catch ( \Throwable $error ) {
			error_log( 'Krone Finance: Rechnungsarchivierung prüfen, Buchung #' . $booking );
		}
	}

	public const TYPES = array(
		'NC' => 'Neue Buchung', 'NP' => 'Neue Buchung (ausstehend)', 'NB' => 'Backend-Buchung',
		'NO' => 'OTA-Buchung', 'AN' => 'App-Buchung', 'MW' => 'Kundenänderung',
		'MB' => 'Backend-Änderung', 'MC' => 'OTA-Änderung', 'AM' => 'App-Änderung',
		'UE' => 'Zusatzleistungen', 'UR' => 'Zimmerupgrade', 'CW' => 'Kundenstorno',
		'CC' => 'OTA-Storno', 'CB' => 'Backend-Storno', 'CA' => 'Automatisches Storno',
		'AR' => 'App-Storno', 'RZ' => 'Nichtanreise', 'P0' => 'Erstzahlung',
		'PN' => 'Weitere Zahlung', 'PU' => 'Zahlbetrag manuell geändert',
		'RF' => 'Erstattung erfasst', 'RU' => 'Erstattung manuell geändert',
		'PB' => 'Zahlbarer Betrag geändert', 'PO' => 'OTA-Auszahlungsmeldung',
		'BI' => 'Rechnungsereignis',
	);

	public static function capture( $record, $previous = null ): void {
		if ( ! isset( self::TYPES[ $record->type ?? '' ] ) ) {
			return;
		}
		if ( in_array( $record->type, array( 'NC', 'NP', 'NB', 'NO', 'AN' ), true ) ) {
			try {
				$rates = array();
				if ( self::$pending_rates && (int) ( self::$pending_rates[0]->id ?? 0 ) === (int) $record->idorder ) {
					$rates = self::$pending_rates[1];
					self::$pending_rates = array();
				}
				CancellationSnapshot::capture( $record, $rates );
			} catch ( \Throwable $error ) {
				error_log( 'Krone Finance: Stornierungsbedingungen für Historieneintrag ' . (int) $record->id . ' prüfen.' );
			}
		}
		// BI precedes the final native update. Ignore driver notifications without a number.
		if ( 'BI' === $record->type && str_starts_with( (string) $record->descr, '#' ) ) {
			$id = (int) $record->idorder;
			$history = (int) $record->id;
			$label = (string) $record->descr;
			$lines = DocumentLines::snapshot( $id, $record->total ?? null );
			add_action( 'shutdown', static function () use ( $id, $history, $label, $lines ) {
				self::archive_invoice( $id, $history, $label, $lines );
			} );
		}
		try {
			// Read persisted decimals rather than the hook's floating-point values.
			$rows = VikBooking::history( (int) $record->id );
			if ( ! $rows ) {
				throw new \RuntimeException();
			}
			$entry = self::entry( $rows[0], false, $previous );
			$booking = $entry['booking_id'];
			if ( 'RF' === $entry['event_type'] && isset( self::$guest_refunds[ $booking ] ) &&
				! $entry['transaction_reference'] && ! $entry['provider'] ) {
				$context = self::$guest_refunds[ $booking ];
				unset( self::$guest_refunds[ $booking ] );
				$entry = StripeRefund::native_receipt( $entry, $context );
			}
			if ( ! Journal::save( $entry ) || 'recorded' !== $entry['status'] ) {
				return;
			}
		} catch ( \Throwable $error ) {
			error_log( 'Krone Finance: Historieneintrag ' . (int) $record->id . ' konnte nicht protokolliert werden.' );
			return;
		}
		if ( ! in_array( $entry['event_type'], array( 'CW', 'CB' ), true ) || 'local' !== wp_get_environment_type() ) {
			return;
		}
		try {
			if ( 'CW' === $entry['event_type'] ) {
				$context = StripeRefund::guest_context( $booking );
				if ( ! $context ) {
					return;
				}
				self::$guest_refunds[ $booking ] = $context;
				add_action( 'shutdown', static function () use ( $booking ) {
					$context = self::$guest_refunds[ $booking ] ?? null;
					unset( self::$guest_refunds[ $booking ] );
					if ( $context ) {
						StripeRefund::guest_remainder( $booking, $context );
					}
				} );
			} elseif ( is_admin() ) {
				// Let VikBooking finish releasing the room before starting a separate refund transaction.
				add_action( 'shutdown', static function () use ( $booking ) {
					StripeRefund::backend_cancellation( $booking );
				} );
			}
		} catch ( \Throwable $error ) {
			// Never abort the native booking or expose transaction data in the log.
			error_log( 'Krone Finance: Stornoabgleich für Buchung #' . $booking . ' prüfen.' );
		}
	}

	public static function import(): int {
		$count = 0;
		foreach ( VikBooking::history() as $row ) {
			if ( isset( self::TYPES[ $row['type'] ] ) && Journal::save( self::entry( $row, true ) ) ) {
				++$count;
			}
		}
		return $count;
	}

	public static function entry( array $row, bool $import, $previous = null ): array {
		$type = $row['type'];
		$data = json_decode( (string) $row['data'], true );
		$info = array( 'import' => $import );
		$issues = array();
		$currency = $row['chcurrency'] ?: $row['configured_currency'];
		if ( ! $row['chcurrency'] ) {
			$info['currency_config'] = true;
		}
		if ( ! preg_match( '/^[A-Z]{3}$/D', (string) $currency ) ) {
			$currency = null;
			$issues[] = 'Währung fehlt';
		}
		$total = Finance::cents( $row['total'] );
		$paid  = Finance::cents( $row['totpaid'] );
		if ( null === $total || null === $paid ) {
			$issues[] = 'Unvollständige Summen';
		}
		$old = (array) $previous;
		if ( ! $import && (int) ( $old['id'] ?? 0 ) === (int) $row['idorder'] ) {
			$row['previous_total'] = $old['total'] ?? $row['previous_total'];
			$row['previous_paid']  = $old['totpaid'] ?? $row['previous_paid'];
		} elseif ( ! empty( $row['previous_id'] ) ) {
			$info['previous_history'] = (int) $row['previous_id'];
		} elseif ( ! in_array( $type, array( 'NC', 'NP', 'NB', 'NO', 'AN' ), true ) ) {
			$issues[] = 'Vorheriger Stand fehlt';
		}
		$amount = null;
		$provider = null;
		$reference = null;
		$parent = null;
		if ( in_array( $type, array( 'P0', 'PN', 'RF', 'PU', 'RU' ), true ) ) {
			$amount = Finance::cents( $data['amount_paid'] ?? null );
			$driver = $data['driver'] ?? '';
			if ( is_string( $driver ) && preg_match( '/^[a-zA-Z0-9_.-]{1,64}$/D', $driver ) ) {
				$provider = $driver;
			}
			$ref = $data['payment_intent'] ?? null;
			if ( is_string( $ref ) && preg_match( '/^pi_[A-Za-z0-9_]{1,188}$/D', $ref ) && ! str_contains( $ref, '_secret_' ) ) {
				$reference = $ref;
			}
			if ( ! empty( $data['future_usage'] ) || ! empty( $data['damage_deposit'] ) ||
				( is_string( $ref ) && str_starts_with( $ref, 'seti_' ) ) ||
				( isset( $data['status'] ) && 'succeeded' !== $data['status'] ) ) {
				$issues[] = 'Kein eindeutiger Zahlungserfolg';
				$amount = null;
			}
			if ( in_array( $type, array( 'PU', 'RU' ), true ) ) {
				$issues[] = 'Manuelle Änderung, kein Transaktionsnachweis';
			} elseif ( 'RF' === $type ) {
				if ( isset( $data['kf_refund'] ) && is_string( $data['kf_refund'] ) && $reference && 'stripe.php' === $provider ) {
					$parent = RefundOperations::parent_payment( $data['kf_refund'], $row, $reference, $currency, $amount );
				}
				if ( ! $parent ) {
					$issues[] = self::UNVERIFIED_REFUND;
				}
			} elseif ( ! $reference ) {
				$issues[] = 'Zahlungsreferenz fehlt';
			}
			if ( null === $amount || $amount <= 0 ) {
				$issues[] = 'Betrag prüfen';
			}
		}
		if ( 'BI' === $type && preg_match( '/^#([A-Za-z0-9.\/_ -]{1,80})$/D', (string) $row['invoice_label'], $match ) ) {
			$info['invoice'] = $match[1];
		}
		$info['issues'] = $issues;
		return array(
			'event_key' => 'vbo:history:' . (int) $row['id'],
			'booking_id' => (int) $row['idorder'],
			'history_id' => (int) $row['id'],
			'event_type' => $type,
			'source' => in_array( $type, array( 'MC', 'CC', 'NO', 'PO' ), true ) ? 'VCM' : 'VikBooking',
			'occurred_at' => $row['dt'],
			'recorded_at' => gmdate( 'Y-m-d H:i:s' ),
			'user_id' => $import ? null : ( get_current_user_id() ?: null ),
			'previous_total' => Finance::cents( $row['previous_total'] ),
			'current_total' => $total,
			'previous_paid' => Finance::cents( $row['previous_paid'] ),
			'current_paid' => $paid,
			'amount_minor' => $amount,
			'currency' => $currency,
			'provider' => $provider,
			'transaction_reference' => $reference,
			'parent_event_id' => $parent,
			'status' => $issues ? 'review' : 'recorded',
			'details' => wp_json_encode( $info ),
		);
	}
}
