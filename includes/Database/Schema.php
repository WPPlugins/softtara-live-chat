<?php
/**
 * Single source of truth for every custom table.
 *
 * Definitions follow dbDelta() rules: one column per line, KEY (not INDEX),
 * two spaces after PRIMARY KEY.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Database;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Schema {

	public const PREFIX = 'softtara_slcs_';

	public static function table( string $short ): string {
		global $wpdb;
		return $wpdb->prefix . self::PREFIX . $short;
	}

	/**
	 * Column and key bodies keyed by short table name.
	 *
	 * @return array<string,string>
	 */
	public static function definitions(): array {
		return array(
			'contacts'                  => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
wp_user_id bigint(20) unsigned DEFAULT NULL,
name varchar(190) NOT NULL DEFAULT '',
email varchar(190) NOT NULL DEFAULT '',
email_verified_at datetime DEFAULT NULL,
locale varchar(20) NOT NULL DEFAULT '',
timezone varchar(64) NOT NULL DEFAULT '',
custom_fields longtext DEFAULT NULL,
first_seen_at datetime NOT NULL,
last_seen_at datetime NOT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY email (email),
KEY wp_user_id (wp_user_id),
KEY last_seen_at (last_seen_at)",

			'visitor_sessions'          => '
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
contact_id bigint(20) unsigned DEFAULT NULL,
token_hash char(64) NOT NULL,
created_at datetime NOT NULL,
last_seen_at datetime NOT NULL,
expires_at datetime NOT NULL,
revoked_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY token_hash (token_hash),
KEY contact_id (contact_id),
KEY expires_at (expires_at)',

			'conversations'             => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
contact_id bigint(20) unsigned NOT NULL,
session_id bigint(20) unsigned DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'new',
priority varchar(10) NOT NULL DEFAULT 'normal',
source varchar(20) NOT NULL DEFAULT 'widget',
is_offline tinyint(1) NOT NULL DEFAULT 0,
team_id bigint(20) unsigned DEFAULT NULL,
owner_id bigint(20) unsigned DEFAULT NULL,
open_lock bigint(20) unsigned DEFAULT NULL,
subject varchar(190) NOT NULL DEFAULT '',
page_url text DEFAULT NULL,
page_title varchar(255) NOT NULL DEFAULT '',
referrer text DEFAULT NULL,
browser varchar(64) NOT NULL DEFAULT '',
os varchar(64) NOT NULL DEFAULT '',
device varchar(20) NOT NULL DEFAULT '',
locale varchar(20) NOT NULL DEFAULT '',
timezone varchar(64) NOT NULL DEFAULT '',
ip_address varbinary(16) DEFAULT NULL,
country_code char(2) NOT NULL DEFAULT '',
rating tinyint(1) unsigned DEFAULT NULL,
rating_comment text DEFAULT NULL,
rated_at datetime DEFAULT NULL,
last_message_id bigint(20) unsigned NOT NULL DEFAULT 0,
visitor_last_read_id bigint(20) unsigned NOT NULL DEFAULT 0,
last_visitor_message_at datetime DEFAULT NULL,
last_agent_message_at datetime DEFAULT NULL,
first_response_at datetime DEFAULT NULL,
resolved_at datetime DEFAULT NULL,
closed_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
last_activity_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY open_lock (open_lock),
KEY status_activity (status,last_activity_at),
KEY status_updated (status,updated_at,last_message_id),
KEY resolved_at (resolved_at),
KEY owner_status (owner_id,status),
KEY team_status (team_id,status),
KEY contact_id (contact_id),
KEY created_at (created_at)",

			'conversation_participants' => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
conversation_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
role varchar(20) NOT NULL DEFAULT 'participant',
last_read_message_id bigint(20) unsigned NOT NULL DEFAULT 0,
joined_at datetime NOT NULL,
left_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY conversation_user (conversation_id,user_id),
KEY user_id (user_id)",

			'messages'                  => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
conversation_id bigint(20) unsigned NOT NULL,
author_type varchar(10) NOT NULL,
author_id bigint(20) unsigned DEFAULT NULL,
visibility varchar(10) NOT NULL DEFAULT 'public',
kind varchar(20) NOT NULL DEFAULT 'text',
body longtext DEFAULT NULL,
event_type varchar(40) NOT NULL DEFAULT '',
event_data longtext DEFAULT NULL,
client_ref varchar(64) DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY conversation_client_ref (conversation_id,client_ref),
KEY conversation_id (conversation_id,id),
KEY conversation_visibility (conversation_id,visibility,id)",

			'tickets'                   => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ticket_number varchar(32) NOT NULL,
contact_id bigint(20) unsigned NOT NULL,
wp_user_id bigint(20) unsigned DEFAULT NULL,
requester_name varchar(190) NOT NULL DEFAULT '',
requester_email varchar(190) NOT NULL DEFAULT '',
subject varchar(255) NOT NULL DEFAULT '',
category_id bigint(20) unsigned DEFAULT NULL,
form_id bigint(20) unsigned DEFAULT NULL,
status varchar(30) NOT NULL DEFAULT 'new',
priority varchar(10) NOT NULL DEFAULT 'normal',
team_id bigint(20) unsigned DEFAULT NULL,
owner_id bigint(20) unsigned DEFAULT NULL,
source varchar(20) NOT NULL DEFAULT 'form',
custom_fields longtext DEFAULT NULL,
idempotency_key char(64) DEFAULT NULL,
merged_into_id bigint(20) unsigned DEFAULT NULL,
reopen_count smallint(5) unsigned NOT NULL DEFAULT 0,
first_response_at datetime DEFAULT NULL,
first_response_due_at datetime DEFAULT NULL,
resolution_due_at datetime DEFAULT NULL,
sla_paused_at datetime DEFAULT NULL,
sla_paused_seconds int(10) unsigned NOT NULL DEFAULT 0,
sla_first_response_breached tinyint(1) NOT NULL DEFAULT 0,
sla_resolution_breached tinyint(1) NOT NULL DEFAULT 0,
sla_warned_at datetime DEFAULT NULL,
last_customer_reply_at datetime DEFAULT NULL,
last_agent_reply_at datetime DEFAULT NULL,
resolved_at datetime DEFAULT NULL,
closed_at datetime DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
last_activity_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY ticket_number (ticket_number),
UNIQUE KEY idempotency_key (idempotency_key),
KEY status_activity (status,last_activity_at),
KEY status_updated (status,updated_at),
KEY resolved_at (resolved_at),
KEY owner_status (owner_id,status),
KEY team_status (team_id,status),
KEY contact_id (contact_id),
KEY requester_email (requester_email),
KEY category_id (category_id),
KEY first_response_due_at (first_response_due_at),
KEY resolution_due_at (resolution_due_at)",

			'ticket_replies'            => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ticket_id bigint(20) unsigned NOT NULL,
author_type varchar(10) NOT NULL,
author_id bigint(20) unsigned DEFAULT NULL,
visibility varchar(10) NOT NULL DEFAULT 'public',
kind varchar(20) NOT NULL DEFAULT 'text',
body longtext DEFAULT NULL,
event_type varchar(40) NOT NULL DEFAULT '',
event_data longtext DEFAULT NULL,
client_ref varchar(64) DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY ticket_client_ref (ticket_id,client_ref),
KEY ticket_id (ticket_id,id),
KEY ticket_visibility (ticket_id,visibility,id)",

			'ticket_access_tokens'      => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
contact_id bigint(20) unsigned NOT NULL,
ticket_id bigint(20) unsigned DEFAULT NULL,
purpose varchar(20) NOT NULL DEFAULT 'ticket',
scope_email varchar(190) NOT NULL DEFAULT '',
token_hash char(64) NOT NULL,
max_uses smallint(5) unsigned NOT NULL DEFAULT 0,
use_count int(10) unsigned NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
expires_at datetime NOT NULL,
last_used_at datetime DEFAULT NULL,
revoked_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY token_hash (token_hash),
KEY ticket_id (ticket_id),
KEY contact_id (contact_id),
KEY scope_email (scope_email),
KEY expires_at (expires_at)",

			'ticket_followers'          => '
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ticket_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY ticket_user (ticket_id,user_id),
KEY user_id (user_id)',

			'ticket_categories'         => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(120) NOT NULL,
slug varchar(140) NOT NULL,
description text DEFAULT NULL,
default_team_id bigint(20) unsigned DEFAULT NULL,
default_priority varchar(10) NOT NULL DEFAULT '',
sla_overrides longtext DEFAULT NULL,
status varchar(20) NOT NULL DEFAULT 'active',
sort_order int(11) NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug),
KEY status_sort (status,sort_order)",

			'ticket_forms'              => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(120) NOT NULL,
slug varchar(140) NOT NULL,
fields longtext NOT NULL,
is_default tinyint(1) NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug)",

			'conversation_ticket_links' => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
