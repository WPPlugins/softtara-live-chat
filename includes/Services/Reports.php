<?php
/**
 * Report calculations.
 *
 * Periods are whole days in the site's time zone. Times are reported as
 * medians and 90th percentiles (seconds), which a single very slow case
 * cannot distort the way an average can. Everything respects the viewer's
 * team scope, and spam is always excluded.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Reports {

	public const MAX_DAYS = 366;
	public const ROW_CAP  = 50000;

	/**
	 * Validates a period given as site-time dates (Y-m-d, inclusive).
	 *
	 * @return array{from:string,to:string,days:int,utc_from:string,utc_to:string}|\WP_Error
	 */
	public static function period( string $from, string $to ) {
		$tz = wp_timezone();
		$f  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $from, $tz );
		$t  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $to, $tz );
		if ( ! $f || ! $t || $f->format( 'Y-m-d' ) !== $from || $t->format( 'Y-m-d' ) !== $to ) {
			return new \WP_Error( 'invalid_period', __( 'Choose valid start and end dates.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( $t < $f ) {
			return new \WP_Error( 'invalid_period', __( 'The end date must be on or after the start date.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$days = (int) $f->diff( $t )->days + 1;
		if ( $days > self::MAX_DAYS ) {
			/* translators: %d: maximum number of days */
			return new \WP_Error( 'period_too_long', sprintf( __( 'Choose a period of up to %d days.', 'softtara-live-chat' ), self::MAX_DAYS ), array( 'status' => 400 ) );
		}
		$utc = new \DateTimeZone( 'UTC' );
		return array(
			'from'     => $from,
			'to'       => $to,
			'days'     => $days,
			'utc_from' => $f->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			'utc_to'   => $t->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), // Exclusive.
		);
	}

	/** The same number of days immediately before a period. */
	public static function previous( array $period ): array {
		$tz   = wp_timezone();
		$from = \DateTimeImmutable::createFromFormat( '!Y-m-d', $period['from'], $tz );
		return self::period( $from->modify( '-' . $period['days'] . ' days' )->format( 'Y-m-d' ), $from->modify( '-1 day' )->format( 'Y-m-d' ) );
	}

	/**
	 * Full report for one period, with headline figures for the previous one.
	 *
	 * @return array<string,mixed>
	 */
	public static function build( int $user_id, array $period, ?int $team_id ): array {
		$chats   = self::chat_rows( $user_id, $period, $team_id );
		$tickets = self::ticket_rows( $user_id, $period, $team_id );
		$prev    = self::previous( $period );
		$prev_c  = self::chat_rows( $user_id, $prev, $team_id );
		$prev_t  = self::ticket_rows( $user_id, $prev, $team_id );

		return array(
			'period'   => array(
				'from' => $period['from'],
				'to'   => $period['to'],
				'days' => $period['days'],
			),
			'previous' => array(
				'from' => $prev['from'],
				'to'   => $prev['to'],
			),
			'chats'    => self::chat_report( $chats, $period ) + array( 'previous' => self::chat_headline( $prev_c ) ),
			'tickets'  => self::ticket_report( $user_id, $tickets, $period, $team_id ) + array( 'previous' => self::ticket_headline( $prev_t ) ),
			'agents'   => self::agent_report( $user_id, $period, $team_id, $chats, $tickets ),
			'capped'   => count( $chats ) >= self::ROW_CAP || count( $tickets ) >= self::ROW_CAP,
		);
	}

	/* Rows ------------------------------------------------------------- */

	/** @return object[] */
	public static function chat_rows( int $user_id, array $period, ?int $team_id ): array {
		global $wpdb;
		[ $scope, $args ] = AgentScope::conversation_sql( $user_id );
		$team             = $team_id ? ' AND c.team_id = ' . (int) $team_id : '';
		return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT c.id, c.created_at, c.first_response_at, c.resolved_at, c.status, c.owner_id, c.team_id, c.is_offline, c.rating, c.page_url
				FROM %i c WHERE c.created_at >= %s AND c.created_at < %s AND c.status <> 'spam' AND {$scope}{$team} ORDER BY c.id LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'conversations' ), $period['utc_from'], $period['utc_to'] ), $args, array( self::ROW_CAP ) )
			)
		);
	}

	/** @return object[] */
	public static function ticket_rows( int $user_id, array $period, ?int $team_id ): array {
		global $wpdb;
		[ $scope, $args ] = AgentScope::ticket_sql( $user_id );
		$team             = $team_id ? ' AND t.team_id = ' . (int) $team_id : '';
		return $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT t.id, t.ticket_number, t.created_at, t.first_response_at, t.resolved_at, t.status, t.priority, t.category_id, t.source, t.owner_id, t.team_id,
					t.first_response_due_at, t.resolution_due_at, t.sla_paused_at, t.reopen_count
				FROM %i t WHERE t.created_at >= %s AND t.created_at < %s AND t.status <> 'spam' AND {$scope}{$team} ORDER BY t.id LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'tickets' ), $period['utc_from'], $period['utc_to'] ), $args, array( self::ROW_CAP ) )
			)
		);
	}

	/* Chats ------------------------------------------------------------- */

	/** @return array<string,mixed> */
	public static function chat_headline( array $rows ): array {
		$first    = self::durations( $rows, 'created_at', 'first_response_at' );
		$ratings  = array_values( array_filter( array_map( static fn( $r ) => null === $r->rating ? null : (int) $r->rating, $rows ), static fn( $v ) => null !== $v ) );
		$answered = count( $first );
		return array(
			'total'                 => count( $rows ),
			'answered'              => $answered,
			'answered_rate'         => count( $rows ) ? round( $answered / count( $rows ) * 100, 1 ) : null,
			'offline'               => count( array_filter( $rows, static fn( $r ) => 1 === (int) $r->is_offline ) ),
			'first_response_median' => self::percentile( $first, 50 ),
			'first_response_p90'    => self::percentile( $first, 90 ),
			'first_response_avg'    => self::average( $first ),
			'resolution_median'     => self::percentile( self::durations( $rows, 'created_at', 'resolved_at' ), 50 ),
			'resolution_avg'        => self::average( self::durations( $rows, 'created_at', 'resolved_at' ) ),
			'ratings'               => count( $ratings ),
			'rating_average'        => $ratings ? round( array_sum( $ratings ) / count( $ratings ), 2 ) : null,
			'satisfaction'          => $ratings ? round( count( array_filter( $ratings, static fn( $v ) => $v >= 4 ) ) / count( $ratings ) * 100, 1 ) : null,
		);
	}

	/** @return array<string,mixed> */
	private static function chat_report( array $rows, array $period ): array {
		$days     = self::day_keys( $period );
		$started  = array_fill_keys( $days, 0 );
		$answered = array_fill_keys( $days, 0 );
		$heat     = array_fill( 1, 7, array_fill( 0, 24, 0 ) );
		$dist     = array_fill( 1, 5, 0 );
		$tz       = wp_timezone();
		foreach ( $rows as $r ) {
			$local = ( new \DateTimeImmutable( $r->created_at, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $tz );
			$day   = $local->format( 'Y-m-d' );
			if ( isset( $started[ $day ] ) ) {
				++$started[ $day ];
				if ( $r->first_response_at ) {
					++$answered[ $day ];
				}
			}
			++$heat[ (int) $local->format( 'N' ) ][ (int) $local->format( 'G' ) ];
			if ( null !== $r->rating && isset( $dist[ (int) $r->rating ] ) ) {
				++$dist[ (int) $r->rating ];
			}
		}
		$series = array();
		foreach ( $days as $day ) {
			$series[] = array(
				'day'      => $day,
				'started'  => $started[ $day ],
				'answered' => $answered[ $day ],
			);
		}
		$by_status = array();
		$pages     = array();
		foreach ( $rows as $r ) {
			$by_status[ $r->status ] = ( $by_status[ $r->status ] ?? 0 ) + 1;
			$path                    = (string) wp_parse_url( (string) $r->page_url, PHP_URL_PATH );
			if ( '' !== $path ) {
				$pages[ $path ] = ( $pages[ $path ] ?? 0 ) + 1;
			}
		}
		arsort( $pages );
		$status_list = array();
		foreach ( array( 'queued', 'open', 'pending', 'resolved', 'closed' ) as $st ) {
			$status_list[] = array(
				'status' => $st,
				'count'  => $by_status[ $st ] ?? 0,
			);
		}
		$page_list = array();
		foreach ( array_slice( $pages, 0, 8, true ) as $path => $n ) {
			$page_list[] = array(
				'page'  => $path,
				'count' => $n,
			);
		}
		return self::chat_headline( $rows ) + array(
			'by_status'    => $status_list,
			'top_pages'    => $page_list,
			'by_day'       => $series,
			'busiest'      => array_values( array_map( static fn( array $row ): array => array_values( $row ), $heat ) ), // Monday first, hours 0-23, site time.
			'rating_split' => array_values( $dist ),
		);
	}

	/* Tickets ----------------------------------------------------------- */

	/**
	 * Whether a ticket's targets were met: true, false, or null (no target / not decided yet).
	 *
	 * @return array{first:?bool,resolution:?bool}
	 */
	public static function sla_outcome( object $t, int $now ): array {
		$first = null;
		$due   = Clock::to_timestamp( $t->first_response_due_at );
		if ( $due ) {
			if ( $t->first_response_at ) {
				$first = Clock::to_timestamp( $t->first_response_at ) <= $due;
			} elseif ( $now > $due ) {
				$first = false;
			}
		}
		$res = null;
		$due = Clock::to_timestamp( $t->resolution_due_at );
		if ( $due ) {
			if ( $t->resolved_at && in_array( $t->status, array( 'resolved', 'closed' ), true ) ) {
				$res = Clock::to_timestamp( $t->resolved_at ) <= $due;
			} elseif ( ! $t->sla_paused_at && $now > $due ) {
				$res = false;
			}
		}
		return array(
			'first'      => $first,
			'resolution' => $res,
		);
	}

	/** @return array<string,mixed> */
	public static function ticket_headline( array $rows ): array {
		$now   = time();
		$first = array(
			'met'    => 0,
			'missed' => 0,
		);
		$res   = array(
			'met'    => 0,
			'missed' => 0,
		);
		foreach ( $rows as $t ) {
			$o = self::sla_outcome( $t, $now );
			if ( null !== $o['first'] ) {
				++$first[ $o['first'] ? 'met' : 'missed' ];
			}
			if ( null !== $o['resolution'] ) {
				++$res[ $o['resolution'] ? 'met' : 'missed' ];
			}
		}
		$rate = static fn( $x ) => ( $x['met'] + $x['missed'] ) ? round( $x['met'] / ( $x['met'] + $x['missed'] ) * 100, 1 ) : null;
		return array(
			'created'               => count( $rows ),
			'reopened'              => count( array_filter( $rows, static fn( $t ) => (int) $t->reopen_count > 0 ) ),
			'reopen_rate'           => count( $rows ) ? round( count( array_filter( $rows, static fn( $t ) => (int) $t->reopen_count > 0 ) ) / count( $rows ) * 100, 1 ) : null,
			'first_response_median' => self::percentile( self::durations( $rows, 'created_at', 'first_response_at' ), 50 ),
			'first_response_p90'    => self::percentile( self::durations( $rows, 'created_at', 'first_response_at' ), 90 ),
			'first_response_avg'    => self::average( self::durations( $rows, 'created_at', 'first_response_at' ) ),
			'resolution_median'     => self::percentile( self::durations( $rows, 'created_at', 'resolved_at' ), 50 ),
			'resolution_avg'        => self::average( self::durations( $rows, 'created_at', 'resolved_at' ) ),
			'sla_first'             => $first + array( 'rate' => $rate( $first ) ),
			'sla_resolution'        => $res + array( 'rate' => $rate( $res ) ),
		);
	}

	/** @return array<string,mixed> */
	private static function ticket_report( int $user_id, array $rows, array $period, ?int $team_id ): array {
		global $wpdb;
		[ $scope, $args ] = AgentScope::ticket_sql( $user_id );
		$team             = $team_id ? ' AND t.team_id = ' . (int) $team_id : '';
		$tz               = wp_timezone();
		$utc              = new \DateTimeZone( 'UTC' );

		// Resolved during the period, whenever they were opened.
		$resolved_rows = $wpdb->get_col( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT t.resolved_at FROM %i t WHERE t.resolved_at >= %s AND t.resolved_at < %s AND t.status IN ('resolved','closed') AND {$scope}{$team} LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'tickets' ), $period['utc_from'], $period['utc_to'] ), $args, array( self::ROW_CAP ) )
			)
		);
		$open_rows     = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare(
				"SELECT t.status, t.priority, t.team_id, COUNT(*) AS n FROM %i t WHERE t.status IN ('new','open','in_progress','waiting_customer','waiting_staff') AND {$scope}{$team} GROUP BY t.status, t.priority, t.team_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'tickets' ) ), $args )
			)
		);
		// Open requests right now, split three ways.
		$backlog = 0;
		$bl      = array(
			'status'   => array(),
			'priority' => array(),
			'team'     => array(),
		);
		foreach ( $open_rows as $o ) {
			$backlog                        += (int) $o->n;
			$bl['status'][ $o->status ]      = ( $bl['status'][ $o->status ] ?? 0 ) + (int) $o->n;
			$bl['priority'][ $o->priority ]  = ( $bl['priority'][ $o->priority ] ?? 0 ) + (int) $o->n;
			$bl['team'][ (int) $o->team_id ] = ( $bl['team'][ (int) $o->team_id ] ?? 0 ) + (int) $o->n;
		}
		$backlog_status = array();
		foreach ( array( 'new', 'open', 'in_progress', 'waiting_customer', 'waiting_staff' ) as $st ) {
			$backlog_status[] = array(
				'status' => $st,
				'count'  => $bl['status'][ $st ] ?? 0,
			);
		}
		$backlog_priority = array();
		foreach ( Tickets::PRIORITIES as $pr ) {
			$backlog_priority[] = array(
				'priority' => $pr,
				'count'    => $bl['priority'][ $pr ] ?? 0,
			);
		}
		arsort( $bl['team'] );
		$backlog_team = array();
		foreach ( $bl['team'] as $tid => $n ) {
			$tm             = $tid ? Teams::find( (int) $tid ) : null;
			$backlog_team[] = array(
				'team_id' => $tid ? (int) $tid : null,
				'name'    => $tm ? $tm->name : '',
				'count'   => $n,
			);
		}

		$days     = self::day_keys( $period );
		$created  = array_fill_keys( $days, 0 );
		$resolved = array_fill_keys( $days, 0 );
		foreach ( $rows as $t ) {
			$day = ( new \DateTimeImmutable( $t->created_at, $utc ) )->setTimezone( $tz )->format( 'Y-m-d' );
			if ( isset( $created[ $day ] ) ) {
				++$created[ $day ];
			}
		}
		foreach ( $resolved_rows as $at ) {
			$day = ( new \DateTimeImmutable( $at, $utc ) )->setTimezone( $tz )->format( 'Y-m-d' );
			if ( isset( $resolved[ $day ] ) ) {
				++$resolved[ $day ];
			}
		}
		$series = array();
		foreach ( $days as $day ) {
			$series[] = array(
				'day'      => $day,
				'created'  => $created[ $day ],
				'resolved' => $resolved[ $day ],
			);
		}

		$by         = static function ( string $field ) use ( $rows ): array {
			$out = array();
			foreach ( $rows as $t ) {
				$key         = (string) ( $t->{$field} ?? '' );
				$out[ $key ] = ( $out[ $key ] ?? 0 ) + 1;
			}
			arsort( $out );
			return $out;
		};
		$categories = array();
		foreach ( $by( 'category_id' ) as $id => $count ) {
			$cat          = $id ? TicketCategories::find( (int) $id ) : null;
			$categories[] = array(
				'id'    => $id ? (int) $id : null,
				'name'  => $cat ? $cat->name : '',
				'count' => $count,
			);
		}
		$priorities = array();
		foreach ( Tickets::PRIORITIES as $p ) {
			$priorities[] = array(
				'priority' => $p,
				'count'    => $by( 'priority' )[ $p ] ?? 0,
			);
		}
		$sources = array();
		foreach ( $by( 'source' ) as $source => $count ) {
			$sources[] = array(
				'source' => $source,
				'count'  => $count,
			);
		}

		return self::ticket_headline( $rows ) + array(
			'resolved'    => count( $resolved_rows ),
			'backlog_now' => $backlog,
			'backlog'     => array(
				'by_status'   => $backlog_status,
				'by_priority' => $backlog_priority,
				'by_team'     => $backlog_team,
			),
			'by_day'      => $series,
			'by_category' => $categories,
			'by_priority' => $priorities,
			'by_source'   => $sources,
		);
	}

	/* Agents ------------------------------------------------------------ */

	/** @return array<int,array<string,mixed>> */
	private static function agent_report( int $user_id, array $period, ?int $team_id, array $chats, array $tickets ): array {
		global $wpdb;
		$now = time();
		$per = array();
		$row = static function ( int $id ) use ( &$per ) {
			if ( ! isset( $per[ $id ] ) ) {
				$per[ $id ] = array(
					'user_id'          => $id,
					'name'             => Messages::agent_name( $id ),
					'chats'            => 0,
					'chat_replies'     => 0,
					'first'            => array(),
					'ratings'          => array(),
					'tickets_owned'    => 0,
					'ticket_replies'   => 0,
					'tickets_resolved' => 0,
					'sla'              => array(
						'met'    => 0,
						'missed' => 0,
					),
				);
			}
		};
		foreach ( $chats as $c ) {
			if ( ! $c->owner_id ) {
				continue;
			}
			$id = (int) $c->owner_id;
			$row( $id );
			++$per[ $id ]['chats'];
			if ( $c->first_response_at ) {
				$per[ $id ]['first'][] = max( 0, (int) Clock::to_timestamp( $c->first_response_at ) - (int) Clock::to_timestamp( $c->created_at ) );
			}
			if ( null !== $c->rating ) {
				$per[ $id ]['ratings'][] = (int) $c->rating;
			}
		}
		foreach ( $tickets as $t ) {
			if ( ! $t->owner_id ) {
				continue;
			}
			$id = (int) $t->owner_id;
			$row( $id );
			++$per[ $id ]['tickets_owned'];
			if ( $t->resolved_at && in_array( $t->status, array( 'resolved', 'closed' ), true ) ) {
				++$per[ $id ]['tickets_resolved'];
			}
			foreach ( self::sla_outcome( $t, $now ) as $met ) {
				if ( null !== $met ) {
					++$per[ $id ]['sla'][ $met ? 'met' : 'missed' ];
				}
			}
		}

		// Replies written during the period, limited to what the viewer may see.
		[ $cscope, $cargs ] = AgentScope::conversation_sql( $user_id );
		[ $tscope, $targs ] = AgentScope::ticket_sql( $user_id );
		$cteam              = $team_id ? ' AND c.team_id = ' . (int) $team_id : '';
		$tteam              = $team_id ? ' AND t.team_id = ' . (int) $team_id : '';
		$replies            = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT m.author_id, COUNT(*) AS n FROM %i m INNER JOIN %i c ON c.id = m.conversation_id
				WHERE m.author_type = 'agent' AND m.visibility = 'public' AND m.kind = 'text' AND m.created_at >= %s AND m.created_at < %s AND {$cscope}{$cteam} GROUP BY m.author_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'messages' ), Schema::table( 'conversations' ), $period['utc_from'], $period['utc_to'] ), $cargs )
			)
		);
		foreach ( $replies as $r ) {
			$row( (int) $r->author_id );
			$per[ (int) $r->author_id ]['chat_replies'] = (int) $r->n;
		}
		$replies = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT r.author_id, COUNT(*) AS n FROM %i r INNER JOIN %i t ON t.id = r.ticket_id
				WHERE r.author_type = 'agent' AND r.visibility = 'public' AND r.kind = 'text' AND r.created_at >= %s AND r.created_at < %s AND {$tscope}{$tteam} GROUP BY r.author_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'ticket_replies' ), Schema::table( 'tickets' ), $period['utc_from'], $period['utc_to'] ), $targs )
			)
		);
		foreach ( $replies as $r ) {
			$row( (int) $r->author_id );
			$per[ (int) $r->author_id ]['ticket_replies'] = (int) $r->n;
		}

		$out = array();
		foreach ( $per as $p ) {
			$sla   = $p['sla']['met'] + $p['sla']['missed'];
			$out[] = array(
				'user_id'               => $p['user_id'],
				'name'                  => $p['name'],
				'chats'                 => $p['chats'],
				'chat_replies'          => $p['chat_replies'],
				'first_response_median' => self::percentile( $p['first'], 50 ),
				'rating_average'        => $p['ratings'] ? round( array_sum( $p['ratings'] ) / count( $p['ratings'] ), 2 ) : null,
				'ratings'               => count( $p['ratings'] ),
				'tickets_owned'         => $p['tickets_owned'],
				'ticket_replies'        => $p['ticket_replies'],
				'tickets_resolved'      => $p['tickets_resolved'],
				'sla_rate'              => $sla ? round( $p['sla']['met'] / $sla * 100, 1 ) : null,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$by_load = ( $b['chats'] + $b['tickets_owned'] ) <=> ( $a['chats'] + $a['tickets_owned'] );
				return 0 !== $by_load ? $by_load : strcmp( $a['name'], $b['name'] );
			}
		);
		return $out;
	}

	/* Helpers ----------------------------------------------------------- */

	/** Mean in whole seconds, or null with no values (never a made-up zero). */
	public static function average( array $values ): ?int {
		return $values ? (int) round( array_sum( $values ) / count( $values ) ) : null;
	}

	/** @return int[] Seconds between two columns, where both are set. */
	public static function durations( array $rows, string $start, string $end ): array {
		$out = array();
		foreach ( $rows as $r ) {
			if ( $r->{$start} && $r->{$end} ) {
				$out[] = max( 0, (int) Clock::to_timestamp( $r->{$end} ) - (int) Clock::to_timestamp( $r->{$start} ) );
			}
		}
		return $out;
	}

	/**
	 * Nearest-rank percentile.
	 *
	 * @param int[] $values
	 */
	public static function percentile( array $values, int $p ): ?int {
		if ( ! $values ) {
			return null;
		}
		sort( $values );
		// Whole-number arithmetic: p/100 in floating point can round the rank the wrong way.
		$rank = intdiv( $p * count( $values ) + 99, 100 );
		return (int) $values[ max( 0, min( count( $values ) - 1, $rank - 1 ) ) ];
	}

	/** @return string[] Site-time dates in the period. */
	private static function day_keys( array $period ): array {
		$tz   = wp_timezone();
		$day  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $period['from'], $tz );
		$keys = array();
		for ( $i = 0; $i < $period['days']; $i++ ) {
			$keys[] = $day->format( 'Y-m-d' );
			$day    = $day->modify( '+1 day' );
		}
		return $keys;
	}
}
