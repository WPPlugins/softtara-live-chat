<?php
/**
 * Plugin Name:       Softtara Live Chat
 * Plugin URI:        https://softtara.com/softtara-live-chat
 * Description:       Live chat, help desk and support tickets for WordPress. Conversations, requests and contact details stay in your own database.
 * Version:           1.0.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            Softtara
 * Author URI:        https://softtara.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       softtara-live-chat
 * Domain Path:       /languages
 *
 * @package SoftTara\LiveChatSupport
 */

// This file must stay parseable on old PHP versions so the version check can run.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SOFTTARA_SLCS_VERSION', '1.0.0' );
define( 'SOFTTARA_SLCS_FILE', __FILE__ );
define( 'SOFTTARA_SLCS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SOFTTARA_SLCS_URL', plugin_dir_url( __FILE__ ) );
define( 'SOFTTARA_SLCS_MIN_PHP', '8.1' );
define( 'SOFTTARA_SLCS_MIN_WP', '6.8' );

if ( version_compare( PHP_VERSION, SOFTTARA_SLCS_MIN_PHP, '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__( 'Softtara Live Chat needs PHP %1$s or newer. This site runs PHP %2$s, so the plugin has not been loaded.', 'softtara-live-chat' ),
					SOFTTARA_SLCS_MIN_PHP,
					PHP_VERSION
				)
			);
			echo '</p></div>';
		}
	);
	return;
}

require_once SOFTTARA_SLCS_DIR . 'includes/Autoloader.php';
\SoftTara\LiveChatSupport\Autoloader::register();

register_activation_hook( __FILE__, array( '\SoftTara\LiveChatSupport\Core\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\SoftTara\LiveChatSupport\Core\Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\SoftTara\LiveChatSupport\Core\Plugin::instance()->boot();
	}
);
