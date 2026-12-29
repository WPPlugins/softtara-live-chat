<?php
/**
 * Which chats an agent may see.
 *
 * With "See work across all teams" an agent sees everything. Otherwise:
 * chats without a team, chats of their teams, chats they own and chats they
 * actively take part in. The same rule is applied in PHP and in SQL.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Auth;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Services\Participants;
use SoftTara\LiveChatSupport\Services\Teams;

defined( 'ABSPATH' ) || exit;

final class AgentScope {

	public static function can_view_conversation( int $user_id, object $conversation ): bool {
		if ( ! user_can( $user_id, Capabilities::CHAT_VIEW ) ) {
			return false;
		}
		if ( user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) ) {
			return true;
		}
		if ( ! $conversation->team_id || (int) $conversation->owner_id === $user_id ) {
			return true;
		}
		if ( Teams::is_member( (int) $conversation->team_id, $user_id ) ) {
			return true;
		}
		return null !== Participants::role( (int) $conversation->id, $user_id );
	}

	public static function can_view_ticket( int $user_id, object $ticket ): bool {
		if ( ! user_can( $user_id, Capabilities::TICKET_VIEW ) ) {
			return false;
		}
		// Spam is moderation work: only people who may delete tickets see it.
		if ( 'spam' === $ticket->status && ! user_can( $user_id, Capabilities::TICKET_DELETE ) ) {
			return false;
		}
		if ( user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) ) {
			return true;
		}
		if ( ! $ticket->team_id || (int) $ticket->owner_id === $user_id || Teams::is_member( (int) $ticket->team_id, $user_id ) ) {
			return true;
		}
		return in_array( $user_id, \SoftTara\LiveChatSupport\Services\Tickets::followers( (int) $ticket->id ), true );
	}

	/**
	 * SQL condition for tickets alias "t".
	 *
	 * @return array{0:string,1:array<int,mixed>}
	 */
	public static function ticket_sql( int $user_id ): array {
		$parts = array();
		$args  = array();
		if ( ! user_can( $user_id, Capabilities::TICKET_DELETE ) ) {
			$parts[] = "t.status <> 'spam'";
		}
		if ( ! user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) ) {
			$sql      = '(t.team_id IS NULL OR t.owner_id = %d OR EXISTS (SELECT 1 FROM %i tf WHERE tf.ticket_id = t.id AND tf.user_id = %d)';
			$args     = array( $user_id, Schema::table( 'ticket_followers' ), $user_id );
			$team_ids = Teams::ids_for_user( $user_id );
			if ( $team_ids ) {
				$sql .= ' OR t.team_id IN (' . implode( ',', array_fill( 0, count( $team_ids ), '%d' ) ) . ')';
				$args = array_merge( $args, $team_ids );
			}
			$parts[] = $sql . ')';
		}
		return array( $parts ? implode( ' AND ', $parts ) : '1=1', $args );
	}

	/**
	 * SQL condition for alias "c" with its prepared arguments.
	 *
	 * @return array{0:string,1:array<int,mixed>}
	 */
	public static function conversation_sql( int $user_id ): array {
		if ( user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) ) {
			return array( '1=1', array() );
		}
		$sql      = "(c.team_id IS NULL OR c.owner_id = %d OR EXISTS (SELECT 1 FROM %i sp WHERE sp.conversation_id = c.id AND sp.user_id = %d AND sp.left_at IS NULL AND sp.role IN ('owner','participant'))";
		$args     = array( $user_id, Schema::table( 'conversation_participants' ), $user_id );
		$team_ids = Teams::ids_for_user( $user_id );
		if ( $team_ids ) {
			$sql .= ' OR c.team_id IN (' . implode( ',', array_fill( 0, count( $team_ids ), '%d' ) ) . ')';
			$args = array_merge( $args, $team_ids );
		}
		return array( $sql . ')', $args );
	}
}
