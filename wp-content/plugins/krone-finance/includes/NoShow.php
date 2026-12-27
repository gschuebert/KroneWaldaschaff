<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

/** Manual no-show processing. VikBooking keeps the booking confirmed and sets checked = -1. */
final class NoShow {
	/** Booked, not checked in and not cancelled. */
	public static function open( array $row ): bool {
		return 'confirmed' === ( $row['status'] ?? null ) && 0 === (int) ( $row['checked'] ?? 0 ) &&
			empty( $row['closure'] ) && (float) ( $row['total'] ?? 0 ) > 0;
	}

	/** Only after the configured waiting period at arrival and without an open refund operation. */
	public static function allowed( array $row, \DateTimeImmutable $now, bool $pending = false ): bool {
		$checkin = (int) ( $row['checkin'] ?? 0 );
		return ! $pending && self::open( $row ) && $checkin > 0 &&
			$checkin + 3600 * CancellationPolicy::no_show_hours() <= $now->getTimestamp();
	}

	/** Sets checked = -1 with the native RZ history entry. Documents and refunds stay separate steps. */
	public static function record( int $booking ): void {
		global $wpdb;
		$table = $wpdb->prefix . 'vikbooking_orders';
		if ( $booking < 1 || '0' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ||
			false === $wpdb->query( 'START TRANSACTION' ) ) {
			throw new \RuntimeException( 'Nichtanreise konnte nicht gestartet werden.' );
		}
		try {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d FOR UPDATE", $booking ), ARRAY_A );
			if ( ! $row ) {
				throw new \DomainException( 'Buchung nicht gefunden.' );
			}
			$pending = (bool) RefundOperations::pending( $booking ) || (bool) DocumentIssue::pending_fee( $booking );
			if ( ! self::allowed( $row, current_datetime(), $pending ) ) {
				throw new \DomainException( 'Nichtanreise ist für diese Buchung nicht möglich.' );
			}
			if ( 1 !== $wpdb->update( $table, array( 'checked' => -1 ),
				array( 'id' => $booking, 'status' => 'confirmed', 'checked' => 0 ) ) ) {
				throw new \RuntimeException( 'Buchungsstatus konnte nicht gespeichert werden.' );
			}
			// Same history type as VikBooking's own no-show status in the back-end.
			if ( ! \VikBooking::getBookingHistoryInstance()->setBid( $booking )->store( 'RZ', 'Nichtanreise (No-Show) · Krone Finance' ) ) {
				throw new \RuntimeException( 'Historieneintrag konnte nicht gespeichert werden.' );
			}
			if ( false === $wpdb->query( 'COMMIT' ) ) {
				throw new \RuntimeException( 'Nichtanreise konnte nicht bestätigt werden.' );
			}
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}
}
