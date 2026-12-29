<?php
/**
 * HttpOnly, SameSite=Lax cookies (Secure on HTTPS).
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class Cookies {

	public static function set( string $name, string $value, int $expires ): bool {
		$_COOKIE[ $name ] = $value;
		if ( headers_sent() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		return setcookie(
			$name,
			$value,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	public static function clear( string $name ): void {
		unset( $_COOKIE[ $name ] );
		self::set( $name, '', time() - YEAR_IN_SECONDS );
		unset( $_COOKIE[ $name ] );
	}

	public static function get( string $name ): string {
		return isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';
	}
}
