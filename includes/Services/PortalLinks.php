<?php
/**
 * Where the customer portal lives, and links into it.
 *
 * Access secrets go in the URL fragment (#access=…), which browsers never
 * send to servers, so they stay out of server logs, analytics and referrers.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class PortalLinks {

	public const SHORTCODE      = 'softtara_support_portal';
	public const FORM_SHORTCODE = 'softtara_support_ticket_form';

	public static function page_url(): ?string {
		return self::find_page( 'portal_page_id', self::SHORTCODE, 'softtara_slcs_portal_page_found' );
	}

	/** The page holding the ticket form, if any (falls back to the portal, which also offers the form). */
	public static function form_url(): ?string {
		return self::find_page( 'ticket_form_page_id', self::FORM_SHORTCODE, 'softtara_slcs_form_page_found' ) ?? self::page_url();
	}

	private static function find_page( string $setting, string $shortcode, string $cache_option ): ?string {
		$page_id = (int) Settings::get( $setting );
		if ( $page_id > 0 && 'publish' === get_post_status( $page_id ) ) {
			return get_permalink( $page_id );
		}
		$cached = (int) get_option( $cache_option, 0 );
		if ( $cached && 'publish' === get_post_status( $cached ) && has_shortcode( (string) get_post_field( 'post_content', $cached ), $shortcode ) ) {
			return get_permalink( $cached );
		}
		global $wpdb;
		$found = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ('page','post') AND post_content LIKE %s ORDER BY post_type = 'page' DESC, ID ASC LIMIT 1",
				'%' . $wpdb->esc_like( '[' . $shortcode ) . '%'
			)
		);
		update_option( $cache_option, $found, false );
		return $found ? get_permalink( $found ) : null;
	}

	/** Forget cached page lookups when content changes. */
	public static function register_hooks(): void {
		$flush = static function () {
			delete_option( 'softtara_slcs_portal_page_found' );
			delete_option( 'softtara_slcs_form_page_found' );
		};
		add_action( 'save_post_page', $flush );
		add_action( 'save_post_post', $flush );
		add_action( 'deleted_post', $flush );
	}

	public static function access_url( string $token ): ?string {
		$page = self::page_url();
		return $page ? $page . '#access=' . rawurlencode( $token ) : null;
	}
}