conversation_id bigint(20) unsigned NOT NULL,
ticket_id bigint(20) unsigned NOT NULL,
link_type varchar(20) NOT NULL DEFAULT 'linked',
created_by bigint(20) unsigned DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY conversation_ticket (conversation_id,ticket_id),
KEY ticket_id (ticket_id)",

			'attachments'               => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL,
message_id bigint(20) unsigned DEFAULT NULL,
uploader_type varchar(10) NOT NULL,
uploader_id bigint(20) unsigned DEFAULT NULL,
original_name varchar(255) NOT NULL DEFAULT '',
stored_name varchar(100) NOT NULL,
mime_type varchar(100) NOT NULL DEFAULT '',
size_bytes bigint(20) unsigned NOT NULL DEFAULT 0,
sha256 char(64) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
deleted_at datetime DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY stored_name (stored_name),
KEY object (object_type,object_id),
KEY message_id (message_id)",

			'teams'                     => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(120) NOT NULL,
slug varchar(140) NOT NULL,
description text DEFAULT NULL,
routing_mode varchar(20) NOT NULL DEFAULT 'manual',
rr_pointer bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(20) NOT NULL DEFAULT 'active',
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug)",

			'team_members'              => '
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
team_id bigint(20) unsigned NOT NULL,
user_id bigint(20) unsigned NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY team_user (team_id,user_id),
KEY user_id (user_id)',

			'agents'                    => "
