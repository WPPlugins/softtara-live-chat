<?php
/**
 * Schema version 3: indexes for large sites. The inbox and ticket queue's
 * "anything changed?" checks (polled by every open workspace) and the
 * resolved-by-date lookups in reports and the overview now read indexes
 * instead of scanning whole tables. Additive only.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Database\Migrations;

use SoftTara\LiveChatSupport\Database\MigrationInterface;
use SoftTara\LiveChatSupport\Database\Schema;

defined( 'ABSPATH' ) || exit;

final class Migration003ListIndexes implements MigrationInterface {

	public function up(): void {
		Schema::install();
		if ( ! Schema::is_healthy() ) {
			throw new \RuntimeException( 'Schema update incomplete.' );
		}
	}
}
