<?php
/**
 * Server-side fixed-window rate limits stored in their own table.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

use SoftTara\LiveChatSupport\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class RateLimiter {

	/**
	 * Named policies: [max hits, window seconds]. Filterable per policy.
	 *
	 * @return array<string,array{0:int,1:int}>
	 */
	public static function policies(): array {
		return array(
			'session_create'      => array( 20, HOUR_IN_SECONDS ),
			'conversation_create' => array( 10, HOUR_IN_SECONDS ),
			// Per network address. Looser, because offices and schools share one address.
			'conversation_ip'     => array( 60, HOUR_IN_SECONDS ),
			'message_send'        => array( 30, MINUTE_IN_SECONDS ),
			'attachment_upload'   => array( 20, HOUR_IN_SECONDS ),
			'transcript_email'    => array( 5, HOUR_IN_SECONDS ),
			'ticket_create'       => array( 10, HOUR_IN_SECONDS ),
			'ticket_ip'           => array( 30, HOUR_IN_SECONDS ),
			'ticket_reply'        => array( 30, HOUR_IN_SECONDS ),
			'access_link_request' => array( 5, HOUR_IN_SECONDS ),
			'token_verify'        => array( 30, 10 * MINUTE_IN_SECONDS ),
		);
	}

	/**
	 * Records a hit against a named policy and reports whether it is allowed.
	 */
	public static function check( string $policy, string $subject ): bool {
		$policies = self::policies();
		if ( ! isset( $policies[ $policy ] ) ) {
			return true;
		}
		/**
		 * Filters a rate-limit policy.
		 *
		 * @param array{0:int,1:int} $limits [max hits, window seconds].
		 * @param string             $policy Policy name.
		 */
		[ $limit, $window ] = apply_filters( 'softtara_slcs_rate_limit', $policies[ $policy ], $policy );
		return self::attempt( $policy, $subject, (int) $limit, (int) $window );
	}

	/**
	 * Atomic increment-and-read for one fixed window.
	 */
	public static function attempt( string $bucket, string $subject, int $limit, int $window_seconds ): bool {
		global $wpdb;
		$window_seconds = max( 1, $window_seconds );
		$window_start   = intdiv( time(), $window_seconds ) * $window_seconds;
		$key            = hash( 'sha256', $bucket . '|' . $subject );
		$table          = Schema::table( 'rate_limits' );

		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (rl_key, window_start, hits) VALUES (%s, %d, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
				$table,
				$key,
				$window_start
			)
		);
		$hits = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT hits FROM %i WHERE rl_key = %s AND window_start = %d', $table, $key, $window_start )
		);
		return $hits <= $limit;
	}

	/** Removes windows older than two days. */
	public static function cleanup(): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare( 'DELETE FROM %i WHERE window_start < %d', Schema::table( 'rate_limits' ), time() - 2 * DAY_IN_SECONDS )
		);
	}
}
