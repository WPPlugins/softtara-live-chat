<?php
/**
 * Contacts: the people who chat or open tickets.
 *
 * A typed email address is never used to look up an existing contact for a
 * visitor. Doing so would let anyone read another person's history by typing
 * their address. Contacts are joined only through a verified link (ticket
 * email) or a logged-in WordPress account.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Contacts {

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'contacts' ), $id ) );
		return $row ? $row : null;
	}

	public static function find_by_user( int $wp_user_id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE wp_user_id = %d ORDER BY id ASC LIMIT 1', Schema::table( 'contacts' ), $wp_user_id ) );
		return $row ? $row : null;
	}

	/**
	 * @param array{name?:string,email?:string,wp_user_id?:int|null,locale?:string,timezone?:string,custom_fields?:array<string,string>} $data
	 */
	public static function create( array $data ): int {
		global $wpdb;
		$now = Clock::now();
		$wpdb->insert(
			Schema::table( 'contacts' ),
			array(
				'wp_user_id'    => isset( $data['wp_user_id'] ) ? (int) $data['wp_user_id'] : null,
				'name'          => Text::clean_line( $data['name'] ?? '', 190 ),
				'email'         => self::normalize_email( $data['email'] ?? '' ),
				'locale'        => Text::clean_line( $data['locale'] ?? '', 20 ),
				'timezone'      => Text::clean_line( $data['timezone'] ?? '', 64 ),
				'custom_fields' => ! empty( $data['custom_fields'] ) ? wp_json_encode( $data['custom_fields'] ) : null,
				'first_seen_at' => $now,
				'last_seen_at'  => $now,
				'created_at'    => $now,
				'updated_at'    => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array{name?:string,email?:string,locale?:string,timezone?:string,custom_fields?:array<string,string>} $data
	 */
	public static function update( int $id, array $data ): void {
		global $wpdb;
		$fields = array( 'updated_at' => Clock::now() );
		if ( array_key_exists( 'name', $data ) ) {
			$fields['name'] = Text::clean_line( $data['name'], 190 );
		}
		if ( array_key_exists( 'email', $data ) ) {
			$fields['email'] = self::normalize_email( $data['email'] );
		}
		foreach ( array(
			'locale'   => 20,
			'timezone' => 64,
		) as $key => $max ) {
			if ( array_key_exists( $key, $data ) ) {
				$fields[ $key ] = Text::clean_line( $data[ $key ], $max );
			}
		}
		if ( array_key_exists( 'custom_fields', $data ) ) {
			$fields['custom_fields'] = $data['custom_fields'] ? wp_json_encode( $data['custom_fields'] ) : null;
		}
		$wpdb->update( Schema::table( 'contacts' ), $fields, array( 'id' => $id ) );
	}

	/** Updates last-seen at most every five minutes. */
	public static function touch( object $contact ): void {
		$last = Clock::to_timestamp( $contact->last_seen_at );
		if ( $last && time() - $last < 300 ) {
			return;
		}
		global $wpdb;
		$wpdb->update( Schema::table( 'contacts' ), array( 'last_seen_at' => Clock::now() ), array( 'id' => (int) $contact->id ) );
	}

	/**
	 * Directory search with activity counts.
	 *
	 * @return array{items:object[],total:int}
	 */
	public static function search( string $q, int $page, int $per_page ): array {
		global $wpdb;
		$c     = Schema::table( 'contacts' );
		$where = "(ct.name <> '' OR ct.email <> '')";
		$args  = array();
		$q     = trim( $q );
		if ( '' !== $q ) {
			$like   = '%' . $wpdb->esc_like( substr( $q, 0, 100 ) ) . '%';
			$where .= ' AND (ct.name LIKE %s OR ct.email LIKE %s)';
			array_push( $args, $like, $like );
		}
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i ct WHERE {$where}", array_merge( array( $c ), $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
		$rows  = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
				"SELECT ct.*,
					(SELECT COUNT(*) FROM %i cv WHERE cv.contact_id = ct.id) AS chats,
					(SELECT COUNT(*) FROM %i tk WHERE tk.contact_id = ct.id AND tk.status <> 'spam') AS tickets
				FROM %i ct WHERE {$where} ORDER BY ct.last_seen_at DESC, ct.id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( array( Schema::table( 'conversations' ), Schema::table( 'tickets' ), $c ), $args, array( $per_page, ( max( 1, $page ) - 1 ) * $per_page ) )
			)
		);
		return array(
			'items' => $rows,
			'total' => $total,
		);
	}

	public static function normalize_email( mixed $email ): string {
		$email = strtolower( trim( sanitize_email( is_string( $email ) ? $email : '' ) ) );
		return is_email( $email ) ? substr( $email, 0, 190 ) : '';
	}
}
