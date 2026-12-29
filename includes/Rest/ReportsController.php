<?php
/**
 * Reports and CSV exports.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Services\Reports;
use SoftTara\LiveChatSupport\Services\TicketCategories;
use SoftTara\LiveChatSupport\Services\Teams;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Support\Clock;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class ReportsController extends Controller {

	public const TYPES = array( 'summary', 'chats', 'tickets', 'agents' );

	public function register(): void {
		$args = array(
			'from'    => array(
				'type'     => 'string',
				'pattern'  => '^\d{4}-\d{2}-\d{2}$',
				'required' => true,
			),
			'to'      => array(
				'type'     => 'string',
				'pattern'  => '^\d{4}-\d{2}-\d{2}$',
				'required' => true,
			),
			'team_id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
		);
		register_rest_route(
			self::NS,
			'/reports',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'report' ),
				'permission_callback' => $this->needs( Caps::REPORTS_VIEW ),
				'args'                => $args,
			)
		);
		register_rest_route(
			self::NS,
			'/reports/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => $this->needs( Caps::REPORTS_EXPORT ),
				'args'                => $args + array(
					'type' => array(
						'type'     => 'string',
						'enum'     => self::TYPES,
						'required' => true,
					),
				),
			)
		);
	}

	/** @return array|\WP_Error */
	private function period( \WP_REST_Request $request ) {
		$period = Reports::period( (string) $request['from'], (string) $request['to'] );
		if ( ! is_wp_error( $period ) && $request['team_id'] && ! Teams::find( (int) $request['team_id'] ) ) {
			return new \WP_Error( 'invalid_team', __( 'That team no longer exists.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		return $period;
	}

	public function report( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$period = $this->period( $request );
		if ( is_wp_error( $period ) ) {
			return $period;
		}
		return new \WP_REST_Response( Reports::build( get_current_user_id(), $period, $request['team_id'] ? (int) $request['team_id'] : null ) );
	}

	/**
	 * Streams a CSV file and ends the request.
	 *
	 * @return \WP_Error|void
	 */
	public function export( \WP_REST_Request $request ) {
		$period = $this->period( $request );
		if ( is_wp_error( $period ) ) {
			return $period;
		}
		$type     = (string) $request['type'];
		$filename = sprintf( 'softtara-%s-%s-to-%s.csv', $type, $period['from'], $period['to'] );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		self::write( $out, $type, $period, $request['team_id'] ? (int) $request['team_id'] : null, get_current_user_id() );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Writes one export to a stream (separate from sending, so it can be tested).
	 *
	 * @param resource $out
	 */
	public static function write( $out, string $type, array $period, ?int $team, int $me ): void {
		$personal = user_can( $me, Caps::CONTACTS_VIEW );
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 marker so spreadsheet programs read names correctly.
		$put = static function ( array $cells ) use ( $out ) {
			fputcsv( $out, array_map( array( self::class, 'cell' ), $cells ), ',', '"', '\\' );
		};

		if ( 'summary' === $type ) {
			$r = Reports::build( $me, $period, $team );
			$put( array( __( 'Measure', 'softtara-live-chat' ), $period['from'] . ' – ' . $period['to'], $r['previous']['from'] . ' – ' . $r['previous']['to'] ) );
			$c = $r['chats'];
			$t = $r['tickets'];
			foreach ( array(
				array( __( 'Chats started', 'softtara-live-chat' ), $c['total'], $c['previous']['total'] ),
				array( __( 'Chats answered (%)', 'softtara-live-chat' ), $c['answered_rate'], $c['previous']['answered_rate'] ),
				array( __( 'Messages left while offline', 'softtara-live-chat' ), $c['offline'], $c['previous']['offline'] ),
				array( __( 'Chat first reply, median (seconds)', 'softtara-live-chat' ), $c['first_response_median'], $c['previous']['first_response_median'] ),
				array( __( 'Chat first reply, 90th percentile (seconds)', 'softtara-live-chat' ), $c['first_response_p90'], $c['previous']['first_response_p90'] ),
				array( __( 'Chat first reply, average (seconds)', 'softtara-live-chat' ), $c['first_response_avg'], $c['previous']['first_response_avg'] ),
				array( __( 'Chat ratings', 'softtara-live-chat' ), $c['ratings'], $c['previous']['ratings'] ),
				array( __( 'Average rating (1-5)', 'softtara-live-chat' ), $c['rating_average'], $c['previous']['rating_average'] ),
				array( __( 'Satisfied, rated 4 or 5 (%)', 'softtara-live-chat' ), $c['satisfaction'], $c['previous']['satisfaction'] ),
				array( __( 'Requests opened', 'softtara-live-chat' ), $t['created'], $t['previous']['created'] ),
				array( __( 'Requests resolved', 'softtara-live-chat' ), $t['resolved'], '' ),
				array( __( 'Open requests now', 'softtara-live-chat' ), $t['backlog_now'], '' ),
				array( __( 'Request first reply, median (seconds)', 'softtara-live-chat' ), $t['first_response_median'], $t['previous']['first_response_median'] ),
				array( __( 'Request resolution, median (seconds)', 'softtara-live-chat' ), $t['resolution_median'], $t['previous']['resolution_median'] ),
				array( __( 'Request resolution, average (seconds)', 'softtara-live-chat' ), $t['resolution_avg'], $t['previous']['resolution_avg'] ),
				array( __( 'Request first reply, average (seconds)', 'softtara-live-chat' ), $t['first_response_avg'], $t['previous']['first_response_avg'] ),
				array( __( 'Requests reopened (%)', 'softtara-live-chat' ), $t['reopen_rate'], $t['previous']['reopen_rate'] ),
				array( __( 'First-reply target met (%)', 'softtara-live-chat' ), $t['sla_first']['rate'], $t['previous']['sla_first']['rate'] ),
				array( __( 'Resolution target met (%)', 'softtara-live-chat' ), $t['sla_resolution']['rate'], $t['previous']['sla_resolution']['rate'] ),
				array( __( 'Requests reopened', 'softtara-live-chat' ), $t['reopened'], $t['previous']['reopened'] ),
			) as $line ) {
				$put( $line );
			}
		} elseif ( 'agents' === $type ) {
			$r = Reports::build( $me, $period, $team );
			$put( array( __( 'Agent', 'softtara-live-chat' ), __( 'Chats owned', 'softtara-live-chat' ), __( 'Chat replies', 'softtara-live-chat' ), __( 'Chat first reply, median (seconds)', 'softtara-live-chat' ), __( 'Average rating', 'softtara-live-chat' ), __( 'Ratings', 'softtara-live-chat' ), __( 'Requests owned', 'softtara-live-chat' ), __( 'Request replies', 'softtara-live-chat' ), __( 'Requests resolved', 'softtara-live-chat' ), __( 'Targets met (%)', 'softtara-live-chat' ) ) );
			foreach ( $r['agents'] as $a ) {
				$put( array( $a['name'], $a['chats'], $a['chat_replies'], $a['first_response_median'], $a['rating_average'], $a['ratings'], $a['tickets_owned'], $a['ticket_replies'], $a['tickets_resolved'], $a['sla_rate'] ) );
			}
		} elseif ( 'chats' === $type ) {
			self::export_chats( $put, $me, $period, $team, $personal );
		} else {
			self::export_tickets( $put, $me, $period, $team, $personal );
		}
	}

	private static function export_chats( callable $put, int $me, array $period, ?int $team, bool $personal ): void {
		global $wpdb;
		[ $scope, $args ] = AgentScope::conversation_sql( $me );
		$team_sql         = $team ? ' AND c.team_id = ' . (int) $team : '';
		$head             = array( __( 'Chat', 'softtara-live-chat' ), __( 'Started', 'softtara-live-chat' ), __( 'Status', 'softtara-live-chat' ), __( 'Team', 'softtara-live-chat' ), __( 'Agent', 'softtara-live-chat' ), __( 'Left while offline', 'softtara-live-chat' ), __( 'First reply (seconds)', 'softtara-live-chat' ), __( 'Resolved', 'softtara-live-chat' ), __( 'Rating', 'softtara-live-chat' ), __( 'Page', 'softtara-live-chat' ) );
		if ( $personal ) {
			array_push( $head, __( 'Visitor name', 'softtara-live-chat' ), __( 'Visitor email', 'softtara-live-chat' ) );
		}
		$put( $head );
		$teams = self::team_names();
		$last  = 0;
		do {
			$rows  = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
					"SELECT c.*, ct.name AS cname, ct.email AS cemail FROM %i c LEFT JOIN %i ct ON ct.id = c.contact_id
					WHERE c.id > %d AND c.created_at >= %s AND c.created_at < %s AND c.status <> 'spam' AND {$scope}{$team_sql} ORDER BY c.id LIMIT 1000", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					array_merge( array( Schema::table( 'conversations' ), Schema::table( 'contacts' ), $last, $period['utc_from'], $period['utc_to'] ), $args )
				)
			);
			$batch = count( $rows );
			foreach ( $rows as $c ) {
				$last  = (int) $c->id;
				$cells = array(
					$c->id,
					self::local( $c->created_at ),
					$c->status,
					$c->team_id ? ( $teams[ (int) $c->team_id ] ?? '' ) : '',
					$c->owner_id ? Messages::agent_name( (int) $c->owner_id ) : '',
					(int) $c->is_offline ? __( 'yes', 'softtara-live-chat' ) : __( 'no', 'softtara-live-chat' ),
					$c->first_response_at ? (int) Clock::to_timestamp( $c->first_response_at ) - (int) Clock::to_timestamp( $c->created_at ) : '',
					self::local( $c->resolved_at ),
					$c->rating,
					$c->page_url,
				);
				if ( $personal ) {
					array_push( $cells, $c->cname, $c->cemail );
				}
				$put( $cells );
			}
		} while ( 1000 === $batch );
	}

	private static function export_tickets( callable $put, int $me, array $period, ?int $team, bool $personal ): void {
		global $wpdb;
		[ $scope, $args ] = AgentScope::ticket_sql( $me );
		$team_sql         = $team ? ' AND t.team_id = ' . (int) $team : '';
		$head             = array( __( 'Request', 'softtara-live-chat' ), __( 'Opened', 'softtara-live-chat' ), __( 'Subject', 'softtara-live-chat' ), __( 'Status', 'softtara-live-chat' ), __( 'Priority', 'softtara-live-chat' ), __( 'Topic', 'softtara-live-chat' ), __( 'Team', 'softtara-live-chat' ), __( 'Agent', 'softtara-live-chat' ), __( 'Came in by', 'softtara-live-chat' ), __( 'First reply (seconds)', 'softtara-live-chat' ), __( 'First-reply target', 'softtara-live-chat' ), __( 'Resolved', 'softtara-live-chat' ), __( 'Resolution (seconds)', 'softtara-live-chat' ), __( 'Resolution target', 'softtara-live-chat' ), __( 'Times reopened', 'softtara-live-chat' ) );
		if ( $personal ) {
			array_push( $head, __( 'Requester name', 'softtara-live-chat' ), __( 'Requester email', 'softtara-live-chat' ) );
		}
		$put( $head );
		$teams   = self::team_names();
		$cats    = array();
		$now     = time();
		$outcome = static fn( $v ) => null === $v ? '' : ( $v ? __( 'met', 'softtara-live-chat' ) : __( 'missed', 'softtara-live-chat' ) );
		$last    = 0;
		do {
			$rows  = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
					"SELECT t.* FROM %i t WHERE t.id > %d AND t.created_at >= %s AND t.created_at < %s AND t.status <> 'spam' AND {$scope}{$team_sql} ORDER BY t.id LIMIT 1000", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					array_merge( array( Schema::table( 'tickets' ), $last, $period['utc_from'], $period['utc_to'] ), $args )
				)
			);
			$batch = count( $rows );
			foreach ( $rows as $t ) {
				$last = (int) $t->id;
				if ( $t->category_id && ! isset( $cats[ (int) $t->category_id ] ) ) {
					$cat                           = TicketCategories::find( (int) $t->category_id );
					$cats[ (int) $t->category_id ] = $cat ? $cat->name : '';
				}
				$o     = Reports::sla_outcome( $t, $now );
				$open  = (int) Clock::to_timestamp( $t->created_at );
				$cells = array(
					$t->ticket_number,
					self::local( $t->created_at ),
					$t->subject,
					Tickets::status_label( $t->status ),
					Tickets::priority_label( $t->priority ),
					$t->category_id ? $cats[ (int) $t->category_id ] : '',
					$t->team_id ? ( $teams[ (int) $t->team_id ] ?? '' ) : '',
					$t->owner_id ? Messages::agent_name( (int) $t->owner_id ) : '',
					$t->source,
					$t->first_response_at ? (int) Clock::to_timestamp( $t->first_response_at ) - $open : '',
					$outcome( $o['first'] ),
					self::local( $t->resolved_at ),
					$t->resolved_at ? (int) Clock::to_timestamp( $t->resolved_at ) - $open : '',
					$outcome( $o['resolution'] ),
					(int) $t->reopen_count,
				);
				if ( $personal ) {
					array_push( $cells, $t->requester_name, $t->requester_email );
				}
				$put( $cells );
			}
		} while ( 1000 === $batch );
	}

	/**
	 * Makes a cell safe to open in a spreadsheet: text that a spreadsheet
	 * would treat as a formula is prefixed with an apostrophe.
	 */
	public static function cell( mixed $value ): string {
		$value = null === $value ? '' : (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			return "'" . $value;
		}
		return $value;
	}

	private static function local( ?string $utc ): string {
		$ts = Clock::to_timestamp( $utc );
		return $ts ? wp_date( 'Y-m-d H:i', $ts ) : '';
	}

	/** @return array<int,string> */
	private static function team_names(): array {
		$out = array();
		foreach ( Teams::all( true ) as $team ) {
			$out[ (int) $team->id ] = $team->name;
		}
		return $out;
	}
}
