<?php
/**
 * Environment requirement checks.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Core;

defined( 'ABSPATH' ) || exit;

final class Requirements {

	public static function php_ok(): bool {
		return version_compare( PHP_VERSION, SOFTTARA_SLCS_MIN_PHP, '>=' );
	}

	public static function wp_ok(): bool {
		return version_compare( get_bloginfo( 'version' ), SOFTTARA_SLCS_MIN_WP, '>=' );
	}

	public static function met(): bool {
		return self::php_ok() && self::wp_ok();
	}

	public static function message(): string {
		return sprintf(
			/* translators: 1: minimum WordPress version, 2: minimum PHP version */
			__( 'Softtara Live Chat needs WordPress %1$s or newer and PHP %2$s or newer.', 'softtara-live-chat' ),
			SOFTTARA_SLCS_MIN_WP,
			SOFTTARA_SLCS_MIN_PHP
		);
	}
}
