<?php
/**
 * Default records. Every insert is guarded so re-running never duplicates data.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Database;

use SoftTara\LiveChatSupport\Support\Clock;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Seeder {

	public static function seed_defaults(): void {
		self::seed_category();
		self::seed_ticket_form();
		self::seed_current_admin_agent();
	}

	private static function seed_category(): void {
		global $wpdb;
		$table = Schema::table( 'ticket_categories' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) > 0 ) {
			return;
		}
		$now = Clock::now();
		$wpdb->insert(
			$table,
			array(
				'name'       => 'General',
				'slug'       => 'general',
				'status'     => 'active',
				'sort_order' => 0,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
	}

	/**
	 * The default public ticket form. Locked fields cannot be removed later
	 * because the ticket model depends on them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function default_form_fields(): array {
		return array(
			array(
				'key'      => 'name',
				'type'     => 'text',
				'label'    => 'Your name',
				'required' => true,
				'locked'   => true,
				'visible'  => true,
				'help'     => '',
			),
			array(
				'key'      => 'email',
				'type'     => 'email',
				'label'    => 'Email address',
				'required' => true,
				'locked'   => true,
				'visible'  => true,
				'help'     => 'We send updates about your ticket here.',
			),
			array(
				'key'      => 'subject',
				'type'     => 'text',
				'label'    => 'Subject',
				'required' => true,
				'locked'   => true,
				'visible'  => true,
				'help'     => '',
			),
			array(
				'key'      => 'category',
				'type'     => 'category',
				'label'    => 'Topic',
				'required' => false,
				'locked'   => true,
				'visible'  => true,
				'help'     => '',
			),
			array(
				'key'      => 'priority',
				'type'     => 'priority',
				'label'    => 'How urgent is this?',
				'required' => false,
				'locked'   => true,
				'visible'  => false,
				'help'     => '',
			),
			array(
				'key'      => 'description',
				'type'     => 'textarea',
				'label'    => 'How can we help?',
				'required' => true,
				'locked'   => true,
				'visible'  => true,
				'help'     => 'Include any details that help us reproduce or understand the issue.',
			),
		);
	}

	private static function seed_ticket_form(): void {
		global $wpdb;
		$table = Schema::table( 'ticket_forms' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) > 0 ) {
			return;
		}
		$now = Clock::now();
		$wpdb->insert(
			$table,
			array(
				'name'       => 'Support request',
				'slug'       => 'support-request',
				'fields'     => wp_json_encode( self::default_form_fields() ),
				'is_default' => 1,
				'status'     => 'active',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
	}

	/**
	 * Registers the administrator who activates the plugin as the first agent,
	 * so routing has somebody to route to.
	 */
	private static function seed_current_admin_agent(): void {
		global $wpdb;
		$user = wp_get_current_user();
		if ( ! $user->exists() || ! user_can( $user, 'manage_options' ) ) {
			return;
		}
		$table = Schema::table( 'agents' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM %i WHERE user_id = %d', $table, $user->ID ) ) ) {
			return;
		}
		$now = Clock::now();
		$wpdb->insert(
			$table,
			array(
				'user_id'      => $user->ID,
				'display_name' => $user->display_name,
				'role_preset'  => 'manager',
				'is_active'    => 1,
				'presence'     => 'offline',
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
	}
}
