<?php
/**
 * Schema-validated settings stored in one non-autoloaded option.
 *
 * Every key has a type and bounds; update() rejects unknown keys and clamps
 * values, so later milestones only need to extend schema().
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Support;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'softtara_slcs_settings';

	/** @var array<string,mixed>|null */
	private static ?array $cache = null;

	/**
	 * @return array<string,array<string,mixed>>
	 */
	public static function schema(): array {
		return array(
			'delete_data_on_uninstall'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			'visitor_session_days'         => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 1,
				'max'     => 365,
			),
			'ticket_number_prefix'         => array(
				'type'    => 'prefix',
				'default' => 'ST',
			),
			'ticket_link_days'             => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 1,
				'max'     => 365,
			),
			'portal_link_minutes'          => array(
				'type'    => 'int',
				'default' => 60,
				'min'     => 5,
				'max'     => 1440,
			),
			'store_ip_address'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Live chat engine (Milestone 2).
			'chat_enabled'                 => array(
				'type'    => 'bool',
				'default' => true,
			),
			'chat_routing'                 => array(
				'type'    => 'enum',
				'default' => 'least_active',
				'choices' => array( 'least_active', 'round_robin', 'manual' ),
			),
			'chat_one_open_per_visitor'    => array(
				'type'    => 'bool',
				'default' => true,
			),
			'chat_reply_claims_unassigned' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'chat_max_message_length'      => array(
				'type'    => 'int',
				'default' => 2000,
				'min'     => 200,
				'max'     => 10000,
			),
			'chat_autoclose_days'          => array(
				'type'    => 'int',
				'default' => 7,
				'min'     => 0,
				'max'     => 90,
			),
			'chat_logged_in_resume'        => array(
				'type'    => 'bool',
				'default' => true,
			),
			'prechat_name_required'        => array(
				'type'    => 'bool',
				'default' => true,
			),
			'prechat_email_required'       => array(
				'type'    => 'bool',
				'default' => true,
			),
			'offline_notify_emails'        => array(
				'type'    => 'emails',
				'default' => '',
			),
			'agent_heartbeat_ttl'          => array(
				'type'    => 'int',
				'default' => 90,
				'min'     => 45,
				'max'     => 600,
			),
			// Tickets (Milestone 2B).
			'tickets_enabled'              => array(
				'type'    => 'bool',
				'default' => true,
			),
			'ticket_routing'               => array(
				'type'    => 'enum',
				'default' => 'manual',
				'choices' => array( 'least_active', 'round_robin', 'manual' ),
			),
			'ticket_status_after_reply'    => array(
				'type'    => 'enum',
				'default' => 'waiting_customer',
				'choices' => array( 'waiting_customer', 'unchanged' ),
			),
			'ticket_reopen_days'           => array(
				'type'    => 'int',
				'default' => 7,
				'min'     => 0,
				'max'     => 365,
			),
			'ticket_default_priority'      => array(
				'type'    => 'enum',
				'default' => 'normal',
				'choices' => array( 'low', 'normal', 'high', 'urgent' ),
			),
			'ticket_max_length'            => array(
				'type'    => 'int',
				'default' => 10000,
				'min'     => 500,
				'max'     => 50000,
			),
			'ticket_notify_emails'         => array(
				'type'    => 'emails',
				'default' => '',
			),
			'ticket_notify_status_change'  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'portal_page_id'               => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => PHP_INT_MAX,
			),
			// SLA and business hours.
			'sla_enabled'                  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'sla_targets'                  => array(
				'type'    => 'sla_targets',
				'default' => array(
					'urgent' => array(
						'first_response' => 60,
						'resolution'     => 480,
					),
					'high'   => array(
						'first_response' => 240,
						'resolution'     => 1440,
					),
					'normal' => array(
						'first_response' => 480,
						'resolution'     => 2880,
					),
					'low'    => array(
						'first_response' => 1440,
						'resolution'     => 7200,
					),
				),
			),
			'sla_warning_minutes'          => array(
				'type'    => 'int',
				'default' => 60,
				'min'     => 5,
				'max'     => 1440,
			),
			'business_hours_enabled'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'business_hours'               => array(
				'type'    => 'business_hours',
				'default' => array(
					'mon' => array( array( '09:00', '17:00' ) ),
					'tue' => array( array( '09:00', '17:00' ) ),
					'wed' => array( array( '09:00', '17:00' ) ),
					'thu' => array( array( '09:00', '17:00' ) ),
					'fri' => array( array( '09:00', '17:00' ) ),
					'sat' => array(),
					'sun' => array(),
				),
			),
			'business_holidays'            => array(
				'type'    => 'dates',
				'default' => array(),
			),
			// Attachments.
			'attachments_enabled'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			'attachment_max_mb'            => array(
				'type'    => 'int',
				'default' => 5,
				'min'     => 1,
				'max'     => 50,
			),
			'attachment_types'             => array(
				'type'    => 'filetypes',
				'default' => 'jpg,jpeg,png,gif,webp,pdf,txt,doc,docx',
			),
			// Visitor widget and support pages (Milestone 3).
			'widget_enabled'               => array(
				'type'    => 'bool',
				'default' => true,
			),
			'widget_display'               => array(
				'type'    => 'enum',
				'default' => 'everywhere',
				'choices' => array( 'everywhere', 'selected', 'shortcode' ),
			),
			'widget_position'              => array(
				'type'    => 'enum',
				'default' => 'right',
				'choices' => array( 'right', 'left' ),
			),
			'widget_accent'                => array(
				'type'    => 'color',
				'default' => '#1e4d3b',
			),
			'widget_title'                 => array(
				'type'    => 'text',
				'default' => '',
				'max'     => 60,
			),
			'widget_greeting'              => array(
				'type'    => 'text',
				'default' => '',
				'max'     => 300,
			),
			'widget_offline_message'       => array(
				'type'    => 'text',
				'default' => '',
				'max'     => 300,
			),
			'widget_hide_mobile'           => array(
				'type'    => 'bool',
				'default' => false,
			),
			'ticket_form_page_id'          => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => PHP_INT_MAX,
			),
			// Privacy (Milestone 5).
			'privacy_consent'              => array(
				'type'    => 'enum',
				'default' => 'off',
				'choices' => array( 'off', 'notice', 'checkbox' ),
			),
			'privacy_consent_text'         => array(
				'type'    => 'text',
				'default' => '',
				'max'     => 300,
			),
			'retention_chats_days'         => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 3650,
			),
			'retention_tickets_days'       => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 3650,
			),
			'retention_spam_days'          => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 0,
				'max'     => 3650,
			),
			// Milestone 6: remaining options from the build brief.
			'widget_post_types'            => array(
				'type'    => 'post_types',
				'default' => array( 'page', 'post' ),
			),
			'widget_exclude_ids'           => array(
				'type'    => 'id_list',
				'default' => array(),
			),
			'widget_offset_x'              => array(
				'type'    => 'int',
				'default' => 20,
				'min'     => 0,
				'max'     => 200,
			),
			'widget_offset_y'              => array(
				'type'    => 'int',
				'default' => 20,
				'min'     => 0,
				'max'     => 200,
			),
			'widget_heading'               => array(
				'type'    => 'text',
				'default' => '',
				'max'     => 80,
			),
			'widget_brand'                 => array(
				'type'    => 'text',
				'default' => '',
				'max'     => 60,
			),
			'widget_sound'                 => array(
				'type'    => 'bool',
				'default' => false,
			),
			'agent_sound'                  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'chat_transcripts'             => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tickets_require_login'        => array(
				'type'    => 'bool',
				'default' => false,
			),
			'poll_interval'                => array(
				'type'    => 'int',
				'default' => 3,
				'min'     => 2,
				'max'     => 15,
			),
		);
	}

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array_map( static fn( array $def ) => $def['default'], self::schema() );
	}

	/** @return array<string,mixed> */
	public static function all(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $stored ) ? array_intersect_key( $stored, self::schema() ) : array() );
		}
		return self::$cache;
	}

	public static function get( string $key ): mixed {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Validates and saves a partial update. Unknown keys are ignored.
	 *
	 * @param array<string,mixed> $values Raw values.
	 * @return array<string,mixed> The full saved settings.
	 */
	public static function update( array $values, ?array &$adjusted = null ): array {
		$schema   = self::schema();
		$merged   = self::all();
		$adjusted = array();
		foreach ( $values as $key => $raw ) {
			if ( isset( $schema[ $key ] ) ) {
				$merged[ $key ] = self::sanitize( $schema[ $key ], $raw );
				if ( ! self::same_value( $raw, $merged[ $key ] ) ) {
					$adjusted[] = $key;
				}
			}
		}
		update_option( self::OPTION, $merged, false );
		self::$cache = $merged;
		return $merged;
	}

	/** Loose comparison of submitted vs saved, to tell people when a value was corrected. */
	private static function same_value( mixed $raw, mixed $saved ): bool {
		if ( is_bool( $saved ) ) {
			return in_array( $raw, array( true, false, 1, 0, '1', '0', 'true', 'false', 'yes', 'no', 'on', 'off', '' ), true ) && in_array( $raw, array( true, 1, '1', 'true', 'yes', 'on' ), true ) === $saved;
		}
		if ( is_int( $saved ) ) {
			return is_numeric( $raw ) && (int) $raw === $saved;
		}
		if ( is_array( $saved ) ) {
			if ( is_array( $raw ) && array_values( $saved ) === $saved ) { // A plain list, as array_is_list() would say.
				$a = array_map( 'strval', $raw );
				$b = array_map( 'strval', $saved );
				sort( $a );
				sort( $b );
				return $a === $b;
			}
			return wp_json_encode( $raw ) === wp_json_encode( $saved );
		}
		return trim( (string) ( is_scalar( $raw ) ? $raw : '' ) ) === (string) $saved || strtolower( trim( (string) ( is_scalar( $raw ) ? $raw : '' ) ) ) === strtolower( (string) $saved );
	}

	public static function ensure_defaults(): void {
		if ( false === get_option( self::OPTION, false ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		}
		self::$cache = null;
	}

	public static function flush_cache(): void {
		self::$cache = null;
	}

	/** Validates one value against its setting's rules (used by the widget preview). */
	public static function sanitize_value( string $key, mixed $raw ): mixed {
		$schema = self::schema();
		return isset( $schema[ $key ] ) ? self::sanitize( $schema[ $key ], $raw ) : null;
	}

	/**
	 * @param array<string,mixed> $def Schema entry.
	 */
	private static function sanitize( array $def, mixed $raw ): mixed {
		switch ( $def['type'] ) {
			case 'post_types':
				$public = array_keys( get_post_types( array( 'public' => true ) ) );
				$list   = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
				$list   = array_values( array_intersect( array_unique( array_map( 'sanitize_key', $list ) ), $public ) );
				return $list;
			case 'id_list':
				$list = is_array( $raw ) ? $raw : preg_split( '/[\s,]+/', (string) $raw );
				// Only whole positive numbers: absint() would turn "-3" into page 3.
				$ids = array();
				foreach ( (array) $list as $item ) {
					$item = trim( (string) $item );
					if ( preg_match( '/^[1-9]\d{0,18}$/', $item ) ) {
						$ids[] = (int) $item;
					}
				}
				$ids = array_values( array_unique( $ids ) );
				sort( $ids );
				return array_slice( $ids, 0, 500 );
			case 'bool':
				return in_array( $raw, array( true, 1, '1', 'true', 'yes', 'on' ), true );
			case 'int':
				$int = is_numeric( $raw ) ? (int) $raw : $def['default'];
				return max( $def['min'], min( $def['max'], $int ) );
			case 'prefix':
				$clean = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $raw ) );
				return '' === $clean ? $def['default'] : substr( $clean, 0, 6 );
			case 'enum':
				return in_array( $raw, $def['choices'], true ) ? $raw : $def['default'];
			case 'sla_targets':
				$out = $def['default'];
				foreach ( array_keys( $out ) as $priority ) {
					foreach ( array( 'first_response', 'resolution' ) as $kind ) {
						if ( isset( $raw[ $priority ][ $kind ] ) && is_numeric( $raw[ $priority ][ $kind ] ) ) {
							$out[ $priority ][ $kind ] = max( 5, min( 525600, (int) $raw[ $priority ][ $kind ] ) );
						}
					}
				}
				return $out;
			case 'business_hours':
				$out = array();
				foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $day ) {
					$out[ $day ] = array();
					foreach ( array_slice( (array) ( $raw[ $day ] ?? array() ), 0, 4 ) as $range ) {
						if ( is_array( $range ) && 2 === count( $range ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $range[0] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$|^24:00$/', (string) $range[1] ) && $range[0] < $range[1] ) {
							$out[ $day ][] = array( (string) $range[0], (string) $range[1] );
						}
					}
				}
				return $out;
			case 'dates':
				$dates = array_filter( (array) $raw, static fn( $d ) => is_string( $d ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && checkdate( (int) substr( $d, 5, 2 ), (int) substr( $d, 8, 2 ), (int) substr( $d, 0, 4 ) ) );
				$dates = array_values( array_unique( $dates ) );
				sort( $dates );
				return array_slice( $dates, 0, 200 );
			case 'filetypes':
				$blocked = array( 'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'js', 'mjs', 'html', 'htm', 'xhtml', 'svg', 'svgz', 'xml', 'exe', 'sh', 'bat', 'cmd', 'com', 'msi', 'jar', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'htaccess', 'swf', 'php8', 'phps', 'inc', 'shtml', 'cjs', 'bash', 'rb', 'dll', 'vbs', 'ps1', 'bin', 'zip', 'rar', '7z', 'gz', 'tgz', 'tar', 'bz2', 'xz', 'docm', 'xlsm', 'dotm', 'xltm', 'odt', 'ods', 'mp4' );
				$types   = array_filter( array_map( static fn( $t ) => strtolower( preg_replace( '/[^a-z0-9]/i', '', $t ) ), explode( ',', (string) $raw ) ) );
				$types   = array_values( array_diff( array_unique( $types ), $blocked ) );
				return $types ? implode( ',', $types ) : $def['default'];
			case 'color':
				$color = sanitize_hex_color( is_string( $raw ) ? trim( $raw ) : '' );
				return $color ? strtolower( $color ) : $def['default'];
			case 'text':
				$text = sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
				return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $def['max'], 'UTF-8' ) : substr( $text, 0, $def['max'] );
			case 'emails':
				$list = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', (string) $raw ) ) );
				$list = array_filter( array_map( 'sanitize_email', $list ), 'is_email' );
				return implode( ', ', array_slice( array_unique( $list ), 0, 20 ) );
			default:
				return sanitize_text_field( (string) $raw );
		}
	}
}
