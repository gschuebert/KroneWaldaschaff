<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Admin {
	// JAccess::adjustCapability( 'core.vbo.bookings', 'com_vikbooking' ).
	private const CAP = 'com_vikbooking_vbo_bookings';

	public static function register(): void {
		add_action( 'admin_menu', static function () {
			add_submenu_page( 'vikbooking', 'Krone Finance', 'Krone Finance', self::CAP, 'krone-finance', array( self::class, 'dashboard' ) );
			add_submenu_page( 'vikbooking', 'Finanzjournal', 'Finanzjournal', self::CAP, 'krone-finance-journal', array( self::class, 'journal' ) );
			add_submenu_page( 'vikbooking', 'Dokumentenarchiv', 'Dokumentenarchiv', self::CAP, 'krone-finance-archive', array( self::class, 'archive' ) );
		}, 99 );
		add_action( 'admin_enqueue_scripts', static function () {
			$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( in_array( $page, array( 'vikbooking', 'krone-finance', 'krone-finance-journal', 'krone-finance-archive' ), true ) && current_user_can( self::CAP ) ) {
				wp_enqueue_style( 'krone-finance', plugins_url( '../assets/admin.css', __FILE__ ), array(), '0.3.1' );
			}
		} );
		add_filter( 'display_view_vik_booking_editorder_sidebar', array( self::class, 'sidebar' ), 20, 2 );
		add_action( 'admin_post_krone_finance_download', array( self::class, 'download' ) );
	}

	private static function line_status( array $doc, bool $valid, array &$lines ): string {
		if ( ! $valid ) {
			return 'Abweichung';
		}
		if ( 'invoice' !== $doc['document_type'] ) {
			return 'Keine Positionsdaten';
		}
		try {
			$lines = DocumentLines::read( (int) $doc['id'] );
			return DocumentLines::status( $doc, $lines );
		} catch ( \RuntimeException $error ) {
			return 'Positionen nicht verfügbar';
		}
	}

	private static function intact( array $doc ): bool {
		try {
			Archive::verified( $doc );
			return true;
		} catch ( \RuntimeException $error ) {
			return false;
		}
	}

	private static function download_link( int $id ): void {
		$url = admin_url( 'admin-post.php?action=krone_finance_download&document=' . $id );
		echo '<a href="' . esc_url( add_query_arg( '_wpnonce', wp_create_nonce( 'kf_pdf_' . $id ), $url ) ) . '">PDF herunterladen</a>';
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