user_id bigint(20) unsigned NOT NULL,
display_name varchar(120) NOT NULL DEFAULT '',
role_preset varchar(20) NOT NULL DEFAULT 'agent',
cap_overrides longtext DEFAULT NULL,
is_active tinyint(1) NOT NULL DEFAULT 1,
presence varchar(10) NOT NULL DEFAULT 'offline',
presence_set_at datetime DEFAULT NULL,
last_heartbeat_at datetime DEFAULT NULL,
away_until datetime DEFAULT NULL,
max_chats smallint(5) unsigned NOT NULL DEFAULT 5,
max_tickets smallint(5) unsigned NOT NULL DEFAULT 0,
notification_prefs longtext DEFAULT NULL,
schedule longtext DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (user_id),
KEY availability (is_active,presence,last_heartbeat_at)",

			'canned_replies'            => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
title varchar(190) NOT NULL,
shortcut varchar(60) NOT NULL DEFAULT '',
body longtext NOT NULL,
category varchar(80) NOT NULL DEFAULT '',
scope varchar(10) NOT NULL DEFAULT 'global',
owner_id bigint(20) unsigned DEFAULT NULL,
team_id bigint(20) unsigned DEFAULT NULL,
usage_count int(10) unsigned NOT NULL DEFAULT 0,
created_by bigint(20) unsigned DEFAULT NULL,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY shortcut (shortcut),
KEY scope_owner (scope,owner_id)",

			'tags'                      => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
name varchar(80) NOT NULL,
slug varchar(100) NOT NULL,
color varchar(7) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY slug (slug)",

			'tag_links'                 => '
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
tag_id bigint(20) unsigned NOT NULL,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
UNIQUE KEY tag_object (tag_id,object_type,object_id),
KEY object (object_type,object_id)',

			'audit_log'                 => '
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
object_type varchar(20) NOT NULL,
object_id bigint(20) unsigned NOT NULL,
actor_type varchar(10) NOT NULL,
actor_id bigint(20) unsigned DEFAULT NULL,
action varchar(50) NOT NULL,
old_value text DEFAULT NULL,
new_value text DEFAULT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY object (object_type,object_id,id),
KEY action_created (action,created_at)',

			'rate_limits'               => '
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
rl_key char(64) NOT NULL,
window_start int(10) unsigned NOT NULL,
hits int(10) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (id),
UNIQUE KEY key_window (rl_key,window_start),
KEY window_start (window_start)',

			'mail_log'                  => "
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
context varchar(40) NOT NULL,
object_type varchar(20) NOT NULL DEFAULT '',
object_id bigint(20) unsigned DEFAULT NULL,
recipient_hash char(64) NOT NULL DEFAULT '',
status varchar(10) NOT NULL,
error_code varchar(60) NOT NULL DEFAULT '',
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY object (object_type,object_id),
KEY created_at (created_at)",
		);
	}

	/**
	 * Creates or updates every table. Never drops columns or data.
	 *
	 * @return string[] dbDelta change messages.
	 */
	public static function install(): array {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$changes = array();
		foreach ( self::definitions() as $short => $body ) {
			$sql     = 'CREATE TABLE ' . self::table( $short ) . ' (' . trim( $body ) . "\n) {$charset};";
			$changes = array_merge( $changes, dbDelta( $sql ) );
		}
		return $changes;
	}

	/**
	 * Column names declared for a table, parsed from its definition.
	 *
	 * @return string[]
	 */
	public static function expected_columns( string $short ): array {
		$defs = self::definitions();
		if ( ! isset( $defs[ $short ] ) ) {
			return array();
		}
		$columns = array();
		foreach ( preg_split( '/\R/', trim( $defs[ $short ] ) ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || preg_match( '/^(PRIMARY|UNIQUE|KEY)\b/', $line ) ) {
				continue;
			}
			$columns[] = strtok( $line, ' ' );
		}
		return $columns;
	}

	/**
	 * Health report for the status screen.
	 *
	 * @return array<string,array{table:string,exists:bool,missing:string[],rows:int|null}>
	 */
	public static function health(): array {
		global $wpdb;
		$report = array();
		foreach ( array_keys( self::definitions() ) as $short ) {
			$table  = self::table( $short );
			$exists = $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			$entry  = array(
				'table'   => $table,
				'exists'  => $exists,
				'missing' => array(),
				'rows'    => null,
			);
			if ( $exists ) {
				$actual           = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
				$entry['missing'] = array_values( array_diff( self::expected_columns( $short ), $actual ) );
				$status           = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ) );
				$entry['rows']    = $status ? (int) $status->Rows : null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			}
			$report[ $short ] = $entry;
		}
		return $report;
	}

	public static function is_healthy(): bool {
		foreach ( self::health() as $entry ) {
			if ( ! $entry['exists'] || $entry['missing'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Drops every plugin table. Only called by the explicit uninstall option.
	 */
	public static function drop_all(): void {
		global $wpdb;
		foreach ( array_keys( self::definitions() ) as $short ) {
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table( $short ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}
}
