<?php
/**
 * Contract for schema migrations. Migrations must only add, never drop data.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Database;

defined( 'ABSPATH' ) || exit;

interface MigrationInterface {
	public function up(): void;
}
