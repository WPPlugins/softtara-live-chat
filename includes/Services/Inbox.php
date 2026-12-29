<?php
/**
 * Agent inbox listing: filters, search, sorting, pagination and a change
 * fingerprint so the workspace can poll cheaply.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Inbox {

	public const VIEWS = array( 'all', 'mine', 'unread', 'queued', 'pending', 'resolved', 'closed', 'spam' );
	public const SORTS = array( 'activity', 'newest', 'oldest', 'priority' );

	/**
	 * @param array{view?:string,team_id?:int,priority?:string,q?:string,sort?:string,page?:int,per_page?:int} $filters
	 * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,fingerprint:string}
	 */
	public static function query( int $user_id, array $filters ): array {
		global $wpdb;
		$c  = Schema::table( 'conversations' );
		$ct = Schema::table( 'contacts' );
		$p  = Schema::table( 'conversation_participants' );
		$m  = Schema::table( 'messages' );

		[ $where, $args ] = self::where( $user_id, $filters );

		$order = match ( $filters['sort'] ?? 'activity' ) {
			'newest'   => 'c.created_at DESC, c.id DESC',
			'oldest'   => 'c.created_at ASC, c.id ASC',
			'priority' => "FIELD(c.priority, 'urgent', 'high', 'normal', 'low'), c.last_activity_at DESC",
			default    => 'c.last_activity_at DESC, c.id DESC',
		};
		$per_page = max( 1, min( 50, (int) ( $filters['per_page'] ?? 25 ) ) );
		$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );

		$from = "FROM %i c LEFT JOIN %i ct ON ct.id = c.contact_id LEFT JOIN %i rp ON rp.conversation_id = c.id AND rp.user_id = %d WHERE {$where}";
		$base = array_merge( array( $c, $ct, $p, $user_id ), $args );

		$stats = $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( "SELECT COUNT(*) AS total, MAX(c.updated_at) AS changed, COALESCE(SUM(c.last_message_id), 0) AS msgs {$from}", $base ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- built from fixed fragments and placeholders.
		);
		$rows  = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT c.*, ct.name AS contact_name, ct.email AS contact_email,
				EXISTS (SELECT 1 FROM %i um WHERE um.conversation_id = c.id AND um.author_type = 'visitor' AND um.id > COALESCE(rp.last_read_message_id, 0)) AS is_unread
				{$from} ORDER BY {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( $m ), $base, array( $per_page, ( $page - 1 ) * $per_page ) )
			)
		);

		// Email addresses only for people allowed to see contact details.
		$show_email = user_can( $user_id, Caps::CONTACTS_VIEW );
		$items      = array();
		foreach ( $rows as $row ) {
			$last    = Messages::last_public( (int) $row->id );
			$items[] = array(
				'id'            => (int) $row->id,
				'status'        => $row->status,
				'priority'      => $row->priority,
				'is_offline'    => (bool) $row->is_offline,
				'unread'        => (bool) $row->is_unread,
				'contact'       => $show_email ? array(
					'id'    => (int) $row->contact_id,
					'name'  => (string) $row->contact_name,
					'email' => (string) $row->contact_email,
				) : array(
					'id'   => (int) $row->contact_id,
					'name' => (string) $row->contact_name,
				),
				'owner'         => $row->owner_id ? array(
					'id'   => (int) $row->owner_id,
					'name' => Messages::agent_name( (int) $row->owner_id ),
				) : null,
				'team_id'       => $row->team_id ? (int) $row->team_id : null,
				'subject'       => (string) $row->subject,
				'preview'       => $last ? Text::excerpt( $last->body, 120 ) : '',
				'preview_from'  => $last ? $last->author_type : null,
				'rating'        => null === $row->rating ? null : (int) $row->rating,
				'created_at'    => Text::iso( $row->created_at ),
				'last_activity' => Text::iso( $row->last_activity_at ),
			);
		}

		return array(
			'items'       => $items,
			'total'       => (int) $stats->total,
			'page'        => $page,
			'per_page'    => $per_page,
			'fingerprint' => md5( $stats->total . '|' . $stats->changed . '|' . $stats->msgs ),
		);
	}

	/**
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private static function where( int $user_id, array $filters ): array {
		[ $scope_sql, $args ] = AgentScope::conversation_sql( $user_id );
		$parts                = array( $scope_sql );

		$view = in_array( $filters['view'] ?? 'all', self::VIEWS, true ) ? ( $filters['view'] ?? 'all' ) : 'all';
		switch ( $view ) {
			case 'mine':
				$parts[] = "c.owner_id = %d AND c.status IN ('open','pending')";
				$args[]  = $user_id;
				break;
			case 'unread':
				$parts[] = "c.status IN ('queued','open','pending') AND EXISTS (SELECT 1 FROM %i un WHERE un.conversation_id = c.id AND un.author_type = 'visitor' AND un.id > COALESCE(rp.last_read_message_id, 0))";
				$args[]  = Schema::table( 'messages' );
				break;
			case 'queued':
				$parts[] = "c.status = 'queued'";
				break;
			case 'pending':
			case 'resolved':
			case 'spam':
				$parts[] = 'c.status = %s';
				$args[]  = $view;
				break;
			case 'closed':
				$parts[] = "c.status IN ('resolved','closed')";
				break;
			default:
				$parts[] = "c.status IN ('queued','open','pending')";
		}

		if ( ! empty( $filters['team_id'] ) ) {
			$parts[] = 'c.team_id = %d';
			$args[]  = (int) $filters['team_id'];
		}
		if ( ! empty( $filters['priority'] ) && in_array( $filters['priority'], Conversations::PRIORITIES, true ) ) {
			$parts[] = 'c.priority = %s';
			$args[]  = $filters['priority'];
		}
		$q = trim( (string) ( $filters['q'] ?? '' ) );
		if ( '' !== $q ) {
			global $wpdb;
			$like = '%' . $wpdb->esc_like( substr( $q, 0, 100 ) ) . '%';
			// Searching by email address needs permission to see contact details.
			if ( user_can( $user_id, Caps::CONTACTS_VIEW ) ) {
				$parts[] = '(ct.name LIKE %s OR ct.email LIKE %s OR c.subject LIKE %s OR EXISTS (SELECT 1 FROM %i sm WHERE sm.conversation_id = c.id AND sm.body LIKE %s))';
				array_push( $args, $like, $like, $like, Schema::table( 'messages' ), $like );
			} else {
				$parts[] = '(ct.name LIKE %s OR c.subject LIKE %s OR EXISTS (SELECT 1 FROM %i sm WHERE sm.conversation_id = c.id AND sm.body LIKE %s))';
				array_push( $args, $like, $like, Schema::table( 'messages' ), $like );
			}
			if ( ctype_digit( $q ) ) {
				$parts[ count( $parts ) - 1 ] = '(' . end( $parts ) . ' OR c.id = %d)';
				$args[]                       = (int) $q;
			}
		}
		return array( implode( ' AND ', $parts ), $args );
	}
}
