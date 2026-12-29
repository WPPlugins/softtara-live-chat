<?php
/**
 * Plugin capabilities, role presets and per-agent overrides.
 *
 * Administrators hold every capability on their role. Other WordPress users
 * gain capabilities only by being an active agent, through their preset plus
 * explicit overrides, resolved in the user_has_cap filter.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Auth;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	public const ACCESS          = 'softtara_slcs_access';
	public const CHAT_VIEW       = 'softtara_slcs_chat_view';
	public const CHAT_REPLY      = 'softtara_slcs_chat_reply';
	public const CHAT_NOTE       = 'softtara_slcs_chat_note';
	public const CHAT_ASSIGN     = 'softtara_slcs_chat_assign';
	public const CHAT_DELETE     = 'softtara_slcs_chat_delete';
	public const TICKET_VIEW     = 'softtara_slcs_ticket_view';
	public const TICKET_REPLY    = 'softtara_slcs_ticket_reply';
	public const TICKET_NOTE     = 'softtara_slcs_ticket_note';
	public const TICKET_MANAGE   = 'softtara_slcs_ticket_manage';
	public const TICKET_ASSIGN   = 'softtara_slcs_ticket_assign';
	public const TICKET_CREATE   = 'softtara_slcs_ticket_create';
	public const TICKET_DELETE   = 'softtara_slcs_ticket_delete';
	public const CONTACTS_VIEW   = 'softtara_slcs_contacts_view';
	public const CANNED_MANAGE   = 'softtara_slcs_canned_manage';
	public const AGENTS_MANAGE   = 'softtara_slcs_agents_manage';
	public const TEAMS_MANAGE    = 'softtara_slcs_teams_manage';
	public const FORMS_MANAGE    = 'softtara_slcs_forms_manage';
	public const REPORTS_VIEW    = 'softtara_slcs_reports_view';
	public const REPORTS_EXPORT  = 'softtara_slcs_reports_export';
	public const SETTINGS_MANAGE = 'softtara_slcs_settings_manage';
	public const SCOPE_ALL_TEAMS = 'softtara_slcs_scope_all_teams';

	public const PRESET_MANAGER    = 'manager';
	public const PRESET_AGENT      = 'agent';
	public const PRESET_SUPERVISOR = 'supervisor';

	/** @return array<string,string> capability => human label */
	public static function all(): array {
		return array(
			self::ACCESS          => __( 'Open the support workspace', 'softtara-live-chat' ),
			self::CHAT_VIEW       => __( 'View chats', 'softtara-live-chat' ),
			self::CHAT_REPLY      => __( 'Reply to chats', 'softtara-live-chat' ),
			self::CHAT_NOTE       => __( 'Add private notes to chats', 'softtara-live-chat' ),
			self::CHAT_ASSIGN     => __( 'Claim, assign and transfer chats', 'softtara-live-chat' ),
			self::CHAT_DELETE     => __( 'Delete chats permanently', 'softtara-live-chat' ),
			self::TICKET_VIEW     => __( 'View tickets', 'softtara-live-chat' ),
			self::TICKET_REPLY    => __( 'Reply to tickets', 'softtara-live-chat' ),
			self::TICKET_NOTE     => __( 'Add private notes to tickets', 'softtara-live-chat' ),
			self::TICKET_MANAGE   => __( 'Change ticket status, priority, category and tags', 'softtara-live-chat' ),
			self::TICKET_ASSIGN   => __( 'Claim, assign and transfer tickets', 'softtara-live-chat' ),
			self::TICKET_CREATE   => __( 'Create tickets for customers', 'softtara-live-chat' ),
			self::TICKET_DELETE   => __( 'Delete tickets permanently', 'softtara-live-chat' ),
			self::CONTACTS_VIEW   => __( 'View contact profiles', 'softtara-live-chat' ),
			self::CANNED_MANAGE   => __( 'Manage shared saved replies', 'softtara-live-chat' ),
			self::AGENTS_MANAGE   => __( 'Manage agents', 'softtara-live-chat' ),
			self::TEAMS_MANAGE    => __( 'Manage teams', 'softtara-live-chat' ),
			self::FORMS_MANAGE    => __( 'Manage ticket forms and categories', 'softtara-live-chat' ),
			self::REPORTS_VIEW    => __( 'View reports', 'softtara-live-chat' ),
			self::REPORTS_EXPORT  => __( 'Export reports', 'softtara-live-chat' ),
			self::SETTINGS_MANAGE => __( 'Manage plugin settings', 'softtara-live-chat' ),
			self::SCOPE_ALL_TEAMS => __( 'See work across all teams', 'softtara-live-chat' ),
		);
	}

	/** @return string[] */
	public static function keys(): array {
		return array_keys( self::all() );
	}

	/** @return array<string,string[]> */
	public static function presets(): array {
		$agent = array(
			self::ACCESS,
			self::CHAT_VIEW,
			self::CHAT_REPLY,
			self::CHAT_NOTE,
			self::CHAT_ASSIGN,
			self::TICKET_VIEW,
			self::TICKET_REPLY,
			self::TICKET_NOTE,
			self::TICKET_MANAGE,
			self::TICKET_ASSIGN,
			self::TICKET_CREATE,
			self::CONTACTS_VIEW,
		);
		return array(
			self::PRESET_MANAGER    => array_values( array_diff( self::keys(), array( self::SETTINGS_MANAGE ) ) ),
			self::PRESET_AGENT      => $agent,
			self::PRESET_SUPERVISOR => array( self::ACCESS, self::CHAT_VIEW, self::TICKET_VIEW, self::CONTACTS_VIEW, self::REPORTS_VIEW, self::SCOPE_ALL_TEAMS ),
		);
	}

	/** @return array<string,string> */
	public static function preset_labels(): array {
		return array(
			self::PRESET_MANAGER    => __( 'Manager', 'softtara-live-chat' ),
			self::PRESET_AGENT      => __( 'Agent', 'softtara-live-chat' ),
			self::PRESET_SUPERVISOR => __( 'Supervisor (read-only)', 'softtara-live-chat' ),
		);
	}

	public static function register(): void {
		add_filter( 'user_has_cap', array( self::class, 'filter_user_caps' ), 10, 4 );
	}

	public static function grant_to_administrators(): void {
		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( self::keys() as $cap ) {
				$role->add_cap( $cap );
			}
		}
	}

	public static function remove_from_all_roles(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::keys() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}

	/**
	 * Resolves the effective plugin capabilities for one user.
	 *
	 * @return array<string,bool> Only entries the agent record decides.
	 */
	public static function agent_grants( int $user_id ): array {
		$agent = AgentDirectory::get( $user_id );
		if ( ! $agent ) {
			return array();
		}
		$decided = array();
		if ( (int) $agent->is_active ) {
			foreach ( self::presets()[ $agent->role_preset ] ?? array() as $cap ) {
				$decided[ $cap ] = true;
			}
		}
		$overrides = json_decode( (string) $agent->cap_overrides, true );
		if ( is_array( $overrides ) ) {
			$known = self::keys();
			foreach ( $overrides as $cap => $allow ) {
				if ( ! in_array( $cap, $known, true ) ) {
					continue;
				}
				// Grants need an active agent; revocations always apply.
				if ( $allow && (int) $agent->is_active ) {
					$decided[ $cap ] = true;
				} elseif ( ! $allow ) {
					$decided[ $cap ] = false;
				}
			}
		}
		return $decided;
	}

	/**
	 * user_has_cap filter. Only touches plugin capabilities.
	 *
	 * @param array<string,bool> $allcaps All caps of the user.
	 * @param string[]           $caps    Required primitive caps.
	 * @param array<int,mixed>   $args    Original arguments.
	 * @param \WP_User           $user    User object.
	 * @return array<string,bool>
	 */
	public static function filter_user_caps( $allcaps, $caps, $args, $user ) {
		if ( ! $user instanceof \WP_User || ! $user->ID ) {
			return $allcaps;
		}
		$ours = false;
		foreach ( (array) $caps as $cap ) {
			if ( is_string( $cap ) && str_starts_with( $cap, 'softtara_slcs_' ) ) {
				$ours = true;
				break;
			}
		}
		if ( ! $ours ) {
			return $allcaps;
		}

		$is_site_admin = ! empty( $allcaps['manage_options'] );
		foreach ( self::agent_grants( (int) $user->ID ) as $cap => $allowed ) {
			// Never let an override lock a site administrator out of plugin settings.
			if ( ! $allowed && $is_site_admin && self::SETTINGS_MANAGE === $cap ) {
				continue;
			}
			$allcaps[ $cap ] = $allowed;
		}
		return $allcaps;
	}
}
