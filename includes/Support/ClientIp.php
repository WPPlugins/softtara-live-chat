<?php
/**
 * Client address handling. Defaults to REMOTE_ADDR; sites behind a trusted
 * proxy can supply the real address with the softtara_slcs_client_ip filter.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class ClientIp {

	public static function get(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * Filters the client IP used for rate limiting.
		 *
		 * @param string $ip REMOTE_ADDR by default.
		 */
		$ip = (string) apply_filters( 'softtara_slcs_client_ip', $ip );
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
	}

	/** Keyed hash of the address, used as a rate-limit subject. */
	public static function subject(): string {
		return 'ip:' . Token::hash( self::get() );
	}
}
