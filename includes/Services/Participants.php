<?php
/**
 * Agents taking part in a chat, and per-agent read cursors.
 *
 * Roles: owner, participant (both grant access to the chat), viewer (only
 * tracks read state for someone who opened it; grants nothing).
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Participants {

	public static function role( int $conversation_id, int $user_id ): ?string {
		global $wpdb;
		$role = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT role FROM %i WHERE conversation_id = %d AND user_id = %d AND left_at IS NULL AND role IN ('owner','participant')",
				Schema::table( 'conversation_participants' ),
				$conversation_id,
				$user_id
			)
		);
		return $role ? (string) $role : null;
	}

	/**
	 * @return bool True when the user was not an active participant before.
	 */
	public static function set_role( int $conversation_id, int $user_id, string $role ): bool {
		global $wpdb;
		$was = self::role( $conversation_id, $user_id );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (conversation_id, user_id, role, joined_at) VALUES (%d, %d, %s, %s)
				ON DUPLICATE KEY UPDATE role = VALUES(role), left_at = NULL',
				Schema::table( 'conversation_participants' ),
				$conversation_id,
				$user_id,
				$role,
				Clock::now()
			)
		);
		return null === $was;
	}

	public static function leave( int $conversation_id, int $user_id ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET left_at = %s, role = 'participant' WHERE conversation_id = %d AND user_id = %d",
				Schema::table( 'conversation_participants' ),
				Clock::now(),
				$conversation_id,
				$user_id
			)
		);
	}

	/** Moves an agent's read cursor forward (never backward). */
	public static function mark_read( int $conversation_id, int $user_id, int $message_id ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (conversation_id, user_id, role, last_read_message_id, joined_at) VALUES (%d, %d, 'viewer', %d, %s)
				ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id))",
				Schema::table( 'conversation_participants' ),
				$conversation_id,
				$user_id,
				$message_id,
				Clock::now()
			)
		);
	}

	/** Highest message id any working agent has read (for visitor "seen" receipts). */
	public static function agents_read_up_to( int $conversation_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT MAX(last_read_message_id) FROM %i WHERE conversation_id = %d AND role IN ('owner','participant')",
				Schema::table( 'conversation_participants' ),
				$conversation_id
			)
		);
	}

	/** @return array<int,array{user_id:int,role:string,last_read_message_id:int}> */
	public static function active( int $conversation_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT user_id, role, last_read_message_id FROM %i WHERE conversation_id = %d AND left_at IS NULL AND role IN ('owner','participant') ORDER BY role = 'owner' DESC, joined_at ASC",
				Schema::table( 'conversation_participants' ),
				$conversation_id
			)
		);
		return array_map(
			static fn( $r ) => array(
				'user_id'              => (int) $r->user_id,
				'role'                 => $r->role,
				'last_read_message_id' => (int) $r->last_read_message_id,
			),
			$rows
		);
	}

	public static function visitor_mark_read( object $conversation, int $message_id ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET visitor_last_read_id = GREATEST(visitor_last_read_id, LEAST(%d, last_message_id)) WHERE id = %d',
				Schema::table( 'conversations' ),
				$message_id,
				(int) $conversation->id
			)
		);
	}
}
