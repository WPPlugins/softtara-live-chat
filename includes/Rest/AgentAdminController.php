<?php
/**
 * Presence, agents and teams.
 *
 * Privilege rule: nobody can give another agent (or themselves) a
 * capability they do not hold, and only people who manage settings can
 * create or edit someone who would manage settings.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Services\Presence;
use SoftTara\LiveChatSupport\Services\Teams;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class AgentAdminController extends Controller {

	public function register(): void {
		register_rest_route(
			self::NS,
			'/agent/presence',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'presence_get' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
			)
		);
		register_rest_route(
			self::NS,
			'/agent/presence',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'presence_set' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
				'args'                => array(
					'presence' => array(
						'type' => 'string',
						'enum' => Presence::STATES,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/agents',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'agents_index' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
			)
		);
		register_rest_route(
			self::NS,
			'/agents',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'agents_create' ),
				'permission_callback' => $this->needs( Caps::AGENTS_MANAGE ),
				'args'                => $this->agent_args() + array(
					'user_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/agents/(?P<user_id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'agents_update' ),
				'permission_callback' => $this->needs( Caps::AGENTS_MANAGE ),
				'args'                => $this->agent_args() + array(
					'user_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/agents/(?P<user_id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'agents_delete' ),
				'permission_callback' => $this->needs( Caps::AGENTS_MANAGE ),
				'args'                => array(
					'user_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/users/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'users_search' ),
				'permission_callback' => $this->needs( Caps::AGENTS_MANAGE ),
				'args'                => array(
					'q' => array(
						'type'      => 'string',
						'minLength' => 2,
						'maxLength' => 100,
						'required'  => true,
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/teams',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'teams_index' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
			)
		);
		register_rest_route(
			self::NS,
			'/teams',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'teams_create' ),
				'permission_callback' => $this->needs( Caps::TEAMS_MANAGE ),
				'args'                => $this->team_args( true ),
			)
		);
		register_rest_route(
			self::NS,
			'/teams/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'teams_update' ),
				'permission_callback' => $this->needs( Caps::TEAMS_MANAGE ),
				'args'                => $this->id_arg() + $this->team_args( false ),
			)
		);
		register_rest_route(
			self::NS,
			'/teams/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'teams_delete' ),
				'permission_callback' => $this->needs( Caps::TEAMS_MANAGE ),
				'args'                => $this->id_arg() + array(
					'reassign_to' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm'     => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/teams/(?P<id>\d+)/members/(?P<user_id>\d+)',
			array(
				'methods'             => 'PUT',
				'callback'            => array( $this, 'members_add' ),
				'permission_callback' => $this->needs( Caps::TEAMS_MANAGE ),
				'args'                => $this->id_arg() + array(
					'user_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/teams/(?P<id>\d+)/members/(?P<user_id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'members_remove' ),
				'permission_callback' => $this->needs( Caps::TEAMS_MANAGE ),
				'args'                => $this->id_arg() + array(
					'user_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
	}

	/* Presence ---------------------------------------------------------- */

	public function presence_get(): \WP_REST_Response {
		$me    = get_current_user_id();
		$agent = AgentDirectory::get( $me );
		return new \WP_REST_Response(
			array(
				'is_agent'         => (bool) $agent,
				'presence'         => Presence::effective( $agent ),
				'chosen'           => $agent ? $agent->presence : 'offline',
				'heartbeat_ttl'    => Presence::ttl(),
				'agents_available' => count( Presence::available_agents() ),
			)
		);
	}

	public function presence_set( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Presence::heartbeat( get_current_user_id(), $request['presence'] ? (string) $request['presence'] : null );
		return is_wp_error( $result ) ? $result : $this->presence_get();
	}

	/* Agents ------------------------------------------------------------ */

	public function agents_index(): \WP_REST_Response {
		global $wpdb;
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY display_name ASC', \SoftTara\LiveChatSupport\Database\Schema::table( 'agents' ) ) );
		$manage = current_user_can( Caps::AGENTS_MANAGE );
		$items  = array();
		foreach ( $rows as $row ) {
			$user = get_userdata( (int) $row->user_id );
			if ( ! $user ) {
				continue;
			}
			$item = array(
				'user_id'   => (int) $row->user_id,
				'name'      => '' !== $row->display_name ? $row->display_name : $user->display_name,
				'is_active' => (bool) $row->is_active,
				'presence'  => Presence::effective( $row ),
				'team_ids'  => Teams::ids_for_user( (int) $row->user_id ),
			);
			if ( $manage ) {
				$overrides = json_decode( (string) $row->cap_overrides, true );
				$item     += array(
					'email'         => $user->user_email,
					'role_preset'   => $row->role_preset,
					'cap_overrides' => is_array( $overrides ) ? $overrides : (object) array(),
					'max_chats'     => (int) $row->max_chats,
					'max_tickets'   => (int) $row->max_tickets,
				);
			}
			$items[] = $item;
		}
		return new \WP_REST_Response( array( 'items' => $items ) );
	}

	public function agents_create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request['user_id'];
		if ( ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'user_not_found', __( 'That WordPress user does not exist.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		if ( AgentDirectory::get( $user_id ) ) {
			return new \WP_Error( 'already_agent', __( 'This person is already an agent.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$fields  = $this->agent_fields( $request );
		$fields += array( 'role_preset' => Caps::PRESET_AGENT );
		$check   = $this->may_grant( $fields, $user_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		AgentDirectory::save( $user_id, $fields );
		return new \WP_REST_Response( array( 'user_id' => $user_id ), 201 );
	}

	public function agents_update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request['user_id'];
		if ( ! AgentDirectory::get( $user_id ) ) {
			return new \WP_Error( 'not_agent', __( 'This person is not an agent.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$fields = $this->agent_fields( $request );
		$check  = $this->may_grant( $fields, $user_id );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		if ( ! AgentDirectory::save( $user_id, $fields ) ) {
			return new \WP_Error( 'invalid_agent', __( 'The changes could not be saved.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( array_key_exists( 'is_active', $fields ) && ! $fields['is_active'] ) {
			Conversations::requeue_owned_by( $user_id );
		}
		return new \WP_REST_Response( array( 'user_id' => $user_id ) );
	}

	public function agents_delete( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$user_id = (int) $request['user_id'];
		if ( ! AgentDirectory::get( $user_id ) ) {
			return new \WP_Error( 'not_agent', __( 'This person is not an agent.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		// Removing an agent who can manage settings needs settings rights.
		if ( user_can( $user_id, Caps::SETTINGS_MANAGE ) && ! current_user_can( Caps::SETTINGS_MANAGE ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You cannot remove someone with more access than you.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$requeued = Conversations::requeue_owned_by( $user_id );
		foreach ( Teams::ids_for_user( $user_id ) as $team_id ) {
			Teams::remove_member( $team_id, $user_id );
		}
		AgentDirectory::remove( $user_id );
		return new \WP_REST_Response(
			array(
				'removed'                 => true,
				'chats_returned_to_queue' => $requeued,
			)
		);
	}

	public function users_search( \WP_REST_Request $request ): \WP_REST_Response {
		$users = get_users(
			array(
				'search'         => '*' . sanitize_text_field( (string) $request['q'] ) . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'number'         => 20,
				'fields'         => array( 'ID', 'display_name', 'user_email' ),
			)
		);
		return new \WP_REST_Response(
			array(
				'items' => array_map(
					static fn( $u ) => array(
						'user_id'  => (int) $u->ID,
						'name'     => $u->display_name,
						'email'    => $u->user_email,
						'is_agent' => (bool) AgentDirectory::get( (int) $u->ID ),
					),
					$users
				),
			)
		);
	}

	/* Teams ------------------------------------------------------------- */

	public function teams_index(): \WP_REST_Response {
		$items = array();
		foreach ( Teams::all( current_user_can( Caps::TEAMS_MANAGE ) ) as $team ) {
			$items[] = array(
				'id'           => (int) $team->id,
				'name'         => $team->name,
				'slug'         => $team->slug,
				'description'  => (string) $team->description,
				'routing_mode' => $team->routing_mode,
				'status'       => $team->status,
				'member_ids'   => Teams::member_ids( (int) $team->id ),
			);
		}
		return new \WP_REST_Response( array( 'items' => $items ) );
	}

	public function teams_create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id = Teams::create(
			array(
				'name'         => (string) $request['name'],
				'description'  => (string) $request['description'],
				'routing_mode' => (string) ( $request['routing_mode'] ?? 'inherit' ),
			)
		);
		return is_wp_error( $id ) ? $id : new \WP_REST_Response( array( 'id' => $id ), 201 );
	}

	public function teams_update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$data = array();
		foreach ( array( 'name', 'description', 'routing_mode', 'status' ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$data[ $key ] = (string) $request[ $key ];
			}
		}
		$result = Teams::update( (int) $request['id'], $data );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'id' => (int) $request['id'] ) );
	}

	public function teams_delete( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( true !== $request['confirm'] ) {
			return new \WP_Error( 'confirm_required', __( 'Confirm that you want to delete this team.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$result = Teams::delete( (int) $request['id'], $request['reassign_to'] ? (int) $request['reassign_to'] : null );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function members_add( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Teams::add_member( (int) $request['id'], (int) $request['user_id'] );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'member_ids' => Teams::member_ids( (int) $request['id'] ) ) );
	}

	public function members_remove( \WP_REST_Request $request ): \WP_REST_Response {
		Teams::remove_member( (int) $request['id'], (int) $request['user_id'] );
		return new \WP_REST_Response( array( 'member_ids' => Teams::member_ids( (int) $request['id'] ) ) );
	}

	/* Helpers ----------------------------------------------------------- */

	/** @return array<string,array<string,mixed>> */
	private function agent_args(): array {
		return array(
			'display_name'  => array(
				'type'      => 'string',
				'maxLength' => 120,
			),
			'role_preset'   => array(
				'type' => 'string',
				'enum' => array_keys( Caps::presets() ),
			),
			'is_active'     => array( 'type' => 'boolean' ),
			'cap_overrides' => array( 'type' => 'object' ),
			'max_chats'     => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 500,
			),
			'max_tickets'   => array(
				'type'    => 'integer',
				'minimum' => 0,
				'maximum' => 500,
			),
		);
	}

	/** @return array<string,array<string,mixed>> */
	private function team_args( bool $creating ): array {
		return array(
			'name'         => array(
				'type'      => 'string',
				'maxLength' => 120,
				'required'  => $creating,
			),
			'description'  => array(
				'type'      => 'string',
				'maxLength' => 2000,
			),
			'routing_mode' => array(
				'type' => 'string',
				'enum' => Teams::ROUTING_MODES,
			),
			'status'       => array(
				'type' => 'string',
				'enum' => array( 'active', 'archived' ),
			),
		);
	}

	/** @return array<string,mixed> */
	private function agent_fields( \WP_REST_Request $request ): array {
		$fields = array();
		foreach ( array( 'display_name', 'role_preset', 'is_active', 'cap_overrides', 'max_chats', 'max_tickets' ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$fields[ $key ] = $request[ $key ];
			}
		}
		if ( isset( $fields['display_name'] ) ) {
			$fields['display_name'] = Text::clean_line( $fields['display_name'], 120 );
		}
		return $fields;
	}

	/**
	 * Blocks privilege escalation: every capability the change would grant
	 * must already be held by the person making it.
	 *
	 * @param array<string,mixed> $fields
	 * @return true|\WP_Error
	 */
	private function may_grant( array $fields, int $target_user_id ) {
		$granted = array();
		if ( isset( $fields['role_preset'] ) ) {
			$granted = Caps::presets()[ $fields['role_preset'] ] ?? array();
		}
		if ( isset( $fields['cap_overrides'] ) && is_array( $fields['cap_overrides'] ) ) {
			foreach ( $fields['cap_overrides'] as $cap => $allow ) {
				if ( $allow ) {
					$granted[] = $cap;
				}
			}
		}
		foreach ( array_unique( $granted ) as $cap ) {
			if ( in_array( $cap, Caps::keys(), true ) && ! current_user_can( $cap ) ) {
				return new \WP_Error( 'rest_forbidden', __( 'You cannot give someone access you do not have yourself.', 'softtara-live-chat' ), array( 'status' => 403 ) );
			}
		}
		// Editing someone who manages settings requires settings rights.
		if ( get_current_user_id() !== $target_user_id && user_can( $target_user_id, Caps::SETTINGS_MANAGE ) && ! current_user_can( Caps::SETTINGS_MANAGE ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You cannot change someone with more access than you.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		return true;
	}
}
