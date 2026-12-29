<?php
/**
 * Business-time arithmetic in the site's timezone.
 *
 * When business hours are off, time is counted around the clock. When on,
 * only minutes inside the configured daily ranges count, skipping holidays.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class BusinessCalendar {

	private const DAYS = array(
		1 => 'mon',
		2 => 'tue',
		3 => 'wed',
		4 => 'thu',
		5 => 'fri',
		6 => 'sat',
		7 => 'sun',
	);

	/** Safety bound so a calendar with no open hours cannot loop forever. */
	private const MAX_DAYS = 400;

	public static function enabled(): bool {
		return (bool) Settings::get( 'business_hours_enabled' ) && self::has_open_hours();
	}

	private static function has_open_hours(): bool {
		foreach ( (array) Settings::get( 'business_hours' ) as $ranges ) {
			if ( ! empty( $ranges ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds business seconds to a UTC timestamp.
	 */
	public static function add( int $start_ts, int $seconds ): int {
		if ( $seconds <= 0 ) {
			return $start_ts;
		}
		if ( ! self::enabled() ) {
			return $start_ts + $seconds;
		}
		$remaining = $seconds;
		foreach ( self::windows_from( $start_ts ) as [ $open, $close ] ) {
			$from = max( $open, $start_ts );
			if ( $from >= $close ) {
				continue;
			}
			$span = $close - $from;
			if ( $span >= $remaining ) {
				return $from + $remaining;
			}
			$remaining -= $span;
		}
		return $start_ts + $seconds; // Unreachable with open hours; safe fallback.
	}

	/**
	 * Business seconds between two UTC timestamps.
	 */
	public static function between( int $from_ts, int $to_ts ): int {
		if ( $to_ts <= $from_ts ) {
			return 0;
		}
		if ( ! self::enabled() ) {
			return $to_ts - $from_ts;
		}
		$total = 0;
		foreach ( self::windows_from( $from_ts ) as [ $open, $close ] ) {
			if ( $open >= $to_ts ) {
				break;
			}
			$total += max( 0, min( $close, $to_ts ) - max( $open, $from_ts ) );
		}
		return $total;
	}

	/**
	 * Open windows (UTC timestamps) starting with the day containing $start_ts.
	 *
	 * @return \Generator<int,array{0:int,1:int}>
	 */
	private static function windows_from( int $start_ts ): \Generator {
		$tz       = wp_timezone();
		$hours    = (array) Settings::get( 'business_hours' );
		$holidays = array_flip( (array) Settings::get( 'business_holidays' ) );
		$day      = ( new \DateTimeImmutable( '@' . $start_ts ) )->setTimezone( $tz )->setTime( 0, 0 );

		for ( $i = 0; $i < self::MAX_DAYS; $i++ ) {
			$date = $day->format( 'Y-m-d' );
			if ( ! isset( $holidays[ $date ] ) ) {
				foreach ( $hours[ self::DAYS[ (int) $day->format( 'N' ) ] ] ?? array() as $range ) {
					[ $oh, $om ] = array_map( 'intval', explode( ':', $range[0] ) );
					[ $ch, $cm ] = array_map( 'intval', explode( ':', $range[1] ) );
					$open        = $day->setTime( $oh, $om )->getTimestamp();
					$close       = 24 === $ch ? $day->modify( '+1 day' )->getTimestamp() : $day->setTime( $ch, $cm )->getTimestamp();
					yield array( $open, $close );
				}
			}
			$day = $day->modify( '+1 day' );
		}
	}
}
