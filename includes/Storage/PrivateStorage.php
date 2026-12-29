<?php
/**
 * Private attachment storage.
 *
 * Files are written under a directory with a random name and served only
 * through a permission-checked endpoint (Milestone 2). Apache and IIS deny
 * direct access through the files written here. Nginx ignores .htaccess, so
 * the status screen can probe whether files are reachable by URL. The folder
 * is always inside the uploads directory returned by wp_upload_dir().
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Storage;

defined( 'ABSPATH' ) || exit;

final class PrivateStorage {

	public const DIR_OPTION   = 'softtara_slcs_storage_suffix';
	public const PROBE_OPTION = 'softtara_slcs_storage_probe';

	public static function base_dir(): string {
		$uploads = wp_upload_dir( null, false );
		return untrailingslashit( $uploads['basedir'] ) . '/softtara-live-chat-' . self::suffix();
	}

	/**
	 * Creates the directory and its deny files. Safe to call repeatedly.
	 */
	public static function prepare(): bool {
		$dir = self::base_dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		$files = array(
			'.htaccess'  => "# Softtara Live Chat: files here are served only through the plugin.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder allow,deny\n\tDeny from all\n</IfModule>\n",
			'index.php'  => "<?php\n// Silence is golden.\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n\t</system.webServer>\n</configuration>\n",
		);
		$ok    = true;
		foreach ( $files as $name => $contents ) {
			$path = $dir . '/' . $name;
			if ( ! file_exists( $path ) ) {
				$ok = ( false !== file_put_contents( $path, $contents ) ) && $ok; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			}
		}
		return $ok;
	}

	/**
	 * The folder exists and this process can write to it, including the
	 * current month's sub-folder when one exists. A folder created by a
	 * different system user (for example WP-CLI run as root) fails here.
	 */
	public static function is_ready(): bool {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) || ! file_exists( $dir . '/index.php' ) ) {
			return false;
		}
		$month = $dir . '/' . gmdate( 'Y/m' );
		return ! is_dir( $month ) || wp_is_writable( $month );
	}

	/**
	 * Checks over HTTP whether a file in storage can be fetched by URL.
	 *
	 * @return array{result:string,checked_at:int,http_code:int}
	 *   result: protected | exposed | unknown
	 */
	public static function probe(): array {
		$report = array(
			'result'     => 'unknown',
			'checked_at' => time(),
			'http_code'  => 0,
		);

		if ( ! self::prepare() ) {
			update_option( self::PROBE_OPTION, $report, false );
			return $report;
		}

		$name   = 'probe-' . wp_generate_password( 20, false, false ) . '.txt';
		$marker = 'softtara-probe-' . wp_generate_password( 16, false, false );
		$path   = self::base_dir() . '/' . $name;
		if ( false === file_put_contents( $path, $marker ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			update_option( self::PROBE_OPTION, $report, false );
			return $report;
		}

		$uploads  = wp_upload_dir( null, false );
		$url      = trailingslashit( $uploads['baseurl'] ) . 'softtara-live-chat-' . self::suffix() . '/' . $name;
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter for loopback requests.
			)
		);
		wp_delete_file( $path );

		if ( ! is_wp_error( $response ) ) {
			$code                = (int) wp_remote_retrieve_response_code( $response );
			$report['http_code'] = $code;
			if ( 200 === $code && str_contains( (string) wp_remote_retrieve_body( $response ), $marker ) ) {
				$report['result'] = 'exposed';
			} elseif ( in_array( $code, array( 401, 403, 404, 410 ), true ) ) {
				$report['result'] = 'protected';
			}
		}
		update_option( self::PROBE_OPTION, $report, false );
		return $report;
	}

	/** @return array{result:string,checked_at:int,http_code:int}|null */
	public static function last_probe(): ?array {
		$report = get_option( self::PROBE_OPTION, null );
		return is_array( $report ) ? $report : null;
	}

	/**
	 * Recursively removes the storage directory. Only used by explicit uninstall.
	 */
	public static function destroy(): void {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $items as $item ) {
			if ( $item->isDir() ) {
				rmdir( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			} else {
				wp_delete_file( $item->getPathname() );
			}
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	private static function suffix(): string {
		$suffix = get_option( self::DIR_OPTION, '' );
		if ( ! is_string( $suffix ) || ! preg_match( '/^[a-f0-9]{16}$/', $suffix ) ) {
			$suffix = bin2hex( random_bytes( 8 ) );
			update_option( self::DIR_OPTION, $suffix, false );
		}
		return $suffix;
	}
}
