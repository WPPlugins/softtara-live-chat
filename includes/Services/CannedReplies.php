<?php
/**
 * Saved replies. Personal replies belong to one agent; team and site-wide
 * replies need "Manage shared saved replies". Placeholders are filled in on
 * the server when a reply is used.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class CannedReplies {

	public const SCOPES       = array( 'personal', 'team', 'global' );
	public const PLACEHOLDERS = array( '{visitor_name}', '{visitor_first_name}', '{agent_name}', '{agent_first_name}', '{site_name}' );

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'canned_replies' ), $id ) );
		return $row ? $row : null;
	}

	public static function can_see( object $reply, int $user_id ): bool {
		if ( 'global' === $reply->scope ) {
			return true;
		}
		if ( 'personal' === $reply->scope ) {
			return (int) $reply->owner_id === $user_id;
		}
		return user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) || Teams::is_member( (int) $reply->team_id, $user_id );
	}

	public static function can_edit( object $reply, int $user_id ): bool {
		if ( 'personal' === $reply->scope ) {
			return (int) $reply->owner_id === $user_id;
		}
		return user_can( $user_id, Capabilities::CANNED_MANAGE );
	}

	/**
	 * Replies this agent may use, most used first.
	 *
	 * @return object[]
	 */
	public static function visible_to( int $user_id, string $q = '' ): array {
		global $wpdb;
		$table = Schema::table( 'canned_replies' );
		$parts = array( "scope = 'global'", "(scope = 'personal' AND owner_id = %d)" );
		$args  = array( $table, $user_id );
		if ( user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) ) {
			$parts[] = "scope = 'team'";
		} else {
			$teams = Teams::ids_for_user( $user_id );
			if ( $teams ) {
				$parts[] = "(scope = 'team' AND team_id IN (" . implode( ',', array_fill( 0, count( $teams ), '%d' ) ) . '))';
				$args    = array_merge( $args, $teams );
			}
		}
		$sql = 'SELECT * FROM %i WHERE (' . implode( ' OR ', $parts ) . ')';
		$q   = trim( $q );
		if ( '' !== $q ) {
			$like = '%' . $wpdb->esc_like( substr( $q, 0, 80 ) ) . '%';
			$sql .= ' AND (shortcut LIKE %s OR title LIKE %s OR body LIKE %s)';
			array_push( $args, $wpdb->esc_like( strtolower( ltrim( $q, '/' ) ) ) . '%', $like, $like );
		}
		$sql .= ' ORDER BY usage_count DESC, title ASC LIMIT 200';
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- built from fixed fragments and placeholders.
	}

	/**
	 * @param array<string,mixed> $data
	 * @return int|\WP_Error
	 */
	public static function create( array $data, int $user_id ) {
		global $wpdb;
		$fields = self::clean( $data, $user_id, true );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$now = Clock::now();
		$wpdb->insert(
			Schema::table( 'canned_replies' ),
			$fields + array(
				'created_by' => $user_id,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** @return true|\WP_Error */
	public static function update( int $id, array $data, int $user_id ) {
		global $wpdb;
		$reply = self::find( $id );
		if ( ! $reply || ! self::can_see( $reply, $user_id ) ) {
			return self::not_found();
		}
		if ( ! self::can_edit( $reply, $user_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Only people who manage shared saved replies can change this one.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$fields = self::clean(
			$data + array(
				'scope'   => $reply->scope,
				'team_id' => $reply->team_id,
			),
			$user_id,
			false
		);
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$fields['updated_at'] = Clock::now();
		$wpdb->update( Schema::table( 'canned_replies' ), $fields, array( 'id' => $id ) );
		return true;
	}

	/** @return true|\WP_Error */
	public static function delete( int $id, int $user_id ) {
		global $wpdb;
		$reply = self::find( $id );
		if ( ! $reply || ! self::can_see( $reply, $user_id ) ) {
			return self::not_found();
		}
		if ( ! self::can_edit( $reply, $user_id ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Only people who manage shared saved replies can delete this one.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$wpdb->delete( Schema::table( 'canned_replies' ), array( 'id' => $id ) );
		return true;
	}

	/**
	 * Fills in placeholders for a conversation and counts the use.
	 *
	 * @return string|\WP_Error
	 */
	public static function use_for( int $id, int $user_id, ?object $contact ) {
		global $wpdb;
		$reply = self::find( $id );
		if ( ! $reply || ! self::can_see( $reply, $user_id ) ) {
			return self::not_found();
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET usage_count = usage_count + 1 WHERE id = %d', Schema::table( 'canned_replies' ), $id ) );
		$visitor = $contact && '' !== $contact->name ? $contact->name : __( 'there', 'softtara-live-chat' );
		$agent   = Messages::agent_name( $user_id );
		return strtr(
			(string) $reply->body,
			array(
				'{visitor_name}'       => $visitor,
				'{visitor_first_name}' => strtok( $visitor, ' ' ),
				'{agent_name}'         => $agent,
				'{agent_first_name}'   => strtok( $agent, ' ' ),
				'{site_name}'          => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			)
		);
	}

	/** @return array<string,mixed> */
	public static function to_array( object $r, int $user_id ): array {
		return array(
			'id'          => (int) $r->id,
			'title'       => $r->title,
			'shortcut'    => $r->shortcut,
			'body'        => $r->body,
			'category'    => $r->category,
			'scope'       => $r->scope,
			'team_id'     => $r->team_id ? (int) $r->team_id : null,
			'usage_count' => (int) $r->usage_count,
			'can_edit'    => self::can_edit( $r, $user_id ),
		);
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function clean( array $data, int $user_id, bool $creating ) {
		$out = array();
		if ( $creating || isset( $data['title'] ) ) {
			$title = Text::clean_line( $data['title'] ?? '', 190 );
			if ( '' === $title ) {
				return new \WP_Error(
					'title_required',
					__( 'Give the reply a name.', 'softtara-live-chat' ),
					array(
						'status' => 400,
						'field'  => 'title',
					)
				);
			}
			$out['title'] = $title;
		}
		if ( $creating || isset( $data['body'] ) ) {
			$body = Text::clean_body( (string) ( $data['body'] ?? '' ) );
			if ( null === $body ) {
				return new \WP_Error(
					'body_required',
					__( 'Write the reply text.', 'softtara-live-chat' ),
					array(
						'status' => 400,
						'field'  => 'body',
					)
				);
			}
			if ( Text::length( $body ) > 10000 ) {
				return new \WP_Error(
					'body_too_long',
					__( 'Saved replies can be up to 10,000 characters.', 'softtara-live-chat' ),
					array(
						'status' => 400,
						'field'  => 'body',
					)
				);
			}
			$out['body'] = $body;
		}
		if ( isset( $data['shortcut'] ) ) {
			$shortcut = strtolower( ltrim( trim( (string) $data['shortcut'] ), '/' ) );
			if ( '' !== $shortcut && ! preg_match( '/^[a-z0-9][a-z0-9_-]{0,39}$/', $shortcut ) ) {
				return new \WP_Error(
					'invalid_shortcut',
					__( 'Shortcuts use letters, numbers, dashes and underscores, like "refund".', 'softtara-live-chat' ),
					array(
						'status' => 400,
						'field'  => 'shortcut',
					)
				);
			}
			$out['shortcut'] = $shortcut;
		}
		if ( isset( $data['category'] ) ) {
			$out['category'] = Text::clean_line( $data['category'], 80 );
		}
		$scope = (string) ( $data['scope'] ?? 'personal' );
		if ( ! in_array( $scope, self::SCOPES, true ) ) {
			return new \WP_Error(
				'invalid_scope',
				__( 'Choose who can use this reply.', 'softtara-live-chat' ),
				array(
					'status' => 400,
					'field'  => 'scope',
				)
			);
		}
		if ( 'personal' !== $scope && ! user_can( $user_id, Capabilities::CANNED_MANAGE ) ) {
			return new \WP_Error(
				'rest_forbidden',
				__( 'You can save personal replies. Shared replies need permission to manage them.', 'softtara-live-chat' ),
				array(
					'status' => 403,
					'field'  => 'scope',
				)
			);
		}
		$out['scope'] = $scope;
		if ( 'team' === $scope ) {
			$team = (int) ( $data['team_id'] ?? 0 );
			if ( ! $team || ! Teams::find( $team ) ) {
				return new \WP_Error(
					'invalid_team',
					__( 'Choose the team that can use this reply.', 'softtara-live-chat' ),
					array(
						'status' => 400,
						'field'  => 'team_id',
					)
				);
			}
			$out['team_id']  = $team;
			$out['owner_id'] = null;
		} elseif ( 'personal' === $scope ) {
			$out['owner_id'] = $creating ? $user_id : null;
			$out['team_id']  = null;
			if ( ! $creating ) {
				unset( $out['owner_id'] ); // Ownership never changes on edit.
			}
		} else {
			$out['owner_id'] = null;
			$out['team_id']  = null;
		}
		return $out;
	}

	private static function not_found(): \WP_Error {
		return new \WP_Error( 'not_found', __( 'Saved reply not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
	}
}
