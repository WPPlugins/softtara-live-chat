<?php
/**
 * Agent presence. An agent counts as online only while their workspace keeps
 * sending heartbeats; a closed or crashed tab expires after the heartbeat TTL.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Presence {

	public const STATES = array( 'online', 'away', 'offline' );

	public static function ttl(): int {
		return (int) Settings::get( 'agent_heartbeat_ttl' );
	}

	/**
	 * Records a heartbeat, optionally changing the chosen state.
	 *
	 * @return string|\WP_Error Effective presence.
	 */
	public static function heartbeat( int $user_id, ?string $state = null ) {
		global $wpdb;
		if ( ! AgentDirectory::get( $user_id ) ) {
			return new \WP_Error( 'not_agent', __( 'You are not set up as an agent.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$fields = array( 'last_heartbeat_at' => Clock::now() );
		if ( null !== $state ) {
			if ( ! in_array( $state, self::STATES, true ) ) {
				return new \WP_Error( 'invalid_presence', __( 'Choose online, away or offline.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['presence']        = $state;
			$fields['presence_set_at'] = Clock::now();
		}
		$wpdb->update( Schema::table( 'agents' ), $fields, array( 'user_id' => $user_id ) );
		AgentDirectory::flush( $user_id );
		if ( null !== $state ) {
			delete_transient( 'softtara_slcs_anyone_online' );
		}
		return self::effective( AgentDirectory::get( $user_id ) );
	}

	public static function effective( ?object $agent ): string {
		if ( ! $agent || ! (int) $agent->is_active || 'offline' === $agent->presence ) {
			return 'offline';
		}
		$beat = Clock::to_timestamp( $agent->last_heartbeat_at );
		if ( ! $beat || time() - $beat > self::ttl() ) {
			return 'offline';
		}
		return $agent->presence;
	}

	/**
	 * Agents who can take a chat right now, with their current load.
	 *
	 * @return array<int,object> user_id => {user_id, load, max_chats}
	 */
	public static function available_agents( ?int $team_id = null ): array {
		global $wpdb;
		$agents = Schema::table( 'agents' );
		$convs  = Schema::table( 'conversations' );
		$since  = Clock::ago( self::ttl() );

		if ( $team_id ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT a.user_id, a.max_chats, (SELECT COUNT(*) FROM %i c WHERE c.owner_id = a.user_id AND c.status IN ('open','pending')) AS load_count
					FROM %i a INNER JOIN %i m ON m.user_id = a.user_id AND m.team_id = %d
					WHERE a.is_active = 1 AND a.presence = 'online' AND a.last_heartbeat_at >= %s",
					$convs,
					$agents,
					Schema::table( 'team_members' ),
					$team_id,
					$since
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT a.user_id, a.max_chats, (SELECT COUNT(*) FROM %i c WHERE c.owner_id = a.user_id AND c.status IN ('open','pending')) AS load_count
					FROM %i a WHERE a.is_active = 1 AND a.presence = 'online' AND a.last_heartbeat_at >= %s",
					$convs,
					$agents,
					$since
				)
			);
		}

		$out = array();
		foreach ( $rows as $row ) {
			$uid = (int) $row->user_id;
			if ( ! user_can( $uid, Capabilities::CHAT_REPLY ) ) {
				continue;
			}
			$out[ $uid ] = (object) array(
				'user_id'   => $uid,
				'load'      => (int) $row->load_count,
				'max_chats' => (int) $row->max_chats,
			);
		}
		return $out;
	}

	public static function anyone_available( ?int $team_id = null ): bool {
		return (bool) self::available_agents( $team_id );
	}

	/**
	 * Cheap "is anyone online?" for visitor polling: one indexed query,
	 * cached for 15 seconds, no workload counting.
	 */
	public static function anyone_online(): bool {
		$cached = get_transient( 'softtara_slcs_anyone_online' );
		if ( false !== $cached ) {
			return '1' === $cached;
		}
		global $wpdb;
		$ids    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT user_id FROM %i WHERE is_active = 1 AND presence = 'online' AND last_heartbeat_at >= %s LIMIT 20",
				Schema::table( 'agents' ),
				Clock::ago( self::ttl() )
			)
		);
		$online = false;
		foreach ( $ids as $id ) {
			if ( user_can( (int) $id, Capabilities::CHAT_REPLY ) ) {
				$online = true;
				break;
			}
		}
		set_transient( 'softtara_slcs_anyone_online', $online ? '1' : '0', 15 );
		return $online;
	}
}
