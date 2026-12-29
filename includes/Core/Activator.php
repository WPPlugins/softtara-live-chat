<?php
/**
 * Activation, including multisite network activation and new sites.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Core;

use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Migrator;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Storage\PrivateStorage;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Activator {

	/**
	 * Activation hook callback.
	 *
	 * @param bool $network_wide Whether the plugin is being network activated.
	 */
	public static function activate( $network_wide = false ): void {
		if ( ! Requirements::met() ) {
			deactivate_plugins( plugin_basename( SOFTTARA_SLCS_FILE ) );
			wp_die( esc_html( Requirements::message() ), '', array( 'back_link' => true ) );
		}

		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::activate_site();
				restore_current_blog();
			}
			return;
		}

		self::activate_site();
	}

	/**
	 * Idempotent per-site setup. Safe to run again on re-activation.
	 */
	public static function activate_site(): void {
		Settings::ensure_defaults();
		// Re-activation repairs missing tables or columns (dbDelta only adds), then
		// runs any pending migrations. Existing data is never touched.
		Schema::install();
		Migrator::run();
		Capabilities::grant_to_administrators();
		PrivateStorage::prepare();
		Cron::schedule();
	}

	public static function register_multisite_hooks(): void {
		if ( ! is_multisite() ) {
			return;
		}
		// When a site is deleted from the network, WordPress drops only the tables
		// it is told about; without this its chats, requests and contact details
		// would be left behind. (Its files go with the site's uploads folder.)
		add_filter(
			'wpmu_drop_tables',
			static function ( $tables, $site_id ) {
				global $wpdb;
				$prefix = $wpdb->get_blog_prefix( (int) $site_id );
				foreach ( array_keys( Schema::definitions() ) as $short ) {
					$tables[] = $prefix . Schema::PREFIX . $short;
				}
				return $tables;
			},
			10,
			2
		);
		add_action(
			'wp_initialize_site',
			static function ( \WP_Site $site ) {
				if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				if ( is_plugin_active_for_network( plugin_basename( SOFTTARA_SLCS_FILE ) ) ) {
					switch_to_blog( (int) $site->blog_id );
					self::activate_site();
					restore_current_blog();
				}
			},
			20
		);
	}
}
