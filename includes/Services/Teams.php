<?php
/**
 * Teams and membership.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Teams {

	public const ROUTING_MODES = array( 'inherit', 'least_active', 'round_robin', 'manual' );

	/** @var array<int,int[]> */
	private static array $user_teams = array();

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'teams' ), $id ) );
		return $row ? $row : null;
	}

	/** @return object[] */
	public static function all( bool $include_archived = false ): array {
		global $wpdb;
		$table = Schema::table( 'teams' );
		return $include_archived
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name ASC', $table ) )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY name ASC', $table, 'active' ) );
	}

	/**
	 * @param array{name?:string,description?:string,routing_mode?:string} $data
	 * @return int|\WP_Error
	 */
	public static function create( array $data ) {
		global $wpdb;
		$name = Text::clean_line( $data['name'] ?? '', 120 );
		if ( '' === $name ) {
			return new \WP_Error( 'invalid_name', __( 'Give the team a name.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$mode = $data['routing_mode'] ?? 'inherit';
		if ( ! in_array( $mode, self::ROUTING_MODES, true ) ) {
			return new \WP_Error( 'invalid_routing', __( 'Choose a valid routing mode.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$now = Clock::now();
		$wpdb->insert(
			Schema::table( 'teams' ),
			array(
				'name'         => $name,
				'slug'         => self::unique_slug( $name ),
				'description'  => sanitize_textarea_field( (string) ( $data['description'] ?? '' ) ),
				'routing_mode' => $mode,
				'status'       => 'active',
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param array{name?:string,description?:string,routing_mode?:string,status?:string} $data
	 * @return true|\WP_Error
	 */
	public static function update( int $id, array $data ) {
		global $wpdb;
		if ( ! self::find( $id ) ) {
			return new \WP_Error( 'not_found', __( 'That team no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$fields = array( 'updated_at' => Clock::now() );
		if ( isset( $data['name'] ) ) {
			$name = Text::clean_line( $data['name'], 120 );
			if ( '' === $name ) {
				return new \WP_Error( 'invalid_name', __( 'Give the team a name.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['name'] = $name;
		}
		if ( isset( $data['description'] ) ) {
			$fields['description'] = sanitize_textarea_field( (string) $data['description'] );
		}
		if ( isset( $data['routing_mode'] ) ) {
			if ( ! in_array( $data['routing_mode'], self::ROUTING_MODES, true ) ) {
				return new \WP_Error( 'invalid_routing', __( 'Choose a valid routing mode.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['routing_mode'] = $data['routing_mode'];
		}
		if ( isset( $data['status'] ) ) {
			if ( ! in_array( $data['status'], array( 'active', 'archived' ), true ) ) {
				return new \WP_Error( 'invalid_status', __( 'Choose active or archived.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['status'] = $data['status'];
		}
		$wpdb->update( Schema::table( 'teams' ), $fields, array( 'id' => $id ) );
		return true;
	}

	/**
	 * Deletes a team. Its conversations, tickets and category defaults move to
	 * $reassign_to (another team) or become team-less; nothing is deleted.
	 *
	 * @return true|\WP_Error
	 */
	public static function delete( int $id, ?int $reassign_to = null ) {
		global $wpdb;
		if ( ! self::find( $id ) ) {
			return new \WP_Error( 'not_found', __( 'That team no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		if ( $reassign_to && ( $reassign_to === $id || ! self::find( $reassign_to ) ) ) {
			return new \WP_Error( 'invalid_target', __( 'Choose a different, existing team to move work to.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$target = $reassign_to ? $reassign_to : null;
		foreach ( array(
			'conversations'     => 'team_id',
			'tickets'           => 'team_id',
			'ticket_categories' => 'default_team_id',
			'canned_replies'    => 'team_id',
		) as $table => $column ) {
			if ( null === $target ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = NULL WHERE %i = %d', Schema::table( $table ), $column, $column, $id ) );
			} else {
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %d WHERE %i = %d', Schema::table( $table ), $column, $target, $column, $id ) );
			}
		}
		$wpdb->delete( Schema::table( 'team_members' ), array( 'team_id' => $id ) );
		$wpdb->delete( Schema::table( 'teams' ), array( 'id' => $id ) );
		self::$user_teams = array();
		return true;
	}

	/** @return true|\WP_Error */
	public static function add_member( int $team_id, int $user_id ) {
		global $wpdb;
		if ( ! self::find( $team_id ) ) {
			return new \WP_Error( 'not_found', __( 'That team no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		if ( ! \SoftTara\LiveChatSupport\Auth\AgentDirectory::get( $user_id ) ) {
			return new \WP_Error( 'not_agent', __( 'Only agents can join a team. Add this person as an agent first.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (team_id, user_id, created_at) VALUES (%d, %d, %s)',
				Schema::table( 'team_members' ),
				$team_id,
				$user_id,
				Clock::now()
			)
		);
		unset( self::$user_teams[ $user_id ] );
		return true;
	}

	public static function remove_member( int $team_id, int $user_id ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'team_members' ),
			array(
				'team_id' => $team_id,
				'user_id' => $user_id,
			)
		);
		unset( self::$user_teams[ $user_id ] );
	}

	/** @return int[] */
	public static function member_ids( int $team_id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE team_id = %d', Schema::table( 'team_members' ), $team_id ) ) );
	}

	/** @return int[] Active team ids the user belongs to. */
	public static function ids_for_user( int $user_id ): array {
		if ( ! isset( self::$user_teams[ $user_id ] ) ) {
			global $wpdb;
			self::$user_teams[ $user_id ] = array_map(
				'intval',
				$wpdb->get_col(
					$wpdb->prepare(
						'SELECT m.team_id FROM %i m INNER JOIN %i t ON t.id = m.team_id WHERE m.user_id = %d AND t.status = %s',
						Schema::table( 'team_members' ),
						Schema::table( 'teams' ),
						$user_id,
						'active'
					)
				)
			);
		}
		return self::$user_teams[ $user_id ];
	}

	public static function is_member( int $team_id, int $user_id ): bool {
		return in_array( $team_id, self::ids_for_user( $user_id ), true );
	}

	public static function flush(): void {
		self::$user_teams = array();
	}

	private static function unique_slug( string $name ): string {
		global $wpdb;
		$base = sanitize_title( $name );
		$base = '' === $base ? 'team' : substr( $base, 0, 120 );
		$slug = $base;
		$n    = 2;
		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', Schema::table( 'teams' ), $slug ) ) ) {
			$slug = $base . '-' . $n;
			++$n;
		}
		return $slug;
	}
}
