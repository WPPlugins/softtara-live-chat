<?php
/**
 * Text helpers for user-written content.
 *
 * Messages are stored as plain text exactly as written (after removing invalid
 * UTF-8 and control characters) and must be escaped wherever they are output.
 * Nothing is stored as HTML.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class Text {

	/**
	 * Normalises a message body. Returns null when nothing meaningful remains.
	 */
	public static function clean_body( string $raw ): ?string {
		$text = wp_check_invalid_utf8( $raw, true );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		// Strip control characters except newline and tab.
		$text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text );
		$text = trim( (string) $text );
		// Collapse runs of more than two blank lines.
		$text = preg_replace( "/\n{4,}/", "\n\n\n", $text );
		return '' === $text ? null : $text;
	}

	public static function length( string $text ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	public static function excerpt( ?string $text, int $chars = 120 ): string {
		$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
		if ( self::length( $text ) <= $chars ) {
			return $text;
		}
		return rtrim( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $chars - 1, 'UTF-8' ) : substr( $text, 0, $chars - 1 ) ) . '…';
	}

	/** UTC DATETIME → ISO 8601 with Z, or null. */
	public static function iso( ?string $utc_datetime ): ?string {
		$ts = Clock::to_timestamp( $utc_datetime );
		return null === $ts ? null : gmdate( 'Y-m-d\TH:i:s\Z', $ts );
	}

	public static function clean_line( mixed $raw, int $max ): string {
		$value = sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max, 'UTF-8' ) : substr( $value, 0, $max );
	}
}
