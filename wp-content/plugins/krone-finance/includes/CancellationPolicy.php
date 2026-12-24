<?php
namespace Krone\Finance;

defined( 'ABSPATH' ) || exit;

final class CancellationPolicy {
	public const OPTION = 'krone_finance_cancellation';
	public const TAX_FIELDS = array(
		'late_tax'    => 'Steuerliche Behandlung bei verspäteter Stornierung',
		'no_show_tax' => 'Steuerliche Behandlung bei Nichtanreise (No-Show)',
	);
	public const TAX_TYPES = array(
		''        => 'Noch nicht festgelegt',
		'damages' => 'Echter Schadensersatz – nicht umsatzsteuerbar',
		'taxable' => 'Umsatzsteuerpflichtiges Leistungsentgelt',
	);
	public const PERCENT = array(
		'late'    => 'Stornierungsgebühr (%)',
		'no_show' => 'No-Show-Gebühr (%)',
	);
	public const FLAGS = array(
		'free'      => 'Alle Stornos kostenlos',
		'breakfast' => 'Frühstück berücksichtigen',
		'extras'    => 'Zusatzleistungen berücksichtigen',
		'goodwill'  => 'Kulanzentscheidung möglich',
		'refund'    => 'Automatische Rückerstattung vorgesehen',
		'relet'     => 'Weitervermietung berücksichtigen',
	);
	public const BASES = array(
		''            => 'Nicht festgelegt',
		'first_night' => 'Erste Übernachtung',
		'stay'        => 'Gesamter Aufenthalt',
	);

	public static function sanitize( $input ): array {
		$values = array();
		foreach ( self::PERCENT as $key => $label ) {
			$value = $input[ $key ] ?? '';
			if ( '' !== $value && ( ! is_numeric( $value ) || $value < 0 || $value > 100 ) ) {
				add_settings_error( 'general', 'kf_cancellation', $label . ' muss zwischen 0 und 100 liegen.' );
				return get_option( self::OPTION, array() );
			}
			$values[ $key ] = (string) $value;
		}
		foreach ( self::FLAGS as $key => $label ) {
			$values[ $key ] = ! empty( $input[ $key ] );
		}
		$base = $input['base'] ?? '';
		$values['base'] = is_string( $base ) && isset( self::BASES[ $base ] ) ? $base : '';
		// Keep the former free text without interpreting it as a tax decision.
		$values['tax'] = isset( $input['tax'] ) ? sanitize_text_field( $input['tax'] ) : ( get_option( self::OPTION, array() )['tax'] ?? '' );
		foreach ( self::TAX_FIELDS as $key => $label ) {
			$value = $input[ $key ] ?? '';
			if ( ! is_string( $value ) || ! isset( self::TAX_TYPES[ $value ] ) ) {
				add_settings_error( 'general', 'kf_cancellation_tax', $label . ' ist ungültig.' );
				return get_option( self::OPTION, array() );
			}
			$values[ $key ] = $value;
		}
		return $values;
	}

	public static function tax_type( array $snapshot, string $type ): ?string {
		$key = match ( $type ) {
			'CW', 'CB', 'AR' => 'late_tax',
			'RZ'             => 'no_show_tax',
			default          => null,
		};
		if ( null === $key || false !== ( $snapshot['ota'] ?? null ) ) {
			return null;
		}
		$value = $snapshot['supplement'][ $key ] ?? '';
		return is_string( $value ) && '' !== $value && isset( self::TAX_TYPES[ $value ] ) ? $value : null;
	}

	// Only a single, unambiguous cancellation can establish the applicable date and rules.
	public static function inferred_fee( array $row ): ?int {
		$event = self::direct_event( $row );
		return $event ? CancellationSnapshot::inferred_fee( $event ) : null;
	}

	public static function booking_details( array $row ): ?array {
		$event = self::direct_event( $row );
		return $event ? CancellationSnapshot::details_for_event( $event ) : null;
	}

	/** Only a recorded opt-in qualifies. A confirmed zero fee is distinct from missing rules. */
	public static function automatic_fee( array $row ): ?int {
		if ( 'cancelled' !== ( $row['status'] ?? null ) ) {
			return null;
		}
		$event = self::direct_event( $row );
		return $event ? CancellationSnapshot::automatic_fee_for_event( $event ) : null;
	}

