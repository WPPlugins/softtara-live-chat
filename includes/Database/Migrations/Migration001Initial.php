<?php
/**
 * Schema version 1: every table plus default records.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Database\Migrations;

use SoftTara\LiveChatSupport\Database\MigrationInterface;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Database\Seeder;

defined( 'ABSPATH' ) || exit;

final class Migration001Initial implements MigrationInterface {

	public function up(): void {
		Schema::install();
		if ( ! Schema::is_healthy() ) {
			throw new \RuntimeException( 'Schema creation incomplete.' );
		}
		Seeder::seed_defaults();
	}
}
