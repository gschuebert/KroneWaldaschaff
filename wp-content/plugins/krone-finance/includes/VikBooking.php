<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class VikBooking {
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

	/** Read one page or the booking selected by VikBooking. */
	public static function bookings( int $id, int $offset = 0 ): array {
		global $wpdb;
		$base = $wpdb->prefix . 'vikbooking_';
		$fields = 'id, status, total, totpaid, refund, canc_fee, payable, tot_damage_dep, channel, idorderota, idpayment, chcurrency';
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
