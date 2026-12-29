<?php
/**
 * UTC time helpers. Everything is stored as UTC DATETIME.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class Clock {

	public static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}

	public static function in( int $seconds ): string {
		return gmdate( 'Y-m-d H:i:s', time() + $seconds );
	}

	public static function ago( int $seconds ): string {
		return gmdate( 'Y-m-d H:i:s', time() - $seconds );
	}

	public static function to_timestamp( ?string $utc_datetime ): ?int {
		if ( ! $utc_datetime ) {
			return null;
		}
		$ts = strtotime( $utc_datetime . ' UTC' );
		return false === $ts ? null : $ts;
	}
}
