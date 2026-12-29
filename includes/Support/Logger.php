<?php
/**
 * Operational error log. Context is reduced to an allow-list of non-personal
 * keys, so message bodies, emails, tokens and passwords never reach a log.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class Logger {

	public const OPTION = 'softtara_slcs_error_log';
	private const KEEP  = 50;

	/** Context keys that may be recorded. Everything else is dropped. */
	private const ALLOWED_KEYS = array( 'version_reached', 'exception', 'object_type', 'object_id', 'context', 'error_code', 'policy', 'status', 'path_kind' );

	/**
	 * @param array<string,mixed> $context Non-personal details; anything that is not a short scalar is dropped.
	 */
	public static function error( string $code, array $context = array() ): void {
		$clean = array();
		foreach ( $context as $key => $value ) {
			if ( in_array( $key, self::ALLOWED_KEYS, true ) && ( is_scalar( $value ) || null === $value ) ) {
				$clean[ $key ] = is_string( $value ) ? substr( sanitize_text_field( $value ), 0, 120 ) : $value;
			}
		}

		$entries   = self::recent();
		$entries[] = array(
			'time'    => time(),
			'code'    => sanitize_key( $code ),
			'context' => $clean,
		);
		update_option( self::OPTION, array_slice( $entries, -self::KEEP ), false );

		if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'softtara-live-chat: ' . sanitize_key( $code ) . ' ' . wp_json_encode( $clean ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/** @return array<int,array{time:int,code:string,context:array<string,mixed>}> */
	public static function recent(): array {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? $entries : array();
	}

	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
