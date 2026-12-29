<?php
/**
 * Picks an agent for a new or transferred chat.
 *
 * Only online agents with spare capacity (and team membership, when the chat
 * belongs to a team) are considered. The pick is a suggestion: the actual
 * assignment is a conditional UPDATE, so a lost race leaves the chat queued.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Routing {

	public static function mode_for( ?int $team_id ): string {
		if ( $team_id ) {
			$team = Teams::find( $team_id );
			if ( $team && 'inherit' !== $team->routing_mode ) {
				return $team->routing_mode;
			}
		}
		return (string) Settings::get( 'chat_routing' );
	}

	public static function pick_agent( ?int $team_id ): ?int {
		$mode = self::mode_for( $team_id );
		if ( 'manual' === $mode ) {
			return null;
		}
		$candidates = array_filter(
			Presence::available_agents( $team_id ),
			static fn( $a ) => 0 === $a->max_chats || $a->load < $a->max_chats
		);
		if ( ! $candidates ) {
			return null;
		}
		ksort( $candidates );

		if ( 'round_robin' === $mode ) {
			return self::next_round_robin( $team_id, array_keys( $candidates ) );
		}

		// Least active: fewest open chats, lowest user id breaks ties.
		usort( $candidates, static fn( $a, $b ) => array( $a->load, $a->user_id ) <=> array( $b->load, $b->user_id ) );
		return $candidates[0]->user_id;
	}

	/**
	 * Picks an agent for a ticket. Presence does not matter for asynchronous
	 * work; active agents who can reply, are in the team and under their
	 * ticket limit are candidates.
	 */
	public static function pick_ticket_agent( ?int $team_id ): ?int {
		global $wpdb;
		$mode = (string) Settings::get( 'ticket_routing' );
		if ( $team_id ) {
			$team = Teams::find( $team_id );
			if ( $team && 'inherit' !== $team->routing_mode ) {
				$mode = $team->routing_mode;
			}
		}
		if ( 'manual' === $mode ) {
			return null;
		}
		$agents  = Schema::table( 'agents' );
		$tickets = Schema::table( 'tickets' );
		$load    = "(SELECT COUNT(*) FROM %i t WHERE t.owner_id = a.user_id AND t.status IN ('new','open','in_progress','waiting_customer','waiting_staff'))";
		$rows    = $team_id
			? $wpdb->get_results( $wpdb->prepare( "SELECT a.user_id, a.max_tickets, {$load} AS load_count FROM %i a INNER JOIN %i m ON m.user_id = a.user_id AND m.team_id = %d WHERE a.is_active = 1", $tickets, $agents, Schema::table( 'team_members' ), $team_id ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
			: $wpdb->get_results( $wpdb->prepare( "SELECT a.user_id, a.max_tickets, {$load} AS load_count FROM %i a WHERE a.is_active = 1", $tickets, $agents ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().

		$candidates = array();
		foreach ( $rows as $row ) {
			$uid = (int) $row->user_id;
			if ( ! user_can( $uid, \SoftTara\LiveChatSupport\Auth\Capabilities::TICKET_REPLY ) ) {
				continue;
			}
			if ( (int) $row->max_tickets > 0 && (int) $row->load_count >= (int) $row->max_tickets ) {
				continue;
			}
			$candidates[ $uid ] = (object) array(
				'user_id' => $uid,
				'load'    => (int) $row->load_count,
			);
		}
		if ( ! $candidates ) {
			return null;
		}
		ksort( $candidates );
		if ( 'round_robin' === $mode ) {
			$key     = $team_id ? 'softtara_slcs_rr_ticket_team_' . $team_id : 'softtara_slcs_rr_ticket';
			$pointer = (int) get_option( $key, 0 );
			$next    = array_key_first( $candidates );
			foreach ( array_keys( $candidates ) as $uid ) {
				if ( $uid > $pointer ) {
					$next = $uid;
					break;
				}
			}
			update_option( $key, $next, false );
			return $next;
		}
		usort( $candidates, static fn( $a, $b ) => array( $a->load, $a->user_id ) <=> array( $b->load, $b->user_id ) );
		return $candidates[0]->user_id;
	}

	/**
	 * @param int[] $user_ids Sorted ascending.
	 */
	private static function next_round_robin( ?int $team_id, array $user_ids ): int {
		global $wpdb;
		$pointer = $team_id
			? (int) $wpdb->get_var( $wpdb->prepare( 'SELECT rr_pointer FROM %i WHERE id = %d', Schema::table( 'teams' ), $team_id ) )
			: (int) get_option( 'softtara_slcs_rr_pointer', 0 );

		$next = $user_ids[0];
		foreach ( $user_ids as $uid ) {
			if ( $uid > $pointer ) {
				$next = $uid;
				break;
			}
		}
		if ( $team_id ) {
			$wpdb->update( Schema::table( 'teams' ), array( 'rr_pointer' => $next ), array( 'id' => $team_id ) );
		} else {
			update_option( 'softtara_slcs_rr_pointer', $next, false );
		}
		return $next;
	}
}
