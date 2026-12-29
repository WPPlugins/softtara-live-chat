<?php
/**
 * Versioned, additive schema migrations guarded by a lock.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Database;

use SoftTara\LiveChatSupport\Database\Migrations\Migration001Initial;
use SoftTara\LiveChatSupport\Database\Migrations\Migration002PortalSessions;
use SoftTara\LiveChatSupport\Database\Migrations\Migration003ListIndexes;
use SoftTara\LiveChatSupport\Support\Logger;

defined( 'ABSPATH' ) || exit;

final class Migrator {

	/** Must equal the highest key in migrations(); a test enforces this. */
	public const SCHEMA_VERSION = 3;
	public const OPTION         = 'softtara_slcs_db_version';
	public const LOCK_OPTION    = 'softtara_slcs_migration_lock';
	private const LOCK_TTL      = 600;

	/**
	 * Ordered migrations keyed by the schema version they produce.
	 *
	 * @return array<int,class-string<MigrationInterface>>
	 */
	public static function migrations(): array {
		return array(
			1 => Migration001Initial::class,
			2 => Migration002PortalSessions::class,
			3 => Migration003ListIndexes::class,
		);
	}

	public static function installed_version(): int {
		return (int) get_option( self::OPTION, 0 );
	}

	public static function needs_upgrade(): bool {
		return self::installed_version() < self::SCHEMA_VERSION;
	}

	public static function maybe_upgrade(): void {
		if ( self::needs_upgrade() ) {
			self::run();
		}
	}

	/**
	 * Runs every pending migration in order.
	 *
	 * @return array{status:string,ran:int[],error?:string}
	 */
	public static function run(): array {
		if ( ! self::acquire_lock() ) {
			return array(
				'status' => 'locked',
				'ran'    => array(),
			);
		}

		$ran = array();
		try {
			$migrations = self::migrations();
			ksort( $migrations );
			foreach ( $migrations as $version => $class ) {
				if ( $version <= self::installed_version() ) {
					continue;
				}
				( new $class() )->up();
				update_option( self::OPTION, (int) $version, true );
				$ran[] = (int) $version;
			}
			return array(
				'status' => 'ok',
				'ran'    => $ran,
			);
		} catch ( \Throwable $e ) {
			Logger::error(
				'migration_failed',
				array(
					'version_reached' => self::installed_version(),
					'exception'       => get_class( $e ),
				)
			);
			return array(
				'status' => 'failed',
				'ran'    => $ran,
				'error'  => $e->getMessage(),
			);
		} finally {
			delete_option( self::LOCK_OPTION );
		}
	}

	/**
	 * Re-applies table definitions without changing the recorded version.
	 * Safe at any time: dbDelta only adds missing tables, columns and keys.
	 *
	 * @return string[]
	 */
	public static function repair(): array {
		return Schema::install();
	}

	private static function acquire_lock(): bool {
		if ( add_option( self::LOCK_OPTION, time(), '', false ) ) {
			return true;
		}
		$since = (int) get_option( self::LOCK_OPTION, 0 );
		if ( $since && ( time() - $since ) > self::LOCK_TTL ) {
			delete_option( self::LOCK_OPTION );
			return add_option( self::LOCK_OPTION, time(), '', false );
		}
		return false;
	}
}
