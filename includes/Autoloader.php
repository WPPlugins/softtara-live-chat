<?php
/**
 * PSR-4 style autoloader for the plugin namespace.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport;

defined( 'ABSPATH' ) || exit;

/**
 * Maps SoftTara\LiveChatSupport\Foo\Bar to includes/Foo/Bar.php.
 */
final class Autoloader {

	private const PREFIX = 'SoftTara\\LiveChatSupport\\';

	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	public static function load( string $class_name ): void {
		if ( ! str_starts_with( $class_name, self::PREFIX ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( self::PREFIX ) );
		// Only allow word characters and namespace separators; never a path.
		if ( ! preg_match( '/^[A-Za-z0-9_\\\\]+$/', $relative ) ) {
			return;
		}
		$file = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
