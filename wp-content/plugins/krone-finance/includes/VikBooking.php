<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class VikBooking {
	/** Called inside the refund transaction with the booking row locked. */
	public static function record_refund( array $before, array $operation, bool $external = false ): void {
		$id = (int) $before['id'];
		$amount = (int) $operation['amount_minor'];
		$update = (object) array(
			'id'      => $id,
			'totpaid' => number_format( ( Finance::cents( $before['totpaid'] ) - $amount ) / 100, 2, '.', '' ),
			'refund'  => number_format( ( Finance::cents( $before['refund'] ?? 0 ) + $amount ) / 100, 2, '.', '' ),
		);
		if ( ! \JFactory::getDbo()->updateObject( '#__vikbooking_orders', $update, 'id' ) ) {
			throw new \RuntimeException( 'Zahlungsstand konnte nicht gespeichert werden.' );
		}
		$history = \VikBooking::getBookingHistoryInstance( $id );
		$history->setPrevBooking( $before );
		$history->setBookingInfo( array_replace( $before, (array) $update ) );
		$history->setExtraData( array(
			'amount_paid'    => number_format( $amount / 100, 2, '.', '' ),
			'driver'         => 'stripe.php',
			'payment_intent' => $operation['payment_intent'],
			'kf_refund'      => $operation['request_key'],
		) );
		$label = $external ? 'Krone Finance · Stripe-Sandbox · Externe Erstattung lokal übernommen' : 'Krone Finance · Stripe-Sandbox';
		if ( $external && 0 === (int) $operation['approved_by'] ) {
			$label = 'Krone Finance · Stripe-Sandbox · Externe Erstattung automatisch lokal übernommen (System)';
		} elseif ( 0 === (int) $operation['approved_by'] ) {
			$label = 'Krone Finance · Stripe-Sandbox · Automatische Rückerstattung (System)';
		}
		if ( ! $history->store( 'RF', $label ) ) {
			throw new \RuntimeException( 'Erstattungshistorie konnte nicht gespeichert werden.' );
		}
	}

	public static function preview_recipient( array $doc ): string {
		$customer = \VikBooking::getCPinInstance()->getCustomerFromBooking( (int) $doc['booking_id'] );
		if ( empty( $customer['id'] ) || (int) $customer['id'] !== (int) $doc['customer_id'] ) {
			throw new \DomainException( 'Empfänger nicht eindeutig zugeordnet.' );
		}
		$company = trim( (string) ( $customer['company'] ?? '' ) );
		$name = trim( $customer['first_name'] . ' ' . $customer['last_name'] );
		if ( ( '' === $company && '' === $name ) || empty( $customer['address'] ) || empty( $customer['city'] ) ) {
			throw new \DomainException( 'Die aktuelle Empfängeranschrift ist unvollständig.' );
		}
		$rows = array(
			$company, $name, $customer['address'], trim( $customer['zip'] . ' ' . $customer['city'] ),
			$customer['country_name'] ?? $customer['country'] ?? '',
		);
		return implode( "\n", array_filter( array_map( 'sanitize_text_field', $rows ) ) );
	}

	/** Current branding for a draft. Do not infer the original invoice recipient. */
	public static function pdf_resources(): array {
		if ( ! class_exists( \VikBooking::class ) || ! defined( 'VBO_SITE_PATH' ) || ! defined( 'VBO_ADMIN_PATH' ) ) {
			throw new \RuntimeException( 'VikBooking ist nicht verfügbar.' );
		}
		if ( ! class_exists( \TCPDF::class ) ) {
			$library = VBO_SITE_PATH . '/helpers/tcpdf/tcpdf.php';
			if ( ! is_readable( $library ) ) {
				throw new \RuntimeException( 'TCPDF ist nicht verfügbar.' );
			}
			require_once $library;
		}
		$company = preg_replace( '~<br\s*/?>|</p>~i', "\n", \VikBooking::getInvoiceCompanyInfo() );
		$company = trim( html_entity_decode( wp_strip_all_tags( $company ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( '' === $company ) {
			throw new \RuntimeException( 'Ausstellerangaben in VikBooking fehlen.' );
		}
		$logo = '';
		$name = (string) \VikBooking::getSiteLogo();
		if ( '' !== $name && basename( $name ) === $name ) {
			foreach ( array( VBO_ADMIN_PATH, VBO_SITE_PATH ) as $base ) {
				$file = $base . '/resources/' . $name;
				if ( is_file( $file ) && is_readable( $file ) ) {
					$logo = $file;
					break;
				}
			}
		}
		$values = get_option( 'krone_finance_issuer', array() );
		$details = array();
		foreach ( array( 'operator' => 'Betreiber', 'vat_id' => 'USt-IdNr.' ) as $key => $label ) {
			if ( '' !== ( $values[ $key ] ?? '' ) ) {
				$details[] = $label . ': ' . $values[ $key ];
			}
		}
		$issuer = implode( ' · ', $details );
		return compact( 'company', 'logo', 'issuer' );
	}

	public static function invoices( int $booking = 0 ): array {
		global $wpdb;
		$base = $wpdb->prefix . 'vikbooking_';
		$where = $booking ? $wpdb->prepare( 'i.idorder = %d', $booking ) : 'i.idorder > 0';
		$rows = $wpdb->get_results(
			"SELECT i.id,i.idorder,i.idcustomer,i.number,i.file_name,i.created_on,i.for_date,o.channel
			FROM {$base}invoices i LEFT JOIN {$base}orders o ON o.id=i.idorder WHERE $where",
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Rechnungsdaten nicht verfügbar.' );
		}
		return $rows;
	}

	public static function invoice_path( string $name ): string {
		if ( ! $name || basename( $name ) !== $name || ! str_ends_with( $name, '.pdf' ) ) {
			throw new \RuntimeException( 'Ungültige PDF-Referenz.' );
		}
		if ( class_exists( 'VBOModelMediafiles' ) ) {
			$model = new \VBOModelMediafiles();
			$base = $model->getAboveRootBasePath();
			if ( ! $base || is_dir( $base . DIRECTORY_SEPARATOR . VBO_ABOVE_ROOT_DIRNAME ) ) {
				return $model->buildInvoicePath( $name );
			}
		}
		return WP_PLUGIN_DIR . '/vikbooking/site/helpers/invoices/generated/' . $name;
	}

	/** The preceding snapshot is a historical observation, not a reconstructed payment. */
	public static function history( int $id = 0 ): array {
		global $wpdb;
		$base = $wpdb->prefix . 'vikbooking_';
		$where = $id ? $wpdb->prepare( 'h.id = %d', $id ) : '1=1';
		$rows = $wpdb->get_results(
			"SELECT h.id,h.idorder,h.type,h.dt,h.total,h.totpaid,h.data,
				CASE WHEN h.type = 'BI' THEN h.descr END AS invoice_label,
				p.id AS previous_id,p.total AS previous_total,p.totpaid AS previous_paid,
				o.chcurrency,(SELECT setting FROM {$base}config WHERE param='currencyname' LIMIT 1) AS configured_currency
			FROM {$base}orderhistory h
			LEFT JOIN {$base}orders o ON o.id=h.idorder
			LEFT JOIN {$base}orderhistory p ON p.id=(
				SELECT x.id FROM {$base}orderhistory x WHERE x.idorder=h.idorder
				AND (x.dt<h.dt OR (x.dt=h.dt AND x.id<h.id)) ORDER BY x.dt DESC,x.id DESC LIMIT 1
			)
			WHERE $where ORDER BY h.dt,h.id",
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'Historie nicht verfügbar.' );
		}
		return $rows;
	}

	/** Match the archive version to the native invoice before comparing prices. */
	public static function correction_booking( array $doc ): array {
		global $wpdb;
		$base = $wpdb->prefix . 'vikbooking_';
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT o.id, o.status, o.checked, o.total, o.canc_fee, o.channel, o.idorderota, o.chcurrency, o.checkin, o.checkout, i.number
			FROM {$base}orders o JOIN {$base}invoices i ON i.idorder = o.id
			WHERE o.id = %d AND i.id = %d",
			$doc['booking_id'], $doc['native_invoice_id']
		), ARRAY_A );
		if ( ! $row || $wpdb->last_error || $row['number'] !== $doc['invoice_number'] ) {
			return array();
		}
		$currency = $row['chcurrency'] ?: ( is_callable( array( \VikBooking::class, 'getCurrencyCodePp' ) ) ? \VikBooking::getCurrencyCodePp() : '' );
		// A no-show keeps the booking confirmed, so both ended states share the fee chain.
		$cancelled = CancellationPolicy::closed( $row );
		if ( $cancelled && null === $row['canc_fee'] ) {
			$row['history'] = $wpdb->get_results( $wpdb->prepare(
				"SELECT idorder,dt,type FROM {$base}orderhistory WHERE idorder=%d ORDER BY dt,id",
				$row['id']
			), ARRAY_A );
			if ( $wpdb->last_error || ! $row['history'] ) {
				return array();
			}
		}
		$total = Finance::due_cents( $row );
		if ( strtoupper( (string) $currency ) !== $doc['currency'] || null === $total || $total < 0 ||
			! in_array( $row['status'], array( 'confirmed', 'cancelled' ), true ) ) {
			return array();
		}
		$lines = $cancelled ? array() : DocumentLines::snapshot( (int) $row['id'], $row['total'] );
		$period = $row['checkin'] && $row['checkout'] ? array(
			wp_date( 'Y-m-d', (int) $row['checkin'] ), wp_date( 'Y-m-d', (int) $row['checkout'] ),
		) : null;
		$stay = $period ? DocumentPdf::period_text( $period ) : '';
		return compact( 'total', 'cancelled', 'lines', 'stay', 'period' );
	}

	/** Basis eines Gebührenbelegs ohne Rechnung: Buchung, Kunde, Aufenthalt und Währung. */
	public static function fee_original( array $row ): array {
		global $wpdb;
		$base = $wpdb->prefix . 'vikbooking_';
		$order = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, channel, checkin, checkout FROM {$base}orders WHERE id = %d", (int) ( $row['id'] ?? 0 )
		), ARRAY_A );
		$customer = \VikBooking::getCPinInstance()->getCustomerFromBooking( (int) ( $row['id'] ?? 0 ) );
		if ( ! $order || $wpdb->last_error || empty( $customer['id'] ) || empty( $order['checkin'] ) || empty( $order['checkout'] ) ) {
			throw new \DomainException( 'Buchungsdaten für den Beleg nicht eindeutig verfügbar.' );
		}
		return array(
			'booking_id'     => (int) $row['id'],
			'customer_id'    => (int) $customer['id'],
			'booking_source' => (string) $order['channel'],
			'currency'       => (string) $row['currency'],
			'period'         => array(
				wp_date( 'Y-m-d', (int) $order['checkin'] ),
				wp_date( 'Y-m-d', (int) $order['checkout'] ),
			),
		);
	}

	/** Use the same booking and room data as VikBooking's editorder view. */
	public static function payment_balance( array $finance, array $order, array $rooms ): ?array {
		if ( null === $finance['balance'] || $finance['balance'] >= 0 || 'confirmed' !== $order['status'] ) {
			return null;
		}
		$result = array( 'amount' => -$finance['balance'], 'notice' => '', 'url' => '' );
		try {
			$registry = \VBOBookingRegistry::getInstance( $order, $rooms );
			$native = $registry->getOutstandingBalance();
			// The registry subtracts floats. Allow only machine precision at the source amounts.
			$precision = PHP_FLOAT_EPSILON * max( 1, abs( (float) $order['total'] ), abs( (float) $order['totpaid'] ) ) * 2;
			if ( null === $native || abs( $native - $result['amount'] / 100 ) > $precision ) {
				$result['notice'] = 'Der offene Betrag ist mit VikBooking abzugleichen. Bitte die Buchung prüfen.';
			} elseif ( ! \VikBooking::multiplePayments() ) {
				$result['notice'] = 'Mehrfachzahlungen sind in VikBooking deaktiviert.';
			} elseif ( empty( $order['paymcount'] ) || $finance['recorded'] <= 0 ) {
				$result['notice'] = 'Keine bestätigte Erstzahlung für eine Nachzahlung vorhanden.';
			} elseif ( empty( $order['idpayment'] ) || ! \VikBooking::getPayment( $order['idpayment'] ) ) {
				$result['notice'] = 'Bitte die Zahlungsart in VikBooking prüfen.';
			} elseif ( empty( $order['sid'] ) || empty( $order['ts'] ) ) {
				$result['notice'] = 'Buchungslink nicht verfügbar.';
			} else {
				// getOutstandingBalance() does not apply the frontend's deposit payment window.
				$days = (int) \VBOFactory::getConfig()->get( 'depbalancedays' );
				$from = $days > 0 ? strtotime( "-$days days", (int) $order['checkin'] ) : 0;
				if ( $from > time() ) {
					$result['notice'] = 'Restzahlung möglich ab ' . wp_date( 'd.m.Y H:i', $from ) . ' Uhr.';
				} else {
					$result['url'] = esc_url_raw( $registry->getBookingLink(), array( 'https', 'http' ) );
					if ( ! $result['url'] ) {
						$result['notice'] = 'Buchungslink nicht verfügbar.';
					}
				}
			}
		} catch ( \Throwable $error ) {
			$result['notice'] = 'Nachzahlung derzeit nicht prüfbar. Bitte die Buchung in VikBooking prüfen.';
		}
		return $result;
	}

	/** Read one page or the booking selected by VikBooking. */
	public static function bookings( int $id, int $offset = 0 ): array {
		global $wpdb;
		$base = $wpdb->prefix . 'vikbooking_';
		$fields = 'id, status, checked, closure, checkin, total, totpaid, refund, canc_fee, payable, tot_damage_dep, channel, idorderota, idpayment, chcurrency';
		$where = $id ? $wpdb->prepare( 'id = %d', $id ) : 'closure = 0';
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT $fields FROM {$base}orders WHERE $where ORDER BY id DESC LIMIT 26 OFFSET %d", $offset ),
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new \RuntimeException();
		}
		if ( ! $rows ) {
			return array();
		}
		$ids = implode( ',', array_map( 'intval', array_column( $rows, 'id' ) ) );
		$events = array();
		$invoices = array();
		foreach ( $wpdb->get_results( "SELECT id,idorder,dt,type,total,totpaid,data FROM {$base}orderhistory WHERE idorder IN ($ids) ORDER BY dt,id", ARRAY_A ) as $event ) {
			$events[ $event['idorder'] ][] = $event;
		}
		if ( $wpdb->last_error ) {
			throw new \RuntimeException();
		}
		foreach ( $wpdb->get_results( "SELECT idorder,number FROM {$base}invoices WHERE idorder IN ($ids) ORDER BY id", ARRAY_A ) as $invoice ) {
			$invoices[ $invoice['idorder'] ][] = $invoice['number'] ?: 'ohne Nummer';
		}
		if ( $wpdb->last_error ) {
			throw new \RuntimeException();
		}
		$currency = $wpdb->get_var( "SELECT setting FROM {$base}config WHERE param = 'currencyname'" );
		foreach ( $rows as &$row ) {
			$row['currency'] = $row['chcurrency'] ?: $currency;
			$row['idpayment'] = explode( '=', (string) $row['idpayment'], 2 )[1] ?? $row['idpayment'];
			$row['invoices'] = $invoices[ $row['id'] ] ?? array();
			$row['history']  = $events[ $row['id'] ] ?? array();
			$row['finance']  = Finance::analyse( $row );
		}
		return $rows;
	}
}