	private static function direct_event( array $row ): ?object {
		$id = (int) ( $row['id'] ?? 0 );
		if ( $id < 1 || ! empty( $row['channel'] ) || ! empty( $row['idorderota'] ) ) {
			return null;
		}
		$event = null;
		$direct = false;
		foreach ( $row['history'] as $entry ) {
			$type = $entry['type'];
			if ( in_array( $type, array( 'NO', 'MC', 'CC', 'CA' ), true ) ) {
				return null;
			}
			if ( in_array( $type, array( 'NP', 'NC', 'NB', 'AN' ), true ) ) {
				if ( $event ) {
					return null;
				}
				$direct = true;
			}
			if ( in_array( $type, array( 'CW', 'CB', 'AR', 'RZ' ), true ) ) {
				if ( $event || (int) ( $entry['idorder'] ?? 0 ) !== $id ) {
					return null;
				}
				$event = (object) $entry;
			}
		}
		return $direct ? $event : null;
	}

	// A missing amount is distinct from a confirmed free cancellation.
	public static function fee_cents( array $snapshot, string $type, \DateTimeImmutable $when, array $prices ): ?int {
		return self::fee_details( $snapshot, $type, $when, $prices )['total'] ?? null;
	}

	public static function fee_details( array $snapshot, string $type, \DateTimeImmutable $when, array $prices ): ?array {
		if ( ! in_array( $type, array( 'CW', 'CB', 'AR', 'RZ' ), true ) ||
			false !== ( $snapshot['ota'] ?? null ) || empty( $snapshot['rooms'] ) || empty( $snapshot['timezone'] ) ) {
			return null;
		}
		$date = $when->setTimezone( new \DateTimeZone( $snapshot['timezone'] ) )->format( 'Y-m-d' );
		$rules = $snapshot['supplement'] ?? array();
		$no_show = 'RZ' === $type;
		$percent = $rules[ $no_show ? 'no_show' : 'late' ] ?? null;
		$lines = array();
		foreach ( $snapshot['rooms'] as $index => $room ) {
			if ( ! $no_show ) {
				if ( ! empty( $rules['free'] ) ) {
					continue;
				}
				if ( ! isset( $room['free_cancellation'] ) || ( $room['free_cancellation'] && empty( $room['last_free_date'] ) ) ) {
					return null;
				}
				if ( $room['free_cancellation'] && $date <= $room['last_free_date'] ) {
					continue;
				}
			}
			$base = $room['first_night_cents'] ?? null;
			if ( ! is_int( $base ) || $base < 0 || ! is_numeric( $percent ) || $percent < 0 || $percent > 100 ||
				'first_night' !== ( $rules['base'] ?? null ) || ! isset( $rules['breakfast'], $rules['extras'] ) || $rules['extras'] ) {
				return null;
			}
			if ( ! $rules['breakfast'] ) {
				if ( ! isset( $room['breakfast_included'] ) || ! array_key_exists( 'meal_plans', $room ) ) {
					return null;
				}
				if ( \VBOMealplanManager::getInstance()->ratePlanMealIncluded( $room, 'breakfast' ) ) {
					$breakfast = self::breakfast_cents( $room, $prices );
					if ( null === $breakfast || $breakfast >= $base ) {
						return null;
					}
					$base -= $breakfast;
				}
			}
			$lines[] = array(
				'room'      => $index + 1,
				'night'     => $room['first_night_cents'],
				'breakfast' => $room['first_night_cents'] - $base,
				'base'      => $base,
				'fee'       => (int) round( $base * $percent / 100, 0, PHP_ROUND_HALF_UP ),
			);
		}
		return array(
			'date'    => $date,
			'no_show' => $no_show,
			'percent' => $percent,
			'lines'   => $lines,
			'total'   => array_sum( array_column( $lines, 'fee' ) ),
			'tax'     => $lines ? self::tax_type( $snapshot, $type ) : null,
		);
	}

	private static function breakfast_cents( array $room, array $prices ): ?int {
		// Steuer2027 stores two components in cents per adult and night.
		if ( (int) ( $room['adults'] ?? 0 ) < 1 || (int) ( $room['children'] ?? -1 ) !== 0 ||
			count( $prices ) !== 2 || count( array_unique( array_column( $prices, 'id' ) ) ) !== 2 ) {
			return null;
		}
		$sum = 0;
		foreach ( $prices as $price ) {
			if ( ! is_int( $price['cost'] ?? null ) || $price['cost'] <= 0 ) {
				return null;
			}
			$sum += $price['cost'];
		}
		return $sum * (int) $room['adults'];
	}

	public static function minimum_days(): ?int {
		global $wpdb;
		$value = $wpdb->get_var( "SELECT setting FROM {$wpdb->prefix}vikbooking_config WHERE param='resmodcancmin' LIMIT 1" );
		return is_numeric( $value ) ? (int) $value : null;
	}

	public static function rates(): array {
		global $wpdb;
		return $wpdb->get_results( "SELECT name,free_cancellation,canc_deadline FROM {$wpdb->prefix}vikbooking_prices ORDER BY id", ARRAY_A ) ?: array();
	}
}
