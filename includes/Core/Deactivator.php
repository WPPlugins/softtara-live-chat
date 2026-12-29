<?php
/**
 * Deactivation. Never deletes conversations, tickets or settings.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Core;

defined( 'ABSPATH' ) || exit;

final class Deactivator {

	/**
	 * @param bool $network_wide Whether the plugin is being network deactivated.
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				Cron::unschedule();
				restore_current_blog();
			}
			return;
		}
		Cron::unschedule();
	}
}
