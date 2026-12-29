<?php
/**
 * Random secrets and keyed hashing. Raw tokens are never stored.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class Token {

	/** 32 random bytes as 64 lowercase hex characters (cookie tokens). */
	public static function hex(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/** 32 random bytes as 43 URL-safe base64 characters (emailed links). */
	public static function url_safe(): string {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * HMAC-SHA256 keyed with the site's auth salt, so a database copy alone
	 * cannot be used to validate guessed tokens.
	 */
	public static function hash( string $raw ): string {
		return hash_hmac( 'sha256', $raw, wp_salt( 'auth' ) . '|softtara_slcs' );
	}

	public static function equals( string $known, string $user ): bool {
		return hash_equals( $known, $user );
	}
}
