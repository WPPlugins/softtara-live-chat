<?php
/**
 * Cached access to agent records, used by capability resolution.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Auth;

use SoftTara\LiveChatSupport\Database\Migrator;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class AgentDirectory {

	private const CACHE_GROUP = 'softtara_slcs';

	/** @var array<int,object|false> */
	private static array $memo = array();

	public static function get( int $user_id ): ?object {
		if ( $user_id <= 0 || Migrator::installed_version() < 1 ) {
			return null;
		}
		if ( ! array_key_exists( $user_id, self::$memo ) ) {
			$found = false;
			$row   = wp_cache_get( 'agent_' . $user_id, self::CACHE_GROUP, false, $found );
			if ( ! $found ) {
				global $wpdb;
				$row = $wpdb->get_row(
					$wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d', Schema::table( 'agents' ), $user_id )
				);
				$row = $row ? $row : false;
				wp_cache_set( 'agent_' . $user_id, $row, self::CACHE_GROUP, 300 );
			}
			self::$memo[ $user_id ] = $row;
		}
		return self::$memo[ $user_id ] ? self::$memo[ $user_id ] : null;
	}

	/**
	 * Creates or updates an agent record for an existing WordPress user.
	 *
	 * @param array<string,mixed> $fields Allowed: display_name, role_preset, is_active, cap_overrides (array), max_chats, max_tickets.
	 */
	public static function save( int $user_id, array $fields ): bool {
		global $wpdb;
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}

		$data = array();
		if ( array_key_exists( 'display_name', $fields ) ) {
			$data['display_name'] = substr( sanitize_text_field( (string) $fields['display_name'] ), 0, 120 );
		}
		if ( array_key_exists( 'role_preset', $fields ) ) {
			$preset = (string) $fields['role_preset'];
			if ( ! isset( Capabilities::presets()[ $preset ] ) ) {
				return false;
			}
			$data['role_preset'] = $preset;
		}
		if ( array_key_exists( 'is_active', $fields ) ) {
			$data['is_active'] = $fields['is_active'] ? 1 : 0;
		}
		if ( array_key_exists( 'cap_overrides', $fields ) ) {
			$known     = Capabilities::keys();
			$overrides = array();
			foreach ( (array) $fields['cap_overrides'] as $cap => $allow ) {
				if ( in_array( $cap, $known, true ) ) {
					$overrides[ $cap ] = (bool) $allow;
				}
			}
			$data['cap_overrides'] = $overrides ? wp_json_encode( $overrides ) : null;
		}
		foreach ( array( 'max_chats', 'max_tickets' ) as $limit ) {
			if ( array_key_exists( $limit, $fields ) ) {
				$data[ $limit ] = max( 0, min( 500, (int) $fields[ $limit ] ) );
			}
		}

		$now                = Clock::now();
		$data['updated_at'] = $now;
		$table              = Schema::table( 'agents' );
		$exists             = (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM %i WHERE user_id = %d', $table, $user_id ) );

		if ( $exists ) {
			$ok = false !== $wpdb->update( $table, $data, array( 'user_id' => $user_id ) );
		} else {
			$data += array(
				'user_id'      => $user_id,
				'display_name' => $user->display_name,
				'role_preset'  => Capabilities::PRESET_AGENT,
				'is_active'    => 1,
				'presence'     => 'offline',
				'created_at'   => $now,
			);
			$ok    = false !== $wpdb->insert( $table, $data );
		}
		self::flush( $user_id );
		return $ok;
	}

	public static function remove( int $user_id ): bool {
		global $wpdb;
		$ok = false !== $wpdb->delete( Schema::table( 'agents' ), array( 'user_id' => $user_id ) );
		self::flush( $user_id );
		return $ok;
	}

	public static function flush( int $user_id ): void {
		unset( self::$memo[ $user_id ] );
		\SoftTara\LiveChatSupport\Services\Messages::forget_agent_name( $user_id );
		wp_cache_delete( 'agent_' . $user_id, self::CACHE_GROUP );
	}

	public static function count(): int {
		global $wpdb;
		if ( Migrator::installed_version() < 1 ) {
			return 0;
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'agents' ) ) );
	}
}
