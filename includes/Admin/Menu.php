<?php
/**
 * Admin menu. Only screens that fully work are registered.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Admin;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Menu {

	public const SLUG          = 'softtara-live-chat';
	public const STATUS_SLUG   = 'softtara-live-chat-status';
	public const REPLIES_SLUG  = 'softtara-live-chat-replies';
	public const OVERVIEW_SLUG = 'softtara-live-chat-overview';
	public const TICKETS_SLUG  = 'softtara-live-chat-tickets';
	public const CONTACTS_SLUG = 'softtara-live-chat-contacts';
	public const TEAM_SLUG     = 'softtara-live-chat-team';
	public const ME_SLUG       = 'softtara-live-chat-me';
	public const SETTINGS_SLUG = 'softtara-live-chat-settings';
	public const REPORTS_SLUG  = 'softtara-live-chat-reports';

	/** @var string[] Hook suffixes of our screens, used to scope asset loading. */
	private array $status_hooks = array();

	/** @var array<string,string> hook suffix => workspace route */
	private array $workspace_hooks = array();

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_pages' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		( new StatusPage() )->register_handlers();
	}

	public function add_pages(): void {
		$workspace = new WorkspacePage();
		$status    = new StatusPage();
		$waiting   = current_user_can( Capabilities::CHAT_VIEW ) ? self::waiting_count() : 0;
		$bubble    = $waiting ? ' <span class="awaiting-mod count-' . (int) $waiting . '"><span class="pending-count">' . (int) $waiting . '</span></span>' : '';

		$hook = add_menu_page(
			__( 'Softtara Support', 'softtara-live-chat' ),
			__( 'Softtara Support', 'softtara-live-chat' ) . $bubble,
			Capabilities::ACCESS,
			self::SLUG,
			array( $workspace, 'render' ),
			self::icon(),
			58
		);
		// People without chat access land on the overview instead.
		$this->workspace_hooks[ $hook ] = current_user_can( Capabilities::CHAT_VIEW ) ? 'chats' : 'overview';

		$pages = array(
			array( self::SLUG, __( 'Chats', 'softtara-live-chat' ), Capabilities::CHAT_VIEW, 'chats', $bubble ),
			array( self::OVERVIEW_SLUG, __( 'Overview', 'softtara-live-chat' ), Capabilities::ACCESS, 'overview', '' ),
			array( self::TICKETS_SLUG, __( 'Tickets', 'softtara-live-chat' ), Capabilities::TICKET_VIEW, 'tickets', '' ),
			array( self::CONTACTS_SLUG, __( 'Contacts', 'softtara-live-chat' ), Capabilities::CONTACTS_VIEW, 'contacts', '' ),
			array( self::REPORTS_SLUG, __( 'Reports', 'softtara-live-chat' ), Capabilities::REPORTS_VIEW, 'reports', '' ),
			array( self::REPLIES_SLUG, __( 'Saved replies', 'softtara-live-chat' ), Capabilities::ACCESS, 'replies', '' ),
			array( self::TEAM_SLUG, __( 'Team', 'softtara-live-chat' ), current_user_can( Capabilities::AGENTS_MANAGE ) ? Capabilities::AGENTS_MANAGE : Capabilities::TEAMS_MANAGE, 'team', '' ),
			array( self::ME_SLUG, __( 'Your settings', 'softtara-live-chat' ), Capabilities::ACCESS, 'me', '' ),
			array( self::SETTINGS_SLUG, __( 'Settings', 'softtara-live-chat' ), Capabilities::SETTINGS_MANAGE, 'settings', '' ),
		);
		foreach ( $pages as [ $slug, $title, $cap, $route, $extra ] ) {
			$hook = add_submenu_page( self::SLUG, $title, $title . $extra, $cap, $slug, array( $workspace, 'render' ) );
			if ( $hook ) {
				$this->workspace_hooks[ $hook ] = $route;
			}
		}

		$this->status_hooks[] = add_submenu_page( self::SLUG, __( 'System status', 'softtara-live-chat' ), __( 'System status', 'softtara-live-chat' ), Capabilities::SETTINGS_MANAGE, self::STATUS_SLUG, array( $status, 'render' ) );
	}

	public function enqueue( string $hook_suffix ): void {
		if ( in_array( $hook_suffix, $this->status_hooks, true ) ) {
			wp_enqueue_style( 'softtara-slcs-admin', SOFTTARA_SLCS_URL . 'assets/admin.css', array(), \SoftTara\LiveChatSupport\Support\Asset::version( 'assets/admin.css' ) );
		}
		if ( isset( $this->workspace_hooks[ $hook_suffix ] ) ) {
			WorkspacePage::enqueue( $this->workspace_hooks[ $hook_suffix ] );
		}
	}

	/** Chats waiting for an agent that this user can see. */
	public static function waiting_count(): int {
		global $wpdb;
		[ $scope, $args ] = AgentScope::conversation_sql( get_current_user_id() );
		return (int) $wpdb->get_var( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( "SELECT COUNT(*) FROM %i c WHERE c.status = 'queued' AND {$scope}", array_merge( array( Schema::table( 'conversations' ) ), $args ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/** Original menu icon: a speech bubble cut like a ticket stub. */
	private static function icon(): string {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M3 3h14a1 1 0 0 1 1 1v3.1a1.9 1.9 0 0 0 0 3.8V14a1 1 0 0 1-1 1H8.5L5 17.8V15H3a1 1 0 0 1-1-1v-3.1a1.9 1.9 0 0 0 0-3.8V4a1 1 0 0 1 1-1zm3 4.5v1.5h8V7.5zm0 3v1.5h5v-1.5z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}
}
