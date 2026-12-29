<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * Data is kept unless "Delete all plugin data when the plugin is deleted" was
 * switched on under Softtara Support → System status.
 *
 * @package SoftTara\LiveChatSupport
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'SOFTTARA_SLCS_DIR' ) ) {
	define( 'SOFTTARA_SLCS_DIR', plugin_dir_path( __FILE__ ) );
}

require_once SOFTTARA_SLCS_DIR . 'includes/Autoloader.php';
\SoftTara\LiveChatSupport\Autoloader::register();
\SoftTara\LiveChatSupport\Core\Uninstaller::run();
