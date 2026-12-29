<?php
/**
 * Durable change history for conversations and tickets.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class AuditLog {

	public static function record( string $object_type, int $object_id, string $actor_type, ?int $actor_id, string $action, mixed $old_value = null, mixed $new_value = null ): void {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'audit_log' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'actor_type'  => $actor_type,
				'actor_id'    => $actor_id,
				'action'      => substr( $action, 0, 50 ),
				'old_value'   => null === $old_value ? null : ( is_scalar( $old_value ) ? (string) $old_value : wp_json_encode( $old_value ) ),
				'new_value'   => null === $new_value ? null : ( is_scalar( $new_value ) ? (string) $new_value : wp_json_encode( $new_value ) ),
				'created_at'  => Clock::now(),
			)
		);
	}

	/**
	 * @return object[]
	 */
	public static function for_object( string $object_type, int $object_id, int $limit = 100 ): array {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE object_type = %s AND object_id = %d ORDER BY id DESC LIMIT %d',
				Schema::table( 'audit_log' ),
				$object_type,
				$object_id,
				max( 1, min( 500, $limit ) )
			)
		);
	}

	public static function delete_for_object( string $object_type, int $object_id ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'audit_log' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			)
		);
	}
}
