<?php
/**
 * Agent ticket queue: views, search, sorting, pagination, change fingerprint.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketQueue {

	public const VIEWS = array( 'all', 'mine', 'unassigned', 'new', 'open', 'in_progress', 'waiting_customer', 'waiting_staff', 'overdue', 'resolved', 'closed', 'spam' );
	public const SORTS = array( 'updated', 'newest', 'oldest', 'priority', 'sla' );

	/**
	 * @param array<string,mixed> $filters view, team_id, category_id, priority, q, sort, page, per_page.
	 * @return array{items:array<int,array<string,mixed>>,total:int,page:int,per_page:int,fingerprint:string}
	 */
	public static function query( int $user_id, array $filters ): array {
		global $wpdb;
		[ $where, $args ] = self::where( $user_id, $filters );

		$order = match ( $filters['sort'] ?? 'updated' ) {
			'newest'   => 't.created_at DESC, t.id DESC',
			'oldest'   => 't.created_at ASC, t.id ASC',
			'priority' => "FIELD(t.priority, 'urgent', 'high', 'normal', 'low'), t.last_activity_at DESC",
			'sla'      => 'next_due IS NULL, next_due ASC, t.id ASC',
			default    => 't.last_activity_at DESC, t.id DESC',
		};
		$per_page = max( 1, min( 50, (int) ( $filters['per_page'] ?? 25 ) ) );
		$page     = max( 1, (int) ( $filters['page'] ?? 1 ) );
		$from     = "FROM %i t WHERE {$where}";
		$base     = array_merge( array( Schema::table( 'tickets' ) ), $args );

		$stats = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS total, MAX(t.updated_at) AS changed {$from}", $base ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- fragments are fixed SQL with placeholders; values are passed to prepare().
		$rows  = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT t.*, CASE
					WHEN t.status IN ('resolved','closed','spam') THEN NULL
					WHEN t.first_response_at IS NULL THEN LEAST(COALESCE(t.first_response_due_at, '9999-12-31'), COALESCE(IF(t.sla_paused_at IS NULL, t.resolution_due_at, NULL), '9999-12-31'))
					WHEN t.sla_paused_at IS NULL THEN t.resolution_due_at
					ELSE NULL END AS next_due
				{$from} ORDER BY {$order} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( $base, array( $per_page, ( $page - 1 ) * $per_page ) )
			)
		);

		$items = array();
		foreach ( $rows as $t ) {
			$items[] = self::summary( $t );
		}
		return array(
			'items'       => $items,
			'total'       => (int) $stats->total,
			'page'        => $page,
			'per_page'    => $per_page,
			'fingerprint' => md5( $stats->total . '|' . $stats->changed ),
		);
	}

	/** @return array<string,mixed> */
	public static function summary( object $t ): array {
		$category = $t->category_id ? TicketCategories::find( (int) $t->category_id ) : null;
		return array(
			'id'            => (int) $t->id,
			'number'        => $t->ticket_number,
			'subject'       => $t->subject,
			'status'        => $t->status,
			'priority'      => $t->priority,
			// Email address only for people allowed to see contact details.
			'requester'     => current_user_can( Caps::CONTACTS_VIEW ) ? array(
				'name'  => $t->requester_name,
				'email' => $t->requester_email,
			) : array(
				'name' => $t->requester_name,
			),
			'category'      => $category ? array(
				'id'   => (int) $category->id,
				'name' => $category->name,
			) : null,
			'owner'         => $t->owner_id ? array(
				'id'   => (int) $t->owner_id,
				'name' => Messages::agent_name( (int) $t->owner_id ),
			) : null,
			'team_id'       => $t->team_id ? (int) $t->team_id : null,
			'sla'           => Sla::state( $t ),
			'created_at'    => Text::iso( $t->created_at ),
			'last_activity' => Text::iso( $t->last_activity_at ),
		);
	}

	/**
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private static function where( int $user_id, array $filters ): array {
		global $wpdb;
		[ $scope, $args ] = AgentScope::ticket_sql( $user_id );
		$parts            = array( $scope );
		$view             = in_array( $filters['view'] ?? 'all', self::VIEWS, true ) ? ( $filters['view'] ?? 'all' ) : 'all';
		$open             = "t.status IN ('new','open','in_progress','waiting_customer','waiting_staff')";

		switch ( $view ) {
			case 'mine':
				$parts[] = "t.owner_id = %d AND {$open}";
				$args[]  = $user_id;
				break;
			case 'unassigned':
				$parts[] = "t.owner_id IS NULL AND {$open}";
				break;
			case 'overdue':
				$parts[] = "{$open} AND ((t.first_response_at IS NULL AND t.first_response_due_at < %s) OR (t.sla_paused_at IS NULL AND t.resolution_due_at < %s))";
				array_push( $args, Clock::now(), Clock::now() );
				break;
			case 'all':
				$parts[] = $open;
				break;
			default:
				$parts[] = 't.status = %s';
				$args[]  = $view;
		}
		foreach ( array( 'team_id', 'category_id' ) as $key ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$parts[] = "t.{$key} = %d";
				$args[]  = (int) $filters[ $key ];
			}
		}
		if ( ! empty( $filters['priority'] ) && in_array( $filters['priority'], Tickets::PRIORITIES, true ) ) {
			$parts[] = 't.priority = %s';
			$args[]  = $filters['priority'];
		}
		$q = trim( (string) ( $filters['q'] ?? '' ) );
		if ( '' !== $q ) {
			$number = TicketNumbers::normalize( $q );
			if ( TicketNumbers::is_well_formed( $number ) ) {
				$parts[] = 't.ticket_number = %s';
				$args[]  = $number;
			} else {
				$like = '%' . $wpdb->esc_like( substr( $q, 0, 100 ) ) . '%';
				// Searching by email address needs permission to see contact details.
				if ( user_can( $user_id, Caps::CONTACTS_VIEW ) ) {
					$parts[] = '(t.subject LIKE %s OR t.requester_name LIKE %s OR t.requester_email LIKE %s OR EXISTS (SELECT 1 FROM %i r WHERE r.ticket_id = t.id AND r.body LIKE %s))';
					array_push( $args, $like, $like, $like, Schema::table( 'ticket_replies' ), $like );
				} else {
					$parts[] = '(t.subject LIKE %s OR t.requester_name LIKE %s OR EXISTS (SELECT 1 FROM %i r WHERE r.ticket_id = t.id AND r.body LIKE %s))';
					array_push( $args, $like, $like, Schema::table( 'ticket_replies' ), $like );
				}
			}
		}
		return array( implode( ' AND ', $parts ), $args );
	}
}
