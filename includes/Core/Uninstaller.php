<?php
/**
 * Uninstall. Keeps all data unless the site owner explicitly opted in to deletion.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Core;

use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Migrator;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Storage\PrivateStorage;
use SoftTara\LiveChatSupport\Support\Logger;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Uninstaller {

	public static function run(): void {
		if ( is_multisite() ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}
			return;
		}
		self::uninstall_site();
	}

	/**
	 * @return bool True when data was deleted.
	 */
	public static function uninstall_site(): bool {
		Settings::flush_cache();
		Cron::unschedule();
		if ( ! Settings::get( 'delete_data_on_uninstall' ) ) {
			return false;
		}
		Schema::drop_all();
		PrivateStorage::destroy();
		Capabilities::remove_from_all_roles();
		foreach ( array( Settings::OPTION, Migrator::OPTION, Migrator::LOCK_OPTION, Logger::OPTION, PrivateStorage::DIR_OPTION, PrivateStorage::PROBE_OPTION ) as $option ) {
			delete_option( $option );
		}
		// The services banner's per-site schedule, kept as a user option.
		delete_metadata( 'user', 0, $GLOBALS['wpdb']->get_blog_prefix() . \SoftTara\LiveChatSupport\Admin\ServicesBanner::KEY, '', true );
		// Everything else carrying the plugin's prefix: customised emails, page
		// lookups, routing pointers and short-lived caches. A fixed list would
		// miss whatever a later version adds.
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'softtara_slcs_' ) . '%',
				$wpdb->esc_like( '_transient_softtara_slcs_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_softtara_slcs_' ) . '%'
			)
		);
		wp_cache_flush();
		Settings::flush_cache();
		return true;
	}
}
