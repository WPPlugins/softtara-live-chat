<?php
/**
 * Human-readable ticket numbers such as ST-7KQ2M9.
 *
 * Six random Crockford base-32 characters (about one billion combinations) so
 * numbers reveal nothing about volume and cannot be enumerated. The database
 * UNIQUE index is the final guarantee; callers retry on a duplicate insert.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketNumbers {

	/** Crockford base 32: no I, L, O or U, so numbers are easy to read aloud. */
	public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
	public const LENGTH   = 6;

	public static function generate(): string {
		$suffix = '';
		$max    = strlen( self::ALPHABET ) - 1;
		for ( $i = 0; $i < self::LENGTH; $i++ ) {
			$suffix .= self::ALPHABET[ random_int( 0, $max ) ];
		}
		return Settings::get( 'ticket_number_prefix' ) . '-' . $suffix;
	}

	/**
	 * A number not currently in use. Still rely on the UNIQUE index at insert.
	 */
	public static function generate_unused(): string {
		global $wpdb;
		$table = Schema::table( 'tickets' );
		for ( $attempt = 0; $attempt < 8; $attempt++ ) {
			$candidate = self::generate();
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE ticket_number = %s', $table, $candidate ) ) ) {
				return $candidate;
			}
		}
		throw new \RuntimeException( 'Could not allocate a ticket number.' );
	}

	/** Accepts any prefix shape so numbers stay valid after a prefix change. */
	public static function is_well_formed( string $number ): bool {
		return 1 === preg_match( '/^[A-Z0-9]{1,6}-[0-9A-HJKMNP-TV-Z]{6}$/', $number );
	}

	/** Normalises customer input: trims, uppercases, maps look-alike characters. */
	public static function normalize( string $input ): string {
		$value = strtoupper( trim( $input ) );
		$parts = explode( '-', $value, 2 );
		if ( 2 !== count( $parts ) ) {
			return $value;
		}
		$parts[1] = strtr(
			$parts[1],
			array(
				'O' => '0',
				'I' => '1',
				'L' => '1',
			)
		);
		return $parts[0] . '-' . $parts[1];
	}
}
