<?php
/**
 * Spam checks for the public ticket form, with no third-party service:
 * a hidden honeypot field and a signed timestamp issued when the form loads
 * (submissions faster than 3 seconds or older than a day are refused).
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class FormGuard {

	public const MIN_SECONDS = 3;
	public const MAX_SECONDS = DAY_IN_SECONDS;
	public const HONEYPOT    = 'website';

	public static function issue(): string {
		$ts = (string) time();
		return $ts . '.' . substr( hash_hmac( 'sha256', 'form|' . $ts, wp_salt( 'nonce' ) ), 0, 32 );
	}

	/** @return true|\WP_Error */
	public static function check( string $token, string $honeypot ) {
		$spam = new \WP_Error( 'spam_check', __( 'Your request could not be accepted. Reload the page and try again.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		if ( '' !== trim( $honeypot ) ) {
			return $spam;
		}
		if ( ! preg_match( '/^(\d{10})\.([a-f0-9]{32})$/', $token, $m ) ) {
			return $spam;
		}
		if ( ! hash_equals( substr( hash_hmac( 'sha256', 'form|' . $m[1], wp_salt( 'nonce' ) ), 0, 32 ), $m[2] ) ) {
			return $spam;
		}
		$age = time() - (int) $m[1];
		if ( $age < self::MIN_SECONDS || $age > self::MAX_SECONDS ) {
			return $spam;
		}
		return true;
	}
}
