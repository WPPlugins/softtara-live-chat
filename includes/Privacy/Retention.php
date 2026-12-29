<?php
/**
 * Automatic deletion of old data, configured on the Privacy settings tab.
 * Runs daily in bounded batches; attachments are deleted with their chat or
 * request. 0 days means "keep".
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Privacy;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Retention {

	public const BATCH = 200;

	/** @return array<string,int> Items deleted per kind. */
	public static function run(): array {
		global $wpdb;
		$done = array(
			'chats'    => 0,
			'tickets'  => 0,
			'spam'     => 0,
			'contacts' => 0,
		);
		$conv = Schema::table( 'conversations' );
		$tick = Schema::table( 'tickets' );

		$days = (int) Settings::get( 'retention_chats_days' );
		if ( $days > 0 ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status IN ('resolved','closed') AND updated_at < %s ORDER BY id ASC LIMIT %d", $conv, Clock::ago( $days * DAY_IN_SECONDS ), self::BATCH ) );
			foreach ( $ids as $id ) {
				$done['chats'] += Conversations::delete( (int) $id ) ? 1 : 0;
			}
		}
		$days = (int) Settings::get( 'retention_tickets_days' );
		if ( $days > 0 ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'closed' AND updated_at < %s ORDER BY id ASC LIMIT %d", $tick, Clock::ago( $days * DAY_IN_SECONDS ), self::BATCH ) );
			foreach ( $ids as $id ) {
				$done['tickets'] += Tickets::delete( (int) $id ) ? 1 : 0;
			}
		}
		$days = (int) Settings::get( 'retention_spam_days' );
		if ( $days > 0 ) {
			$cut = Clock::ago( $days * DAY_IN_SECONDS );
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'spam' AND updated_at < %s LIMIT %d", $conv, $cut, self::BATCH ) ) as $id ) {
				$done['spam'] += Conversations::delete( (int) $id ) ? 1 : 0;
			}
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status = 'spam' AND updated_at < %s LIMIT %d", $tick, $cut, self::BATCH ) ) as $id ) {
				$done['spam'] += Tickets::delete( (int) $id ) ? 1 : 0;
			}
		}
		// Contacts left with nothing, once any retention is configured.
		$keep = max( (int) Settings::get( 'retention_chats_days' ), (int) Settings::get( 'retention_tickets_days' ) );
		if ( (int) Settings::get( 'retention_chats_days' ) > 0 || (int) Settings::get( 'retention_tickets_days' ) > 0 ) {
			$done['contacts'] = (int) $wpdb->query(
				// Single-table form: MySQL does not allow LIMIT with multi-table DELETE.
				$wpdb->prepare(
					'DELETE FROM %i WHERE last_seen_at < %s
					AND id NOT IN (SELECT contact_id FROM %i)
					AND id NOT IN (SELECT contact_id FROM %i)
					LIMIT %d',
					Schema::table( 'contacts' ),
					Clock::ago( max( 1, $keep ) * DAY_IN_SECONDS ),
					$conv,
					$tick,
					self::BATCH
				)
			);
		}
		return $done;
	}
}
