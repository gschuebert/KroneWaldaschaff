<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Admin {
	// JAccess::adjustCapability( 'core.vbo.bookings', 'com_vikbooking' ).
	private const CAP = 'com_vikbooking_vbo_bookings';

	public static function register_settings(): void {
		register_setting( 'krone_finance_settings', CancellationPolicy::OPTION, array(
			'type'              => 'array',
			'sanitize_callback' => array( CancellationPolicy::class, 'sanitize' ),
		) );
		register_setting( 'krone_finance_settings', 'krone_finance_mail', array(
			'sanitize_callback' => array( DocumentMail::class, 'sanitize' ),
		) );
		register_setting( 'krone_finance_settings', 'krone_finance_issuer', array(
			'type'              => 'array',
			'sanitize_callback' => static function ( $input ): array {
				$values = array();
				foreach ( array( 'operator', 'vat_id' ) as $key ) {
					$values[ $key ] = is_string( $input[ $key ] ?? null ) ? sanitize_text_field( $input[ $key ] ) : '';
				}
				return $values;
			},
		) );
	}

	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
		add_action( 'admin_menu', static function () {
			add_submenu_page( 'vikbooking', 'Krone Finance', 'Krone Finance', self::CAP, 'krone-finance', array( self::class, 'dashboard' ) );
			add_submenu_page( 'vikbooking', 'Finanzjournal', 'Finanzjournal', self::CAP, 'krone-finance-journal', array( self::class, 'journal' ) );
			add_submenu_page( 'vikbooking', 'Dokumentenarchiv', 'Dokumentenarchiv', self::CAP, 'krone-finance-archive', array( self::class, 'archive' ) );
			add_submenu_page( 'vikbooking', 'Finanzberichte', 'Finanzberichte', self::CAP, 'krone-finance-reports', array( self::class, 'reports' ) );
		}, 99 );
		add_action( 'admin_enqueue_scripts', static function () {
			$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( in_array( $page, array( 'vikbooking', 'krone-finance', 'krone-finance-journal', 'krone-finance-archive' ), true ) && current_user_can( self::CAP ) ) {
				wp_enqueue_style( 'krone-finance', plugins_url( '../assets/admin.css', __FILE__ ), array(), '0.5.2' );
			}
		} );
		add_filter( 'vikbooking_display_view_editorder_sidebar', array( self::class, 'sidebar' ), 20, 2 );
		add_action( 'admin_post_krone_finance_mail', array( self::class, 'send_document' ) );
		add_action( 'admin_post_krone_finance_download', array( self::class, 'download' ) );
		add_action( 'admin_post_krone_finance_export', array( self::class, 'export_report' ) );
		add_action( 'admin_post_krone_finance_preview', array( self::class, 'preview_pdf' ) );
		add_action( 'admin_post_krone_finance_issue', array( self::class, 'issue' ) );
		add_action( 'admin_post_krone_finance_noshow', array( self::class, 'noshow' ) );
		add_action( 'admin_post_krone_finance_refund', array( self::class, 'refund' ) );
		add_action( 'admin_post_krone_finance_select_invoice', array( self::class, 'select_invoice' ) );
	}

	private static function selection_action( int $booking, array $comparison ): string {
		return 'kf_select_' . $booking . '_' . $comparison['previous'] . '_' . $comparison['snapshot'];
	}

	public static function select_invoice(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( self::CAP ) ) {
			wp_die( 'Zugriff verweigert.', '', array( 'response' => 403 ) );
		}
		$booking = filter_var( $_POST['kf_booking'] ?? null, FILTER_VALIDATE_INT );
		$document = filter_var( $_POST['kf_document'] ?? null, FILTER_VALIDATE_INT );
		$reason = is_string( $_POST['kf_reason'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['kf_reason'] ) ) : '';
		if ( $booking < 1 || $document < 1 || '1' !== ( $_POST['kf_confirm'] ?? null ) ) {
			wp_die( 'Bitte Fassung wählen und die interne Zuordnung bestätigen.' );
		}
		try {
			$comparison = InvoiceSelection::comparison( $booking );
			check_admin_referer( self::selection_action( $booking, $comparison ), 'kf_selection_nonce' );
			InvoiceSelection::save( $booking, $document, $reason, $comparison );
		} catch ( \RuntimeException $error ) {
			wp_die( esc_html( $error->getMessage() ) );
		}
		wp_safe_redirect( add_query_arg( 'booking_id', $booking, admin_url( 'admin.php?page=krone-finance-archive' ) ) . '#kf-comparison', 303 );
		exit;
	}

	private static function refund_form( string $payload, string $form = 'kf-refund-form' ): void {
		add_action( 'admin_footer', static function () use ( $payload, $form ) {
			echo '<form method="post" id="' . esc_attr( $form ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="krone_finance_refund">';
			echo '<input type="hidden" name="kf_request" value="' . esc_attr( $payload ) . '">';
			echo '<input type="hidden" name="kf_refund_nonce" value="' . esc_attr( wp_create_nonce( 'kf_refund_' . $payload ) ) . '">';
			echo '</form>';
		} );
	}

	private static function refund_request(): array {
		$payload = is_string( $_POST['kf_request'] ?? null ) ? wp_unslash( $_POST['kf_request'] ) : '';
		$nonce = is_string( $_POST['kf_refund_nonce'] ?? null ) ? sanitize_text_field( wp_unslash( $_POST['kf_refund_nonce'] ) ) : '';
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( self::CAP ) ||
			! preg_match( '/^(execute|reconcile|import):([1-9]\d*):([a-f0-9-]{36}):([1-9]\d*):([1-9]\d*):([a-f0-9]{64})(?::((?:re|pyr)_[A-Za-z0-9]{1,188}))?$/D', $payload, $parts ) ||
			( 'import' === $parts[1] ) !== isset( $parts[7] ) ||
			! wp_verify_nonce( $nonce, 'kf_refund_' . $payload ) || $parts[1] !== ( $_POST['kf_confirm'] ?? null ) ) {
			throw new \RuntimeException( 'Ungültige Bestätigung.' );
		}
		return $parts;
	}

	public static function refund(): void {
		global $wpdb;
		try {
			$request = self::refund_request();
			[ , $mode, $booking, $key, $payment, $amount, $snapshot ] = $request;
		} catch ( \RuntimeException $error ) {
			wp_die( 'Bestätigung ungültig. Bitte Buchung erneut öffnen.', '', array( 'response' => 403 ) );
		}
		$id = (int) $booking;
		$result = 'check';
		$notice = 'unknown';
		try {
			$method = $wpdb->get_var( $wpdb->prepare( "SELECT idpayment FROM {$wpdb->prefix}vikbooking_orders WHERE id = %d", $id ) );
			$client = StripeReadOnly::sandbox( (string) $method );
			if ( $client ) {
				if ( 'execute' === $mode ) {
					StripeRefund::execute( $client, $id, $key, (int) $payment, (int) $amount, $snapshot );
				} elseif ( 'import' === $mode ) {
					StripeRefund::import( $client, $id, $key, (int) $payment, (int) $amount, $snapshot, $request[7] );
				} else {
					StripeRefund::reconcile( $client, $id, $key );
				}
				$result = wp_create_nonce( 'kf_refund_posted_' . $id );
				$notice = 'success';
			}
		} catch ( ConfirmedRefundFailure $error ) {
			$notice = 'failed';
		} catch ( \Throwable $error ) {
			// A lost response must never cause a second create request.
		}
		if ( 'import' !== $mode ) {
			DocumentMail::refund_notice( $id, $key, $notice );
		}
		wp_safe_redirect( add_query_arg( 'kf_refund', $result, self::booking_url( $id ) ) . '#kf-refunds', 303 );
		exit;
	}

	private static function line_status( array $doc, bool $valid, array &$lines ): string {
		if ( ! $valid ) {
			return 'Abweichung';
		}
		if ( 'fee' === $doc['document_type'] ) {
			return 'Gebührenbeleg archiviert';
		}
		if ( 'invoice' !== $doc['document_type'] ) {
			if ( ! empty( $doc['original_document_id'] ) ) {
				$lines = DocumentLines::read( (int) $doc['id'] );
				return $lines ? 'Positionen archiviert' : 'Keine Positionsdaten';
			}
			return 'Keine Positionsdaten';
		}
		try {
			$lines = DocumentLines::read( (int) $doc['id'] );
			return DocumentLines::status( $doc, $lines );
		} catch ( \RuntimeException $error ) {
			return 'Positionen nicht verfügbar';
		}
	}

	private static function preview_input(): array {
		$mode = is_string( $_POST['kf_mode'] ?? null ) ? sanitize_key( wp_unslash( $_POST['kf_mode'] ) ) : '';
		$reason = is_string( $_POST['kf_reason'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['kf_reason'] ) ) : '';
		$selected = array();
		foreach ( (array) ( $_POST['kf_lines'] ?? array() ) as $id ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]*$/D', $id ) || (string) (int) $id !== $id ) {
				throw new \DomainException( 'Ungültige Positionsauswahl.' );
			}
			$selected[] = (int) $id;
		}
		return array( $mode, $selected, $reason );
	}

	private static function draft_context( array $doc, array $booking, array $preview, string $mode, string $reason ): array {
		$recipient = VikBooking::preview_recipient( $doc );
		$resources = VikBooking::pdf_resources();
		$company = $resources['company'];
		if ( '' !== $resources['issuer'] ) {
			$company .= "\n" . $resources['issuer'];
		}
		$drafts = DocumentPdf::preview_data( $doc, $booking, $preview, $mode, $reason, $recipient );
		$action = 'kf_draft_' . hash( 'sha256', serialize( array( $drafts, $company, $mode, $booking ) ) );
		return compact( 'recipient', 'company', 'drafts', 'action' );
	}

	private static function checked_drafts(): array {
		$id = filter_var( $_POST['kf_document'] ?? null, FILTER_VALIDATE_INT );
		if ( ! current_user_can( self::CAP ) || ! $id || ! is_string( $_POST['kf_nonce'] ?? null ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_nonce'] ) ), 'kf_preview_' . $id ) ) {
			throw new \DomainException( 'Zugriff verweigert oder Vorschau abgelaufen.', 403 );
		}
		$doc = Documents::find( array( 'id' => $id ) )[0] ?? null;
		$lines = array();
		if ( ! $doc || 0 !== Documents::next_version( $doc ) || 'Original geprüft' !== self::line_status( $doc, self::intact( $doc ), $lines ) ) {
			throw new \DomainException( 'Die aktuelle Originalrechnung ist nicht eindeutig prüfbar.' );
		}
		$chain = Documents::chain( $doc );
		if ( count( $chain ) > 1 ) {
			foreach ( $chain as $member ) {
				Archive::verified( $member );
			}
			$lines = Corrections::remaining( $chain );
		}
		list( $mode, $selected, $reason ) = self::preview_input();
		$booking = VikBooking::correction_booking( $doc );
		$preview = Corrections::preview( $lines, $booking, $mode, $selected );
		$context = self::draft_context( $doc, $booking, $preview, $mode, $reason );
		if ( ! is_string( $_POST['kf_draft'] ?? null ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_draft'] ) ), $context['action'] ) ) {
			throw new \DomainException( 'Daten oder Auswahl geändert. Bitte die Vorschau neu berechnen.' );
		}
		return array( 'drafts' => $context['drafts'], 'company' => $context['company'] );
	}

	private static function fee_context( array $chain ): ?array {
		$original = $chain[0];
		$cancel = end( $chain );
		$id = (int) $original['booking_id'];
		if ( ! $id || 'cancellation' !== $cancel['document_type'] || (int) $cancel['booking_id'] !== $id ||
			0 !== Documents::next_version( $original ) || DocumentIssue::pending( (int) $original['id'] ) ||
			Documents::fee_for( (int) $cancel['id'] ) ) {
			return null;
		}
		$row = VikBooking::bookings( $id )[0] ?? null;
		if ( ! $row || ! CancellationPolicy::closed( $row ) ) {
			return null;
		}
		$finance = $row['finance'];
		// A channel reported amount is taken over unchanged; its origin stays with the document.
		$details = CancellationPolicy::booking_details( $row ) ?? CancellationPolicy::channel_fee( $row );
		if ( ! $details ) {
			if ( 0 === $finance['due'] ) {
				return null;
			}
			throw new \DomainException( 'Historische Gebührenberechnung nicht eindeutig verfügbar.' );
		}
		// The channel keeps payment responsibility, so a channel fee has no balanced account to check.
		if ( $details['total'] !== $finance['due'] ||
			( 'channel' !== ( $details['source'] ?? '' ) && null === $finance['balance'] ) ||
			'EUR' !== $row['currency'] || $cancel['currency'] !== $row['currency'] ) {
			throw new \DomainException( 'Stornoentgelt, Zahlungsstand oder Währung prüfen.' );
		}
		if ( 0 === $details['total'] ) {
			return null;
		}
		if ( ! $original['issued_at'] || ! $cancel['service_from'] || ! $cancel['service_to'] ) {
			throw new \DomainException( 'Rechnungsdatum oder Aufenthalt fehlt.' );
		}
		$data = array(
			'date' => wp_date( 'd.m.Y' ),
			'recipient' => VikBooking::preview_recipient( $original ),
			'original' => $original['invoice_number'],
			'original_date' => DocumentPdf::period_text( array( substr( $original['issued_at'], 0, 10 ) ) ),
			'previous' => $cancel['invoice_number'],
			'stay' => DocumentPdf::period_text( array( $cancel['service_from'], $cancel['service_to'] ) ),
			'currency' => $row['currency'],
			'paid' => $finance['net'],
		);
		$resources = VikBooking::pdf_resources();
		$company = $resources['company'] . ( '' === $resources['issuer'] ? '' : "\n" . $resources['issuer'] );
		$data['type'] = 'fee';
		// The tax treatment is confirmed at issue time, never derived from the frozen snapshot alone.
		$data['decision'] = array( 'type' => 'damages', 'reason' => $details['no_show'] ? CancellationPolicy::no_show_reason() : '' );
		// The issue date is not part of the confirmation: a form kept open over midnight stays valid.
		$confirmation = $data;
		unset( $confirmation['date'] );
		$action = 'kf_fee_issue_' . hash( 'sha256', serialize( array( $cancel['id'], $confirmation, $details, $company ) ) );
		return compact( 'data', 'details', 'company', 'action' );
	}

	/** Fee document for a cancelled booking without an invoice. */
	private static function fee_booking_context( int $booking ): ?array {
		$row = VikBooking::bookings( $booking )[0] ?? null;
		if ( ! $row || ! CancellationPolicy::closed( $row ) ) {
			return null;
		}
		$finance = $row['finance'];
		// A channel reported amount is taken over unchanged; its origin stays with the document.
		$details = CancellationPolicy::booking_details( $row ) ?? CancellationPolicy::channel_fee( $row );
		if ( ! $details ) {
			if ( 0 === $finance['due'] ) {
				return null;
			}
			throw new \DomainException( 'Historische Gebührenberechnung nicht eindeutig verfügbar.' );
		}
		// The channel keeps payment responsibility, so a channel fee has no balanced account to check.
		if ( $details['total'] !== $finance['due'] ||
			( 'channel' !== ( $details['source'] ?? '' ) && null === $finance['balance'] ) || 'EUR' !== $row['currency'] ) {
			throw new \DomainException( 'Stornoentgelt, Zahlungsstand oder Währung prüfen.' );
		}
		if ( 0 === $details['total'] ) {
			return null;
		}
		$original = VikBooking::fee_original( $row );
		if ( $original['currency'] !== $row['currency'] ) {
			throw new \DomainException( 'Währung der Buchung prüfen.' );
		}
		$data = array(
			'date' => wp_date( 'd.m.Y' ),
			'recipient' => VikBooking::preview_recipient( array( 'booking_id' => $booking, 'customer_id' => $original['customer_id'] ) ),
			'stay' => DocumentPdf::period_text( $original['period'] ),
			'currency' => $row['currency'],
			'paid' => $finance['net'],
			'type' => 'fee',
			'decision' => array( 'type' => 'damages', 'reason' => $details['no_show'] ? CancellationPolicy::no_show_reason() : '' ),
		);
		$resources = VikBooking::pdf_resources();
		$company = $resources['company'] . ( '' === $resources['issuer'] ? '' : "\n" . $resources['issuer'] );
		// The issue date is not part of the confirmation: a form kept open over midnight stays valid.
		$confirmation = $data;
		unset( $confirmation['date'] );
		$action = 'kf_fee_issue_' . hash( 'sha256', serialize( array( 'booking', $booking, $confirmation, $details, $company ) ) );
		return compact( 'data', 'details', 'company', 'action', 'original' );
	}

	private static function preview_bytes(): string {
		if ( 'fee_booking_preview' === ( $_POST['kf_pdf'] ?? null ) ) {
			$booking = filter_var( $_POST['kf_booking'] ?? null, FILTER_VALIDATE_INT );
			if ( ! current_user_can( self::CAP ) || $booking < 1 || ! is_string( $_POST['kf_nonce'] ?? null ) ||
				! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_nonce'] ) ), 'kf_fee_booking_' . $booking ) ) {
				throw new \DomainException( 'Zugriff verweigert oder Vorschau abgelaufen.', 403 );
			}
			$fee = self::fee_booking_context( $booking );
			if ( ! $fee ) {
				throw new \DomainException( 'Keine Gebührenvorschau verfügbar.' );
			}
			return DocumentPdf::fee_draft( $fee['data'], $fee['details'] );
		}
		if ( 'fee_preview' === ( $_POST['kf_pdf'] ?? null ) ) {
			$id = filter_var( $_POST['kf_document'] ?? null, FILTER_VALIDATE_INT );
			if ( ! current_user_can( self::CAP ) || $id < 1 || ! is_string( $_POST['kf_nonce'] ?? null ) ||
				! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_nonce'] ) ), 'kf_fee_' . $id ) ) {
				throw new \DomainException( 'Zugriff verweigert oder Vorschau abgelaufen.', 403 );
			}
			$doc = Documents::find( array( 'id' => $id ) )[0] ?? null;
			$chain = $doc ? Documents::chain( $doc ) : array();
			if ( ! $chain || (int) end( $chain )['id'] !== $id || Corrections::remaining( $chain ) ) {
				throw new \DomainException( 'Keine vollständig stornierte Rechnung.' );
			}
			foreach ( $chain as $member ) {
				Archive::verified( $member );
			}
			$fee = self::fee_context( $chain );
			if ( ! $fee ) {
				throw new \DomainException( 'Keine Gebührenvorschau verfügbar.' );
			}
			return DocumentPdf::fee_draft( $fee['data'], $fee['details'] );
		}
		$context = self::checked_drafts();
		$type = is_string( $_POST['kf_pdf'] ?? null ) ? sanitize_key( wp_unslash( $_POST['kf_pdf'] ) ) : '';
		if ( ! isset( $context['drafts'][ $type ] ) ) {
			throw new \DomainException( 'Ungültige Dokumentart.' );
		}
		return DocumentPdf::draft( ...$context['drafts'][ $type ] );
	}

	/** The tax treatment is confirmed by the operator at issue time and stored with the document. */
	private static function fee_decision( array $data ): array {
		$reason = is_string( $_POST['kf_decision'] ?? null ) ? sanitize_textarea_field( wp_unslash( $_POST['kf_decision'] ) ) : '';
		if ( '' === trim( $reason ) ) {
			throw new \DomainException( 'Bitte die steuerliche Einordnung mit einer Begründung bestätigen.' );
		}
		$data['decision'] = array( 'type' => 'damages', 'reason' => $reason );
		return $data;
	}

	private static function confirmed_issue( bool $fee = false ): int {
		$id = filter_var( $_POST['kf_document'] ?? null, FILTER_VALIDATE_INT );
		$booking = filter_var( $_POST['kf_booking'] ?? null, FILTER_VALIDATE_INT );
		$resume = filter_var( $_POST['kf_resume'] ?? 0, FILTER_VALIDATE_INT );
		if ( $fee && 0 === $id && $booking ) {
			// A fee root is issued for the booking itself and has no invoice chain.
			if ( ! current_user_can( self::CAP ) || ! current_user_can( 'manage_options' ) ||
				false === $resume || $resume < 0 || ! is_string( $_POST['kf_issue_nonce'] ?? null ) ||
				! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_issue_nonce'] ) ), "kf_issue_fee_{$booking}_{$resume}" ) ) {
				throw new \DomainException( 'Zugriff verweigert oder Bestätigung abgelaufen.', 403 );
			}
			if ( '1' !== ( $_POST['kf_confirm'] ?? null ) ) {
				throw new \DomainException( 'Bitte die verbindliche Erstellung ausdrücklich bestätigen.' );
			}
			return DocumentIssue::run( 0, $resume, static function () use ( $booking ) {
				$context = self::fee_booking_context( $booking );
				if ( ! $context || ! is_string( $_POST['kf_fee_nonce'] ?? null ) ||
					! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_fee_nonce'] ) ), $context['action'] ) ) {
					throw new \DomainException( 'Gebührenangaben geändert oder Vorschau abgelaufen. Bitte erneut prüfen.' );
				}
				return array(
					'company' => $context['company'],
					'original' => $context['original'],
					'drafts' => array( 'fee' => array( self::fee_decision( $context['data'] ), $context['details'] ) ),
				);
			}, true, $booking );
		}
		if ( ! current_user_can( self::CAP ) || ! current_user_can( 'manage_options' ) ||
			$id < 1 || false === $resume || $resume < 0 || ! is_string( $_POST['kf_issue_nonce'] ?? null ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_issue_nonce'] ) ), "kf_issue_{$id}_{$resume}" ) ) {
			throw new \DomainException( 'Zugriff verweigert oder Bestätigung abgelaufen.', 403 );
		}
		if ( '1' !== ( $_POST['kf_confirm'] ?? null ) ) {
			throw new \DomainException( 'Bitte die verbindliche Erstellung ausdrücklich bestätigen.' );
		}
		if ( $fee ) {
			return DocumentIssue::run( $id, $resume, static function () use ( $id ) {
				$original = Documents::find( array( 'id' => $id ) )[0];
				$context = self::fee_context( Documents::chain( $original ) );
				if ( ! $context || ! is_string( $_POST['kf_fee_nonce'] ?? null ) ||
					! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_fee_nonce'] ) ), $context['action'] ) ) {
					throw new \DomainException( 'Gebührenangaben geändert oder Vorschau abgelaufen. Bitte erneut prüfen.' );
				}
				return array(
					'company' => $context['company'],
					'drafts' => array( 'fee' => array( self::fee_decision( $context['data'] ), $context['details'] ) ),
				);
			}, true );
		}
		return DocumentIssue::run( $id, $resume, static fn() => self::checked_drafts() );
	}

	public static function issue(): void {
		$fee = 'fee' === ( $_POST['kf_kind'] ?? null );
		try {
			$id = self::confirmed_issue( $fee );
		} catch ( \DomainException $error ) {
			wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 403 === $error->getCode() ? 403 : 409, 'back_link' => true ) );
		} catch ( \Throwable $error ) {
			if ( ! $fee ) {
				DocumentMail::issue_error( absint( $_POST['kf_document'] ?? 0 ) );
			}
			wp_die( 'Ausstellung nicht bestätigt. Bitte die Rechnungsdetails im Dokumentenarchiv erneut öffnen und den Vorgang prüfen.', '', array( 'response' => 500, 'back_link' => true ) );
		}
		$url = admin_url( 'admin.php?page=krone-finance-archive&document=' . $id );
		if ( ! $fee && 'local' === wp_get_environment_type() ) {
			// The operation has committed and released its lock. Mail errors cannot undo issuance.
			try {
				$last = Documents::find( array( 'id' => $id ) )[0];
				$ids = DocumentIssue::mail_ids( Documents::chain( $last ), $id );
				$failed = array();
				foreach ( $ids as $document ) {
					if ( 'ok' !== DocumentMail::send( $document, 'auto' ) ) {
						$failed[] = $document;
					}
				}
				if ( $ids ) {
					$url = add_query_arg( 'kf_auto', $failed ? implode( ',', $failed ) : 'ok', $url );
				}
			} catch ( \Throwable $error ) {
				DocumentMail::issue_error( $id );
				$url = add_query_arg( 'kf_auto', 'check', $url );
			}
		}
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/** Records a no-show. Documents and refunds remain the separate, confirmed steps of this panel. */
	public static function noshow(): void {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( self::CAP ) ||
			! current_user_can( 'manage_options' ) ) {
			wp_die( 'Zugriff verweigert.', '', array( 'response' => 403 ) );
		}
		$booking = filter_var( $_POST['kf_booking'] ?? null, FILTER_VALIDATE_INT );
		if ( $booking < 1 || '1' !== ( $_POST['kf_confirm'] ?? null ) || ! is_string( $_POST['kf_noshow_nonce'] ?? null ) ||
			! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_noshow_nonce'] ) ), 'kf_noshow_' . $booking ) ) {
			wp_die( 'Bitte die Nichtanreise ausdrücklich bestätigen.', '', array( 'response' => 403, 'back_link' => true ) );
		}
		try {
			NoShow::record( $booking );
		} catch ( \DomainException $error ) {
			wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 409, 'back_link' => true ) );
		} catch ( \Throwable $error ) {
			wp_die( 'Nichtanreise konnte nicht gespeichert werden. Bitte die Buchung erneut öffnen und prüfen.', '', array( 'response' => 500, 'back_link' => true ) );
		}
		// Only a recorded automatic refund opt-in reaches the payment provider.
		StripeRefund::backend_cancellation( $booking );
		wp_safe_redirect( add_query_arg( 'kf_noshow', 'ok', self::booking_url( $booking ) ), 303 );
		exit;
	}

	public static function preview_pdf(): void {
		try {
			$bytes = self::preview_bytes();
		} catch ( \DomainException $error ) {
			wp_die( esc_html( $error->getMessage() ), '', array( 'response' => 403 === $error->getCode() ? 403 : 409 ) );
		} catch ( \Throwable $error ) {
			wp_die( 'PDF-Vorschau konnte nicht erstellt werden.', '', array( 'response' => 500 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="krone-entwurf.pdf"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $bytes;
		exit;
	}

	private static function correction_preview( array $doc, array $lines, string $status, ?int $next ): void {
		if ( $next ) {
			echo '<p>Frühere Rechnungsversion. Die Vorschau finden Sie bei der aktuellen Archivversion.</p>';
			return;
		}
		if ( null === $next || 'Original geprüft' !== $status || ! is_callable( array( \Steuer2027\Split::class, 'totals' ) ) ) {
			echo '<p>Keine verlässliche Grundlage für die Korrekturvorschau. Archiv und Steuerpositionen prüfen.</p>';
			return;
		}
		$booking = VikBooking::correction_booking( $doc );
		$followup = ! $lines;
		if ( $followup ) {
			try {
				Corrections::preview( array(), $booking, 'followup' );
			} catch ( \DomainException $error ) {
				echo '<p>' . esc_html( $error->getMessage() ) . '</p>';
				return;
			}
			$comparison = array( 'delta' => $booking['total'], 'notice' => 'Vollständig korrigiert. Es wird nur eine Ersatzrechnung vorbereitet.' );
		} else {
			$comparison = Corrections::compare( $lines, $booking );
		}
		$mode = $followup ? 'followup' : 'partial';
		$selected = array();
		$preview = null;
		$reason = '';
		$context = null;
		$pdf_error = '';
		$error = '';
		if ( isset( $_POST['kf_mode'] ) ) {
			check_admin_referer( 'kf_preview_' . $doc['id'], 'kf_nonce' );
			try {
				list( $mode, $selected, $reason ) = self::preview_input();
				$preview = Corrections::preview( $lines, $booking, $mode, $selected );
			} catch ( \DomainException $exception ) {
				$error = $exception->getMessage();
			}
		}
		if ( $preview ) {
			try {
				$context = self::draft_context( $doc, $booking, $preview, $mode, $reason );
			} catch ( \DomainException $exception ) {
				$pdf_error = $exception->getMessage();
			} catch ( \Throwable $exception ) {
				$pdf_error = 'Empfänger oder Ausstellerdaten nicht verfügbar.';
			}
		}
		require __DIR__ . '/views/correction-preview.php';
	}

	private static function intact( array $doc ): bool {
		try {
			Archive::verified( $doc );
			return true;
		} catch ( \RuntimeException $error ) {
			return false;
		}
	}

	private static function booking_url( int $id ): string {
		return add_query_arg( array( 'page' => 'vikbooking', 'task' => 'editorder', 'cid' => array( $id ) ), admin_url( 'admin.php' ) );
	}

	/** Corrections keep their effect at issue time. An invoice reflects its subsequent corrections until cancellation. */
	private static function chain_states( array $chain ): array {
		$states = array();
		$balance = 0;
		foreach ( $chain as $member ) {
			$id = $member['id'];
			$type = $member['document_type'];
			$balance += (int) $member['gross_minor'];
			if ( 'invoice' === $type || 'replacement' === $type ) {
				$invoice = $id;
				$states[ $id ] = $type;
			} elseif ( 'cancellation' === $type ) {
				$states[ $invoice ] = $states[ $id ] = 'cancelled';
			} elseif ( 'correction' === $type ) {
				$states[ $invoice ] = $states[ $id ] = 0 === $balance ? 'full' : 'partial';
			}
		}
		return $states;
	}

	private static function archive_badge( array $doc, string $status, array &$states ): void {
		$labels = array(
			'invoice' => 'Originalrechnung', 'partial' => 'Teilweise korrigiert', 'full' => 'Vollständig korrigiert',
			'cancelled' => 'Storniert', 'replacement' => 'Ersatzrechnung', 'review' => 'Prüfung erforderlich',
			'fee' => 'Archiviert',
			'legacy' => 'Ungeklärter Altbestand',
		);
		$state = 'review';
		if ( 'fee' === $doc['document_type'] && 'Gebührenbeleg archiviert' === $status && 'archived' === $doc['status'] ) {
			$state = 'fee';
		} elseif ( 'legacy' === $doc['document_type'] && 'Abweichung' !== $status ) {
			$state = 'legacy';
		} elseif ( 'review' !== $doc['status'] && in_array( $status, array( 'Original geprüft', 'Positionen archiviert' ), true ) ) {
			try {
				if ( ! isset( $states[ $doc['id'] ] ) ) {
					$chain = Documents::chain( $doc );
					if ( count( $chain ) > 1 ) {
						foreach ( $chain as $member ) {
							Archive::verified( $member );
						}
						Corrections::remaining( $chain );
					}
					$states += self::chain_states( $chain );
				}
				$state = $states[ $doc['id'] ] ?? 'review';
			} catch ( \DomainException | \RuntimeException $error ) {
				$state = 'review';
			}
		}
		echo '<span class="kf-state kf-state-' . esc_attr( $state ) . '">' . esc_html( $labels[ $state ] ) . '</span>';
	}

	private static function download_link( int $id ): void {
		$url = admin_url( 'admin-post.php?action=krone_finance_download&document=' . $id );
		echo '<a class="button button-secondary" href="' . esc_url( add_query_arg( '_wpnonce', wp_create_nonce( 'kf_pdf_' . $id ), $url ) ) . '">PDF herunterladen</a>';
	}

	public static function send_document(): void {
		if ( ! current_user_can( self::CAP ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'local' !== wp_get_environment_type() ) {
			wp_die( 'Zugriff verweigert.', '', array( 'response' => 403 ) );
		}
		$id = absint( $_POST['document'] ?? 0 );
		check_admin_referer( 'kf_mail_' . $id );
		$lang = 'en' === ( $_POST['language'] ?? '' ) ? 'en' : 'de';
		$result = DocumentMail::send( $id, $lang );
		wp_safe_redirect( admin_url( 'admin.php?page=krone-finance-archive&document=' . $id . '&kf_mail=' . $result . '#kf-mail' ) );
		exit;
	}

	public static function download(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Zugriff verweigert.', '', array( 'response' => 403 ) );
		}
		$id = absint( $_GET['document'] ?? 0 );
		check_admin_referer( 'kf_pdf_' . $id );
		try {
			$doc = Documents::find( array( 'id' => $id ) )[0] ?? null;
			if ( ! $doc ) {
				throw new \RuntimeException();
			}
			$bytes = Archive::verified( $doc );
		} catch ( \RuntimeException $error ) {
			wp_die( 'Archivdatei fehlt oder konnte nicht verifiziert werden.', '', array( 'response' => 409 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="archiv-' . $id . '.pdf"' );
		echo $bytes;
		exit;
	}

	public static function export_report(): void {
		if ( ! current_user_can( self::CAP ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( 'Zugriff verweigert.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kf_export' );
		$format = is_string( $_POST['format'] ?? null ) ? sanitize_key( $_POST['format'] ) : '';
		if ( ! isset( ReportExport::FORMATS[ $format ] ) ) {
			wp_die( 'Unbekanntes Exportformat.', '', array( 'response' => 400 ) );
		}
		try {
			$filters = array( 'period' => 'custom' );
			foreach ( array( 'from', 'to' ) as $key ) {
				$filters[ $key ] = is_string( $_POST[ $key ] ?? null ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			}
			[ $from, $to ] = Reports::period( $filters );
			$report = Reports::load( $from, $to, true );
			$bytes = ReportExport::build( $format, $report, $from, $to );
		} catch ( \InvalidArgumentException $error ) {
			wp_die( 'Ungültiger Zeitraum.', '', array( 'response' => 400 ) );
		} catch ( \Throwable $error ) {
			wp_die( 'Export nicht erstellt. Bitte Bericht und Archivbelege prüfen.', '', array( 'response' => 500, 'back_link' => true ) );
		}
		nocache_headers();
		header( 'Content-Type: ' . ReportExport::FORMATS[ $format ] );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="Krone-Finanzbericht-' . $from . '_' . $to . '.' . $format . '"' );
		echo $bytes;
		exit;
	}

	public static function reports(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Zugriff verweigert.', '', array( 'response' => 403 ) );
		}
		$filters = array( 'period' => 'm' . wp_date( 'n' ), 'year' => wp_date( 'Y' ), 'from' => '', 'to' => '' );
		foreach ( $filters as $key => $default ) {
			if ( isset( $_GET[ $key ] ) ) {
				$filters[ $key ] = is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
			}
		}
		try {
			[ $from, $to ] = Reports::period( $filters );
			$report = Reports::load( $from, $to, true );
		} catch ( \InvalidArgumentException $exception ) {
			$error = 'Bitte einen gültigen Zeitraum wählen. Das Enddatum darf nicht vor dem Startdatum liegen.';
		} catch ( \RuntimeException $exception ) {
			$error = 'Berichtsdaten konnten nicht vollständig geladen werden. Bitte Archiv, Buchungen und Finanzjournal prüfen.';
		}
		require __DIR__ . '/views/reports.php';
	}

	public static function archive(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$base = admin_url( 'admin.php?page=krone-finance-archive' );
		try {
			if ( isset( $_GET['document'] ) ) {
				$doc = Documents::find( array( 'id' => absint( $_GET['document'] ) ) )[0] ?? null;
				if ( ! $doc ) {
					echo '<p>Dokument nicht gefunden.</p>';
					return;
				}
				require __DIR__ . '/views/document.php';
				return;
			}
			$fields = array(
				'invoice_number' => 'Rechnungsnummer', 'booking_id' => 'Buchungs-ID',
				'customer_id' => 'Kunden-ID', 'booking_source' => 'Buchungskanal',
				'document_type' => 'Dokumentenart', 'from' => 'Von', 'to' => 'Bis',
			);
			$filters = array();
			foreach ( $fields as $key => $label ) {
				$filters[ $key ] = isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '';
			}
			$page = max( 1, absint( $_GET['paged'] ?? 1 ) );
			$docs = Documents::find( $filters, ( $page - 1 ) * 25 );
			require __DIR__ . '/views/archive.php';
		} catch ( \RuntimeException $error ) {
			echo '<p>Dokumentenarchiv nicht verfügbar.</p>';
		}
	}

	public static function money( ?int $value, string $currency ): string {
		if ( null === $value ) {
			return '—';
		}
		$whole = preg_replace( '/\B(?=(\d{3})+(?!\d))/', '.', (string) intdiv( abs( $value ), 100 ) );
		return ( $value < 0 ? '−' : '' ) . $whole . ',' . sprintf( '%02d', abs( $value ) % 100 ) . ' ' . $currency;
	}

	private static function finance_links( int $id, array $summary, ?array $balance, array $stripe_payments ): array {
		$links = array();
		$archive = admin_url( 'admin.php?page=krone-finance-archive' );
		foreach ( $summary['actions'] as $index => $action ) {
			if ( 'compare' === $action ) {
				$links[ $index ] = array( 'Rechnungen vergleichen', add_query_arg( 'booking_id', $id, $archive ) );
			} elseif ( in_array( $action, array( 'chain', 'correction', 'followup' ), true ) ) {
				$root = $summary['root'];
				$document = (int) $root['id'];
				$label = 'Dokumentenkette prüfen';
				try {
					if ( 'chain' !== $action && 0 === Documents::next_version( $root ) &&
						is_callable( array( \Steuer2027\Split::class, 'totals' ) ) && ! DocumentIssue::pending( $document ) ) {
						if ( 'followup' === $action ) {
							Corrections::preview( array(), VikBooking::correction_booking( $root ), 'followup' );
							$label = 'Ersatzrechnung vorbereiten';
						} else {
							$label = 'Rechnungskorrektur vorbereiten';
						}
					}
				} catch ( \DomainException | \RuntimeException $error ) {
					// The document remains inspectable even when issue state is unavailable.
				}
				$links[ $index ] = array( $label, add_query_arg( 'document', $document, $archive ) . ( 'Ersatzrechnung vorbereiten' === $label ? '#kf-preview' : '' ) );
			} elseif ( 'fee' === $action ) {
				$links[ $index ] = $summary['cancellation']
					? array( 'Stornorechnung öffnen', add_query_arg( 'document', $summary['cancellation'], $archive ) )
					: array( 'Gebührenbeleg vorbereiten', self::booking_url( $id ) . '#kf-fee' );
			} elseif ( 'payment' === $action && ! empty( $balance['url'] ) ) {
				$links[ $index ] = array( 'Nachzahlung vorbereiten', '#kf-payment' );
			} elseif ( 'refund' === $action && $stripe_payments ) {
				$links[ $index ] = array( 'Rückerstattung vorbereiten', '#kf-refunds' );
			}
		}
		return $links;
	}

	public static function sidebar( $forms, $view ) {
		$id = (int) ( $view->row['id'] ?? 0 );
		if ( $id < 1 || ! current_user_can( self::CAP ) ) {
			return $forms;
		}
		try {
			$row = VikBooking::bookings( $id )[0] ?? null;
			if ( ! $row ) {
				return $forms;
			}
			try {
				$entries = Journal::read( $id );
			} catch ( \RuntimeException $error ) {
				$entries = null;
			}
			try {
				$docs = Documents::find( array( 'booking_id' => $id ) );
			} catch ( \RuntimeException $error ) {
				$docs = null;
			}
			$refunds = Refunds::overview( $row, $entries );
			$pending = RefundOperations::pending( $id );
			$checks = array();
			foreach ( (array) $docs as $doc ) {
				$lines = array();
				try {
					$checks[ $doc['id'] ] = self::line_status( $doc, self::intact( $doc ), $lines );
				} catch ( \RuntimeException $error ) {
					$checks[ $doc['id'] ] = 'Positionen nicht verfügbar';
				}
			}
			$effective = null === $docs ? null : array_values( array_filter( $docs, static fn( $doc ) => 'fee' !== $doc['document_type'] ) );
			$fee_draft = null;
			$fee_error = '';
			$fee_pending = null;
			// A cancelled or no-show booking without an invoice: the fee document is issued for the booking itself.
			if ( null !== $docs && CancellationPolicy::closed( $row ) && ! Documents::fee_for_booking( $id ) &&
				! array_filter( $effective, static fn( $doc ) => 'invoice' === $doc['document_type'] ) ) {
				try {
					$fee_draft = self::fee_booking_context( $id );
					$fee_pending = DocumentIssue::pending_fee( $id );
				} catch ( \DomainException | \RuntimeException $error ) {
					$fee_error = $error->getMessage();
				}
			}
			if ( $effective && count( InvoiceSelection::originals( $effective ) ) > 1 ) {
				try {
					$context = InvoiceSelection::context( $docs, VikBooking::invoices( $id ), InvoiceSelection::history( $id ) );
					$effective = FinancialStatus::effective( $effective, $checks, $context['selected'] );
				} catch ( \RuntimeException $error ) {
					// Leave multiple originals unresolved if the decision cannot be verified.
				}
			}
			$invoice = FinancialStatus::invoice( $effective, $checks, (string) $row['currency'] );
			$fee = FinancialStatus::fee( (array) $docs, $checks, (array) $effective );
			$summary = FinancialStatus::summary( $row['finance'], $effective, $invoice, $refunds['review'], null !== $pending, $fee );
			$confirm = false;
			if ( $pending ) {
				self::refund_form( "reconcile:$id:" . $pending['request_key'] . ':' . $pending['payment_id'] . ':' .
					$pending['amount_minor'] . ':' . $pending['snapshot'] );
			}
			$stripe_payments = array_filter( $refunds['payments'], static function ( $payment ) {
				return 'stripe.php' === $payment['provider'];
			} );
			$stripe_results = array();
			if ( $stripe_payments ) {
				// Keep the request independent of VikBooking's booking edit form.
				add_action( 'admin_footer', static function () use ( $id ) {
					echo '<form method="post" id="kf-stripe-check" action="' . esc_url( self::booking_url( $id ) ) . '">';
					wp_nonce_field( 'kf_stripe_' . $id, 'kf_stripe_nonce', false );
					echo '</form>';
				} );
				if ( is_string( $_POST['kf_stripe_nonce'] ?? null ) &&
					wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['kf_stripe_nonce'] ) ), 'kf_stripe_' . $id ) ) {
					$client = StripeReadOnly::sandbox( (string) ( $view->row['idpayment'] ?? '' ) );
					foreach ( $stripe_payments as $entry_id => $payment ) {
						$data = $client ? StripeReadOnly::read( $client, $payment['reference'], $row['currency'] ) : null;
						$stripe_results[ $entry_id ] = $data ? $data + Refunds::compare( $payment, $data ) : null;
						if ( $data && ! $pending && $data['refund'] > $payment['refund'] ) {
							try {
								$external = StripeRefund::external( $client, $row, $refunds, $entry_id, $data );
							} catch ( \Throwable $error ) {
								$external = array();
							}
							foreach ( $external as $refund_id => $amount ) {
								$key = wp_generate_uuid4();
								$snapshot = RefundOperations::snapshot( $row, $payment );
								$form = 'kf-import-' . $key;
								self::refund_form( "import:$id:$key:$entry_id:$amount:$snapshot:$refund_id", $form );
								$stripe_results[ $entry_id ]['imports'][ $refund_id ] = compact( 'amount', 'form' );
							}
						}
					}
					$selection = isset( $_POST['kf_payment'] ) ? sanitize_text_field( wp_unslash( $_POST['kf_payment'] ) ) : null;
					$input = isset( $_POST['kf_amount'] ) && 'check' === ( $_POST['kf_action'] ?? '' )
						? sanitize_text_field( wp_unslash( $_POST['kf_amount'] ) ) : null;
					$preview = Refunds::preview( $refunds, $stripe_results, $selection, $input );
					if ( ! $pending && null !== $input && isset( $preview['amount'] ) ) {
						$confirm = true;
						$snapshot = RefundOperations::snapshot( $row, $stripe_payments[ $selection ] );
						self::refund_form( "execute:$id:" . wp_generate_uuid4() . ":$selection:" . $preview['amount'] . ":$snapshot" );
					}
				}
			}
			$balance = VikBooking::payment_balance( $row['finance'], $view->row, (array) $view->rooms );
			$noshow = NoShow::allowed( $row, current_datetime(), null !== $pending );
			$finance_links = self::finance_links( $id, $summary, $balance, $stripe_payments );
			if ( ! empty( $balance['url'] ) ) {
				wp_enqueue_script( 'krone-finance-copy', plugins_url( '../assets/admin.js', __FILE__ ), array(), '0.4.0', true );
			}
			ob_start();
			require __DIR__ . '/views/booking-finance.php';
			$html = ob_get_clean();
		} catch ( \RuntimeException $error ) {
			$html = 'Finanzdaten nicht verfügbar.';
		}
		if ( is_string( $forms ) ) {
			$forms = array( 'VBO_CUSTOM_FIELDSET' => $forms );
		}
		return (array) $forms + array( 'Krone Finance' => $html );
	}

	public static function journal(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		try {
			$entries = Journal::read( 0, ( $page - 1 ) * 25 );
			require __DIR__ . '/views/journal.php';
		} catch ( \RuntimeException $error ) {
			echo '<p>Finanzjournal nicht verfügbar.</p>';
		}
	}

	public static function event( array $entry ): void {
		$info = json_decode( $entry['details'], true );
		$issues = $info['issues'] ?? array();
		if ( $entry['repeated_id'] ) {
			$issues[] = 'Zahlungsreferenz bereits in Eintrag #' . $entry['repeated_id'] . ' – Zuordnung prüfen';
		}
		$money = static fn( $key ) => self::money( null === $entry[ $key ] ? null : (int) $entry[ $key ], (string) $entry['currency'] );
		$label = Events::TYPES[ $entry['event_type'] ] ?? $entry['event_type'];
		echo '<p><strong>' . esc_html( $entry['occurred_at'] . ' · ' . $label ) . '</strong>';
		if ( ! empty( $info['invoice'] ) ) {
			echo esc_html( ' #' . $info['invoice'] );
		}
		echo '<br>' . esc_html( 'Buchungswert ' . $money( 'previous_total' ) . ' → ' . $money( 'current_total' ) );
		echo '<br>' . esc_html( 'Bezahlt ' . $money( 'previous_paid' ) . ' → ' . $money( 'current_paid' ) );
		if ( null !== $entry['amount_minor'] ) {
			echo '<br>' . esc_html( 'Gemeldeter Betrag ' . $money( 'amount_minor' ) . ' ' . $entry['provider'] );
		}
		echo '</p>';
		if ( $issues ) {
			echo '<p class="kf-note">' . esc_html( implode( ' · ', $issues ) ) . '</p>';
		}
		$meta = array( 'Journal #' . $entry['id'], $entry['source'] . ' #' . $entry['history_id'], $info['import'] ? 'Nachträglich übernommen' : 'Direkt erfasst', $entry['recorded_at'] . ' UTC' );
		if ( ! empty( $info['previous_history'] ) ) {
			$meta[] = 'Vorheriger Stand aus Historie #' . $info['previous_history'];
		}
		if ( ! empty( $info['currency_config'] ) ) {
			$meta[] = 'Währung aus Konfiguration bei Erfassung';
		}
		echo '<small>' . esc_html( implode( ' · ', $meta ) ) . '</small>';
	}

	public static function dashboard(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		if ( 'settings' === ( $_GET['tab'] ?? '' ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				$issuer = get_option( 'krone_finance_issuer', array() );
				require __DIR__ . '/views/settings.php';
			}
			return;
		}
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		try {
			$rows = VikBooking::bookings( 0, ( $page - 1 ) * 25 );
		} catch ( \RuntimeException $error ) {
			echo '<p>Finanzdaten nicht verfügbar.</p>';
			return;
		}
		require __DIR__ . '/views/dashboard.php';
	}
}
