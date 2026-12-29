<?php
/**
 * The agent workspace: a single-page app talking only to the REST API.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Admin;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Frontend\Strings;
use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Services\Presence;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class WorkspacePage {

	public function render(): void {
		if ( ! current_user_can( Caps::ACCESS ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'softtara-live-chat' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap stlc-ws-wrap"><h1 class="screen-reader-text">' . esc_html__( 'Softtara Support', 'softtara-live-chat' ) . '</h1>';
		echo '<div id="stlc-workspace" class="stlc-ws"><noscript><p>' . esc_html__( 'The support workspace needs JavaScript.', 'softtara-live-chat' ) . '</p></noscript></div></div>';
	}

	public static function enqueue( string $route ): void {
		wp_enqueue_style( 'softtara-slcs-workspace', SOFTTARA_SLCS_URL . 'assets/workspace.css', array(), \SoftTara\LiveChatSupport\Support\Asset::version( 'assets/workspace.css' ) );
		wp_enqueue_script( 'softtara-slcs-workspace', SOFTTARA_SLCS_URL . 'assets/workspace.js', array(), \SoftTara\LiveChatSupport\Support\Asset::version( 'assets/workspace.js' ), array( 'in_footer' => true ) );
		wp_add_inline_script( 'softtara-slcs-workspace', 'window.SofttaraDesk = ' . wp_json_encode( self::config( $route ) ) . ';', 'before' );
	}

	/** @return array<string,mixed> */
	public static function config( string $route ): array {
		$me    = get_current_user_id();
		$agent = AgentDirectory::get( $me );
		$caps  = array();
		foreach ( array(
			'chat_view'      => Caps::CHAT_VIEW,
			'chat_reply'     => Caps::CHAT_REPLY,
			'chat_note'      => Caps::CHAT_NOTE,
			'chat_assign'    => Caps::CHAT_ASSIGN,
			'chat_delete'    => Caps::CHAT_DELETE,
			'ticket_view'    => Caps::TICKET_VIEW,
			'ticket_create'  => Caps::TICKET_CREATE,
			'contacts_view'  => Caps::CONTACTS_VIEW,
			'canned_manage'  => Caps::CANNED_MANAGE,
			'settings'       => Caps::SETTINGS_MANAGE,
			'ticket_reply'   => Caps::TICKET_REPLY,
			'ticket_note'    => Caps::TICKET_NOTE,
			'ticket_manage'  => Caps::TICKET_MANAGE,
			'ticket_assign'  => Caps::TICKET_ASSIGN,
			'ticket_delete'  => Caps::TICKET_DELETE,
			'agents_manage'  => Caps::AGENTS_MANAGE,
			'teams_manage'   => Caps::TEAMS_MANAGE,
			'reports_view'   => Caps::REPORTS_VIEW,
			'reports_export' => Caps::REPORTS_EXPORT,
		) as $key => $cap ) {
			$caps[ $key ] = current_user_can( $cap );
		}
		return array(
			'rest'           => esc_url_raw( rest_url( 'softtara-live-chat/v1/' ) ),
			'nonce'          => wp_create_nonce( 'wp_rest' ),
			'route'          => $route,
			'lang'           => get_bloginfo( 'language' ),
			'me'             => array(
				'id'       => $me,
				'name'     => Messages::agent_name( $me ),
				'isAgent'  => (bool) $agent,
				'presence' => $agent ? $agent->presence : 'offline',
			),
			'caps'           => $caps,
			'heartbeat'      => max( 20, (int) floor( Presence::ttl() / 3 ) ),
			'poll'           => (int) Settings::get( 'poll_interval' ),
			'soundDefault'   => (bool) Settings::get( 'agent_sound' ),
			'servicesBanner' => ServicesBanner::config( $me ),
			'previewUrl'     => current_user_can( Caps::SETTINGS_MANAGE ) ? add_query_arg( 'stlc_preview', wp_create_nonce( 'softtara_slcs_preview' ), home_url( '/' ) ) : null,
			'maxLength'      => (int) Settings::get( 'chat_max_message_length' ),
			'uploads'        => array(
				'enabled'  => (bool) Settings::get( 'attachments_enabled' ),
				'maxMb'    => (int) Settings::get( 'attachment_max_mb' ),
				'types'    => explode( ',', (string) Settings::get( 'attachment_types' ) ),
				'maxFiles' => Attachments::MAX_PER_MESSAGE,
			),
			'urls'           => array(
				'overview'     => admin_url( 'admin.php?page=' . Menu::OVERVIEW_SLUG ),
				'chats'        => current_user_can( Caps::CHAT_VIEW ) ? admin_url( 'admin.php?page=' . Menu::SLUG ) : null,
				'tickets'      => current_user_can( Caps::TICKET_VIEW ) ? admin_url( 'admin.php?page=' . Menu::TICKETS_SLUG ) : null,
				'contacts'     => current_user_can( Caps::CONTACTS_VIEW ) ? admin_url( 'admin.php?page=' . Menu::CONTACTS_SLUG ) : null,
				'reports'      => current_user_can( Caps::REPORTS_VIEW ) ? admin_url( 'admin.php?page=' . Menu::REPORTS_SLUG ) : null,
				'replies'      => admin_url( 'admin.php?page=' . Menu::REPLIES_SLUG ),
				'team'         => current_user_can( Caps::AGENTS_MANAGE ) || current_user_can( Caps::TEAMS_MANAGE ) ? admin_url( 'admin.php?page=' . Menu::TEAM_SLUG ) : null,
				'me'           => admin_url( 'admin.php?page=' . Menu::ME_SLUG ),
				'status'       => current_user_can( Caps::SETTINGS_MANAGE ) ? admin_url( 'admin.php?page=' . Menu::STATUS_SLUG ) : null,
				'settings'     => current_user_can( Caps::SETTINGS_MANAGE ) ? admin_url( 'admin.php?page=' . Menu::SETTINGS_SLUG ) : null,
				'privacyTools' => current_user_can( 'export_others_personal_requests' ) /* phpcs:ignore WordPress.WP.Capabilities.Unknown -- WordPress core capability for the personal-data tools. */ ? admin_url( 'export-personal-data.php' ) : null,
				'siteFront'    => home_url( '/' ),
			),
			'presets'        => Caps::preset_labels(),
			'capLabels'      => Caps::all(),
			'i18n'           => Strings::workspace() + Strings::workspace_more() + ( current_user_can( Caps::SETTINGS_MANAGE ) ? Strings::settings() : array() ) + ( current_user_can( Caps::REPORTS_VIEW ) ? Strings::reports() : array() ),
			'timezone'       => wp_timezone_string(),
			'today'          => wp_date( 'Y-m-d' ),
		);
	}
}
