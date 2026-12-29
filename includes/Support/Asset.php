<?php
/**
 * Version strings for the plugin's CSS and JavaScript.
 *
 * The plugin version alone is not enough: a browser, caching plugin or CDN
 * that kept an older file under the same version would keep serving it. Adding
 * the file's modification time gives every changed file a new address.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class Asset {

	/**
	 * @param string $relative Path inside the plugin, such as "assets/widget.js".
	 */
	public static function version( string $relative ): string {
		$file = SOFTTARA_SLCS_DIR . ltrim( $relative, '/' );
		$time = is_readable( $file ) ? (int) filemtime( $file ) : 0;
		return $time ? SOFTTARA_SLCS_VERSION . '.' . $time : SOFTTARA_SLCS_VERSION;
	}
}
