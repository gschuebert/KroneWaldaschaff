<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class Database {
	public static function lines(): string {
		global $wpdb;
		return $wpdb->prefix . 'krone_finance_document_lines';
	}

	public static function install_lines( bool $temporary = false ): void {
		global $wpdb;
		$table = self::lines();
		$create = $temporary ? 'CREATE TEMPORARY TABLE' : 'CREATE TABLE IF NOT EXISTS';
		$sql = "$create $table (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			document_id bigint unsigned NOT NULL,
			line_number int unsigned NOT NULL,
			original_line_id bigint unsigned NULL,
			room_number int unsigned NOT NULL,
			description text NOT NULL,
			service_from date NULL,
			service_to date NULL,
			quantity decimal(18,6) NULL,
			unit varchar(64) NULL,
			net_minor bigint NOT NULL,
			tax_rate int unsigned NOT NULL,
			tax_minor bigint NOT NULL,
			gross_minor bigint NOT NULL,
			currency char(3) NOT NULL,
			source varchar(32) NOT NULL,
			verification_status varchar(24) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY document_line (document_id,line_number),
			KEY original_line (original_line_id),
			KEY tax_rate (tax_rate)
		) ENGINE=InnoDB " . $wpdb->get_charset_collate();
		if ( false === $wpdb->query( $sql ) ) {
			throw new \RuntimeException( 'Positionstabelle nicht verfügbar.' );
		}
	}

	public static function documents(): string {
		global $wpdb;
		return $wpdb->prefix . 'krone_finance_documents';
	}

	public static function install_documents( bool $temporary = false ): void {
		global $wpdb;
		$table = self::documents();
		$create = $temporary ? 'CREATE TEMPORARY TABLE' : 'CREATE TABLE IF NOT EXISTS';
		$sql = "$create $table (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			document_key char(64) NOT NULL,
			booking_id bigint unsigned NULL,
			customer_id bigint unsigned NULL,
			native_invoice_id bigint unsigned NULL,
			document_type varchar(32) NOT NULL,
			invoice_number varchar(191) NULL,
			original_document_id bigint unsigned NULL,
			previous_document_id bigint unsigned NULL,
			issued_at datetime NULL,
			service_from date NULL,
			service_to date NULL,
			booking_source varchar(191) NULL,
			currency char(3) NULL,
			net_minor bigint NULL,
			tax_minor bigint NULL,
			gross_minor bigint NULL,
			storage_reference varchar(191) NOT NULL,
			file_hash char(64) NOT NULL,
			file_size bigint unsigned NOT NULL,
			archived_at datetime NOT NULL,
			created_by bigint unsigned NULL,
			status varchar(32) NOT NULL,
			details text NOT NULL,
			PRIMARY KEY (id), UNIQUE KEY document_key (document_key),
			KEY booking (booking_id), KEY customer (customer_id),
			KEY invoice (native_invoice_id), KEY number_idx (invoice_number),
			KEY archive_date (archived_at), KEY document_type (document_type)
		) ENGINE=InnoDB " . $wpdb->get_charset_collate();
		if ( false === $wpdb->query( $sql ) ) {
			throw new \RuntimeException( 'Dokumententabelle konnte nicht angelegt werden.' );
		}
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'krone_finance_events';
	}

	// Explicit installation only. No schema writes on ordinary requests.
	public static function install(): void {
		global $wpdb;
		$table = self::table();
		$sql   = "CREATE TABLE IF NOT EXISTS $table (
			id bigint unsigned NOT NULL AUTO_INCREMENT,
			event_key varchar(80) NOT NULL,
			booking_id bigint unsigned NOT NULL,
			history_id bigint unsigned NOT NULL,
			event_type varchar(8) NOT NULL,
			source varchar(32) NOT NULL,
			occurred_at datetime NOT NULL,
			recorded_at datetime NOT NULL,
			user_id bigint unsigned NULL,
			previous_total bigint NULL,
			current_total bigint NULL,
			previous_paid bigint NULL,
			current_paid bigint NULL,
			amount_minor bigint NULL,
			currency char(3) NULL,
			provider varchar(64) NULL,
			transaction_reference varchar(191) CHARACTER SET ascii COLLATE ascii_bin NULL,
			parent_event_id bigint unsigned NULL,
			status varchar(24) NOT NULL,
			details text NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY event_key (event_key),
			UNIQUE KEY history_id (history_id),
			KEY booking_time (booking_id,occurred_at,history_id),
			KEY event_time (occurred_at,history_id),
			KEY transaction_ref (transaction_reference),
			KEY status (status)
		) ENGINE=InnoDB " . $wpdb->get_charset_collate();
		if ( false === $wpdb->query( $sql ) ) {
			throw new \RuntimeException( 'Finanzjournal konnte nicht angelegt werden.' );
		}
	}
}
