<?php
/**
 * Service-level targets for tickets.
 *
 * - First response: due a target number of (business) minutes after creation.
 *   Met by the first public agent reply; automated receipts never count.
 * - Resolution: due a target after creation; the clock pauses while the ticket
 *   is waiting for the customer, and the due time moves by the paused time.
 * - Targets come from the ticket's priority, optionally overridden per category.
 * - Reopening starts a fresh resolution target.
 *
 * States: on_track, due_soon, breached (overdue now), paused, met, missed
 * (completed after the target), none.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Sla {

	public const PAUSE_STATUSES = array( 'waiting_customer' );

	public static function enabled(): bool {
		return (bool) Settings::get( 'sla_enabled' );
	}

	/**
	 * Target minutes for a priority, with optional category override.
	 *
	 * @return array{first_response:int,resolution:int}
	 */
	public static function targets( string $priority, ?int $category_id ): array {
		$all     = (array) Settings::get( 'sla_targets' );
		$targets = $all[ $priority ] ?? $all['normal'];
		if ( $category_id ) {
			$category  = TicketCategories::find( $category_id );
			$overrides = $category ? json_decode( (string) $category->sla_overrides, true ) : null;
			if ( is_array( $overrides ) && isset( $overrides[ $priority ] ) ) {
				foreach ( array( 'first_response', 'resolution' ) as $kind ) {
					if ( isset( $overrides[ $priority ][ $kind ] ) && (int) $overrides[ $priority ][ $kind ] > 0 ) {
						$targets[ $kind ] = (int) $overrides[ $priority ][ $kind ];
					}
				}
			}
		}
		return array(
			'first_response' => (int) $targets['first_response'],
			'resolution'     => (int) $targets['resolution'],
		);
	}

	/**
	 * Due times for a ticket, as UTC DATETIME strings (null when SLA is off).
	 *
	 * @return array{first_response_due_at:?string,resolution_due_at:?string}
	 */
	public static function deadlines( int $from_ts, string $priority, ?int $category_id, int $paused_seconds = 0 ): array {
		if ( ! self::enabled() ) {
			return array(
				'first_response_due_at' => null,
				'resolution_due_at'     => null,
			);
		}
		$t        = self::targets( $priority, $category_id );
		$first    = BusinessCalendar::add( $from_ts, $t['first_response'] * 60 );
		$resolved = BusinessCalendar::add( $from_ts, $t['resolution'] * 60 + $paused_seconds );
		return array(
			'first_response_due_at' => gmdate( 'Y-m-d H:i:s', $first ),
			'resolution_due_at'     => gmdate( 'Y-m-d H:i:s', $resolved ),
		);
	}

	/**
	 * Recomputes due times after a priority or category change.
	 */
	public static function recalculate( object $ticket ): void {
		global $wpdb;
		$from      = (int) Clock::to_timestamp( $ticket->created_at );
		$deadlines = self::deadlines( $from, $ticket->priority, $ticket->category_id ? (int) $ticket->category_id : null, (int) $ticket->sla_paused_seconds );
		if ( $ticket->first_response_at ) {
			unset( $deadlines['first_response_due_at'] ); // Already answered; keep the original target for reporting.
		}
		$deadlines['sla_warned_at'] = null;
		$wpdb->update( Schema::table( 'tickets' ), $deadlines, array( 'id' => (int) $ticket->id ) );
	}

	/**
	 * Applies pause bookkeeping when a ticket changes status.
	 */
	public static function on_status_change( object $ticket, string $from, string $to ): void {
		global $wpdb;
		$table = Schema::table( 'tickets' );
		$now   = time();

		$was_paused = in_array( $from, self::PAUSE_STATUSES, true ) && $ticket->sla_paused_at;
		$now_paused = in_array( $to, self::PAUSE_STATUSES, true );

		if ( $now_paused && ! $ticket->sla_paused_at ) {
			$wpdb->update( $table, array( 'sla_paused_at' => Clock::now() ), array( 'id' => (int) $ticket->id ) );
		} elseif ( $was_paused && ! $now_paused ) {
			$paused = BusinessCalendar::between( (int) Clock::to_timestamp( $ticket->sla_paused_at ), $now );
			$fields = array(
				'sla_paused_at'      => null,
				'sla_paused_seconds' => (int) $ticket->sla_paused_seconds + $paused,
			);
			if ( $ticket->resolution_due_at && $paused > 0 ) {
				$fields['resolution_due_at'] = gmdate( 'Y-m-d H:i:s', BusinessCalendar::add( (int) Clock::to_timestamp( $ticket->resolution_due_at ), $paused ) );
			}
			$wpdb->update( $table, $fields, array( 'id' => (int) $ticket->id ) );
		}

		// Reopened: a fresh resolution target from now.
		if ( in_array( $from, array( 'resolved', 'closed' ), true ) && ! in_array( $to, array( 'resolved', 'closed', 'spam' ), true ) && self::enabled() ) {
			$t = self::targets( $ticket->priority, $ticket->category_id ? (int) $ticket->category_id : null );
			$wpdb->update(
				$table,
				array(
					'resolution_due_at'       => gmdate( 'Y-m-d H:i:s', BusinessCalendar::add( $now, $t['resolution'] * 60 ) ),
					'sla_resolution_breached' => 0,
					'sla_warned_at'           => null,
				),
				array( 'id' => (int) $ticket->id )
			);
		}
	}

	/**
	 * Display state for both targets.
	 *
	 * @return array<string,array{due_at:?string,state:string,seconds_left:?int}>
	 */
	public static function state( object $ticket ): array {
		$now    = time();
		$warn   = (int) Settings::get( 'sla_warning_minutes' ) * 60;
		$closed = in_array( $ticket->status, array( 'resolved', 'closed', 'spam' ), true );

		$first_due = Clock::to_timestamp( $ticket->first_response_due_at );
		$first     = array(
			'due_at'       => $ticket->first_response_due_at,
			'state'        => 'none',
			'seconds_left' => null,
		);
		if ( $first_due ) {
			if ( $ticket->first_response_at ) {
				// Answered late is history ("missed"), not something to act on now ("breached").
				$first['state'] = Clock::to_timestamp( $ticket->first_response_at ) <= $first_due ? 'met' : 'missed';
			} elseif ( $closed ) {
				$first['state'] = 'none';
			} else {
				$left                  = $first_due - $now;
				$first['seconds_left'] = $left;
				$first['state']        = $left < 0 ? 'breached' : ( $left <= $warn ? 'due_soon' : 'on_track' );
			}
		}

		$res_due = Clock::to_timestamp( $ticket->resolution_due_at );
		$res     = array(
			'due_at'       => $ticket->resolution_due_at,
			'state'        => 'none',
			'seconds_left' => null,
		);
		if ( $res_due ) {
			if ( $ticket->resolved_at && $closed ) {
				$res['state'] = Clock::to_timestamp( $ticket->resolved_at ) <= $res_due ? 'met' : 'missed';
			} elseif ( 'spam' === $ticket->status ) {
				$res['state'] = 'none';
			} elseif ( $ticket->sla_paused_at ) {
				$res['state'] = 'paused';
			} else {
				$left                = $res_due - $now;
				$res['seconds_left'] = $left;
				$res['state']        = $left < 0 ? 'breached' : ( $left <= $warn ? 'due_soon' : 'on_track' );
			}
		}
		return array(
			'first_response' => $first,
			'resolution'     => $res,
		);
	}

	/**
	 * Cron: flags breaches and sends one warning and one breach notice per target.
	 *
	 * @return array{warned:int,breached:int}
	 */
	public static function sweep(): array {
		global $wpdb;
		if ( ! self::enabled() ) {
			return array(
				'warned'   => 0,
				'breached' => 0,
			);
		}
		$table  = Schema::table( 'tickets' );
		$now    = Clock::now();
		$soon   = Clock::in( (int) Settings::get( 'sla_warning_minutes' ) * 60 );
		$active = "status NOT IN ('resolved','closed','spam')";
		$counts = array(
			'warned'   => 0,
			'breached' => 0,
		);

		// First-response breaches.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$active} AND first_response_at IS NULL AND sla_first_response_breached = 0 AND first_response_due_at IS NOT NULL AND first_response_due_at < %s LIMIT 200", $table, $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
		foreach ( $rows as $ticket ) {
			$wpdb->update( $table, array( 'sla_first_response_breached' => 1 ), array( 'id' => (int) $ticket->id ) );
			TicketReplies::event( (int) $ticket->id, 'sla_breached', array( 'target' => 'first_response' ) );
			\SoftTara\LiveChatSupport\Notifications\TicketNotifier::sla( $ticket, 'first_response', 'breached' );
			++$counts['breached'];
		}
		// Resolution breaches (not while paused).
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$active} AND sla_paused_at IS NULL AND sla_resolution_breached = 0 AND resolution_due_at IS NOT NULL AND resolution_due_at < %s LIMIT 200", $table, $now ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
		foreach ( $rows as $ticket ) {
			$wpdb->update( $table, array( 'sla_resolution_breached' => 1 ), array( 'id' => (int) $ticket->id ) );
			TicketReplies::event( (int) $ticket->id, 'sla_breached', array( 'target' => 'resolution' ) );
			\SoftTara\LiveChatSupport\Notifications\TicketNotifier::sla( $ticket, 'resolution', 'breached' );
			++$counts['breached'];
		}
		// One warning per ticket while something is coming due.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $active is a fixed status list, not input.
		$rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$active} AND sla_warned_at IS NULL AND (
					(first_response_at IS NULL AND sla_first_response_breached = 0 AND first_response_due_at BETWEEN %s AND %s)
					OR (sla_paused_at IS NULL AND sla_resolution_breached = 0 AND resolution_due_at BETWEEN %s AND %s)
				) LIMIT 200",
				$table,
				$now,
				$soon,
				$now,
				$soon
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $rows as $ticket ) {
			$wpdb->update( $table, array( 'sla_warned_at' => $now ), array( 'id' => (int) $ticket->id ) );
			$target = ( ! $ticket->first_response_at && $ticket->first_response_due_at && $ticket->first_response_due_at <= $soon ) ? 'first_response' : 'resolution';
			\SoftTara\LiveChatSupport\Notifications\TicketNotifier::sla( $ticket, $target, 'warning' );
			++$counts['warned'];
		}
		return $counts;
	}
}
