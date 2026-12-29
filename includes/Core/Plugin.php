<?php
/**
 * Service wiring. Keeps the bootstrap file small.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Core;

use SoftTara\LiveChatSupport\Admin\Menu;
use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Migrator;
use SoftTara\LiveChatSupport\Rest\Routes;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;

	private bool $booted = false;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Run pending schema migrations (cheap option read when up to date).
		Migrator::maybe_upgrade();

		Capabilities::register();
		Cron::register();
		Activator::register_multisite_hooks();
		add_action( 'rest_api_init', array( Routes::class, 'register' ) );
		\SoftTara\LiveChatSupport\Services\Attachments::register_hooks();

		if ( is_admin() ) {
			( new Menu() )->register();
			\SoftTara\LiveChatSupport\Admin\ServicesBanner::register();
		}
		\SoftTara\LiveChatSupport\Frontend\Frontend::register();
		\SoftTara\LiveChatSupport\Privacy\PersonalData::register();

		/**
		 * Fires after the plugin's core services are wired.
		 */
		do_action( 'softtara_slcs_booted' );
	}
}
