<?php
/**
 * Schema version 2: email scope on access tokens, used by customer portal
 * sign-in links and portal sessions. Additive only.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Database\Migrations;

use SoftTara\LiveChatSupport\Database\MigrationInterface;
use SoftTara\LiveChatSupport\Database\Schema;

defined( 'ABSPATH' ) || exit;

final class Migration002PortalSessions implements MigrationInterface {

	public function up(): void {
		Schema::install();
		if ( ! Schema::is_healthy() ) {
			throw new \RuntimeException( 'Schema update incomplete.' );
		}
	}
}
