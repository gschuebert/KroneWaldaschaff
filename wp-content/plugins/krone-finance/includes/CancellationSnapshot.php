<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class CancellationSnapshot {
	public static function tax_for_event( $record ): ?string {
		// Only classify a known, positive fee. Never fall back to today's settings.
		$details = self::details_for_event( $record );
		return ( $details['total'] ?? 0 ) > 0 ? $details['tax'] : null;
	}

	public static function fee_for_event( $record ): ?int {
		return self::details_for_event( $record )['total'] ?? null;
	}

	public static function details_for_event( $record ): ?array {
		return self::resolve( $record, false );
	}

	public static function inferred_fee( $record ): ?int {
		return self::resolve( $record, true )['total'] ?? null;
	}

	public static function automatic_fee_for_event( $record ): ?int {
		return self::resolve( $record, false, true )['total'] ?? null;
	}

	private static function resolve( $record, bool $allow_legacy, bool $automatic = false ): ?array {
		$id = (int) ( $record->idorder ?? 0 );
		$dt = $record->dt ?? '';
		$when = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $dt, new \DateTimeZone( 'UTC' ) );
		if ( ! $when || $when->format( 'Y-m-d H:i:s' ) !== $dt ) {
			return null;
		}
		$snapshot = get_option( 'krone_finance_cancellation_' . $id, false );
		// VikBooking checks refundability before accepting customer self-cancellation.
		if ( false === $snapshot && $allow_legacy && 'CW' === $record->type ) {
			return array( 'total' => 0 );
		}
		if ( ! is_array( $snapshot ) || ( $automatic && true !== ( $snapshot['supplement']['refund'] ?? null ) ) ) {
			return null;
		}
		$prices = get_option( 'steuer2027_prices_' . $id, array() );
		$details = CancellationPolicy::fee_details( $snapshot, $record->type, $when, is_array( $prices ) ? $prices : array() );
		return null === $details ? null : array( 'booking' => $id ) + $details;
	}

	// Native room price before separating included meals. Never infer a missing seasonal price.
	private static function first_night( array $rate, array $room, int $days, \DateTimeImmutable $arrival ): ?int {
		$total = Finance::cents( $room['room_cost'] );
		if ( $days < 1 || null === $total || $total < 0 || empty( $rate['id'] ) ||
			(int) $rate['id'] !== (int) $room['idtar'] || (int) ( $rate['idroom'] ?? 0 ) !== (int) $room['idroom'] ||
			(int) ( $rate['days'] ?? 0 ) !== $days || Finance::cents( $rate['cost'] ?? null ) !== $total ) {
			return null;
		}
		if ( 1 === $days ) {
			return $total;
		}
		if ( isset( $rate['affdayslist'] ) && ! is_array( $rate['affdayslist'] ) ) {
			return null;
		}
		$prices = $rate['affdayslist'] ?? array();
		if ( ! $prices ) {
			return empty( $rate['affdays'] ) && ! isset( $rate['origdailycost'] ) && 0 === $total % $days
				? intdiv( $total, $days ) : null;
		}
		$sum = 0;
		$first = null;
		for ( $i = 0; $i < $days; ++$i ) {
			$key = $arrival->modify( "+$i days" )->format( 'w-j-n' );
			$amount = Finance::cents( array_key_exists( $key, $prices ) ? $prices[ $key ] : ( $rate['origdailycost'] ?? null ) );
			if ( null === $amount || $amount < 0 ) {
				return null;
			}
			$first ??= $amount;
			$sum += $amount;
		}
		return $sum === $total ? $first : null;
	}

	public static function capture( $record, array $rates = array() ): void {
		global $wpdb;
		$id = (int) $record->idorder;
		$key = 'krone_finance_cancellation_' . $id;
		if ( $id < 1 || false !== get_option( $key ) ) {
			return;
		}
		$base = $wpdb->prefix . 'vikbooking_';
		$order = $wpdb->get_row( $wpdb->prepare(
			"SELECT checkin,channel,idorderota,roomsnum,days,coupon,split_stay FROM {$base}orders WHERE id=%d", $id
		), ARRAY_A );
		if ( ! $order ) {
			throw new \RuntimeException();
		}
		$ota = 'NO' === $record->type || ! empty( $order['channel'] ) || ! empty( $order['idorderota'] );
		$rooms = $wpdb->get_results( $wpdb->prepare(
			"SELECT r.id,r.idroom,r.idtar,r.otarplan,r.room_cost,r.pkg_id,r.cust_cpolicy_id,
				r.adults,r.children,t.breakfast_included,t.meal_plans,
				p.id AS rate_id,p.name,p.free_cancellation,p.canc_deadline,p.canc_policy
			FROM {$base}ordersrooms r
			LEFT JOIN {$base}dispcost d ON d.id=r.idtar
			LEFT JOIN {$base}prices t ON t.id=d.idprice
			LEFT JOIN {$base}prices p ON p.id=COALESCE(NULLIF(r.cust_cpolicy_id,0),d.idprice)
			WHERE r.idorder=%d ORDER BY r.id", $id
		), ARRAY_A );
		if ( ! $rooms || count( $rooms ) !== (int) $order['roomsnum'] ) {
			throw new \RuntimeException();
		}
		$zone = wp_timezone();
		$arrival = ( new \DateTimeImmutable( '@' . (int) $order['checkin'] ) )->setTimezone( $zone );
		$rates = array_values( $rates );
		foreach ( $rooms as $index => &$room ) {
			if ( ! $ota && in_array( $record->type, array( 'NP', 'NC' ), true ) ) {
				$room['first_night_cents'] = null;
				if ( count( $rates ) === count( $rooms ) && empty( $room['pkg_id'] ) && empty( $order['coupon'] ) && empty( $order['split_stay'] ) ) {
					$room['first_night_cents'] = self::first_night( $rates[ $index ][0] ?? array(), $room, (int) $order['days'], $arrival );
				}
			}
			// A mapped local rate is not evidence of the OTA contract.
			if ( $ota ) {
				unset( $room['free_cancellation'], $room['canc_deadline'], $room['canc_policy'] );
			} elseif ( ! empty( $room['free_cancellation'] ) && is_numeric( $room['canc_deadline'] ) ) {
				$room['last_free_date'] = $arrival->modify( '-' . (int) $room['canc_deadline'] . ' days' )->format( 'Y-m-d' );
			}
		}
		unset( $room );
		$snapshot = array(
			'version'      => 1,
			'history_id'   => (int) $record->id,
			'event'        => $record->type,
			'captured_utc' => gmdate( 'c' ),
			'channel'      => $order['channel'],
			'ota'          => $ota,
			'arrival'      => $arrival->format( 'Y-m-d' ),
			'timezone'     => $zone->getName(),
			'minimum_days' => $ota ? null : CancellationPolicy::minimum_days(),
			'supplement'   => $ota ? null : get_option( CancellationPolicy::OPTION, null ),
			'rooms'        => $rooms,
		);
		if ( ! add_option( $key, $snapshot, '', false ) && false === get_option( $key ) ) {
			throw new \RuntimeException();
		}
	}
}
