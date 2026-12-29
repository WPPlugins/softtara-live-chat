<?php
/**
 * Public ticket form definitions and server-side validation of submissions.
 *
 * Field types are a fixed safe set; no HTML or executable field types exist.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketForms {

	public const TYPES      = array( 'text', 'email', 'textarea', 'select', 'radio', 'checkbox', 'category', 'priority' );
	public const CORE_KEYS  = array( 'name', 'email', 'subject', 'description', 'category', 'priority' );
	public const MAX_FIELDS = 30;

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'ticket_forms' ), $id ) );
		return $row ? $row : null;
	}

	public static function default_form(): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE is_default = 1 AND status = 'active' ORDER BY id ASC LIMIT 1", Schema::table( 'ticket_forms' ) ) );
		return $row ? $row : null;
	}

	/** @return array<int,array<string,mixed>> */
	public static function fields( object $form ): array {
		$fields = json_decode( (string) $form->fields, true );
		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * Replaces a form's fields after validating them.
	 *
	 * @param array<int,mixed> $fields Submitted field definitions; anything that is not a valid field array is rejected.
	 * @return true|\WP_Error
	 */
	public static function update_fields( int $form_id, array $fields ) {
		global $wpdb;
		$form = self::find( $form_id );
		if ( ! $form ) {
			return new \WP_Error( 'not_found', __( 'That form no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		if ( count( $fields ) > self::MAX_FIELDS ) {
			/* translators: %d: maximum number of fields */
			return new \WP_Error( 'too_many_fields', sprintf( __( 'A form can have up to %d fields.', 'softtara-live-chat' ), self::MAX_FIELDS ), array( 'status' => 400 ) );
		}
		$clean = array();
		$seen  = array();
		foreach ( array_values( $fields ) as $field ) {
			$key  = is_array( $field ) ? (string) ( $field['key'] ?? '' ) : '';
			$type = is_array( $field ) ? (string) ( $field['type'] ?? '' ) : '';
			if ( ! preg_match( '/^[a-z][a-z0-9_]{1,39}$/', $key ) || isset( $seen[ $key ] ) ) {
				return new \WP_Error( 'invalid_field_key', __( 'Each field needs a unique key of lowercase letters, numbers and underscores.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			if ( ! in_array( $type, self::TYPES, true ) ) {
				return new \WP_Error( 'invalid_field_type', __( 'That field type is not supported.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$core = self::core_type( $key );
			if ( $core && $core !== $type ) {
				return new \WP_Error( 'invalid_core_field', __( 'Built-in fields keep their type.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			if ( ! $core && in_array( $type, array( 'category', 'priority' ), true ) ) {
				return new \WP_Error( 'invalid_field_type', __( 'That field type is not supported.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$options = array();
			if ( in_array( $type, array( 'select', 'radio', 'checkbox' ), true ) ) {
				foreach ( array_slice( (array) ( $field['options'] ?? array() ), 0, 50 ) as $option ) {
					$option = Text::clean_line( $option, 100 );
					if ( '' !== $option ) {
						$options[] = $option;
					}
				}
				$options = array_values( array_unique( $options ) );
				if ( in_array( $type, array( 'select', 'radio' ), true ) && ! $options ) {
					return new \WP_Error( 'options_required', __( 'Choice fields need at least one option.', 'softtara-live-chat' ), array( 'status' => 400 ) );
				}
			}
			$required = ! empty( $field['required'] );
			$visible  = ! array_key_exists( 'visible', $field ) || ! empty( $field['visible'] );
			// The model needs these fields from the customer.
			if ( in_array( $key, array( 'name', 'email', 'subject', 'description' ), true ) ) {
				$required = true;
				$visible  = true;
			}
			$seen[ $key ] = true;
			$clean[]      = array(
				'key'      => $key,
				'type'     => $type,
				'label'    => Text::clean_line( $field['label'] ?? '', 120 ),
				'help'     => Text::clean_line( $field['help'] ?? '', 300 ),
				'required' => $required && $visible,
				'visible'  => $visible,
				'locked'   => (bool) $core,
				'options'  => $options,
			);
		}
		foreach ( self::CORE_KEYS as $key ) {
			if ( ! isset( $seen[ $key ] ) ) {
				return new \WP_Error( 'missing_core_field', __( 'Built-in fields cannot be removed; hide optional ones instead.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
		}
		$wpdb->update(
			Schema::table( 'ticket_forms' ),
			array(
				'fields'     => wp_json_encode( $clean ),
				'updated_at' => Clock::now(),
			),
			array( 'id' => $form_id )
		);
		return true;
	}

	/**
	 * Validates a submission against a form.
	 *
	 * @param array<string,mixed> $input Raw submitted values keyed by field key.
	 * @return array{values:array<string,mixed>,custom:array<string,array{label:string,value:mixed}>,errors:array<string,string>}
	 */
	public static function validate( object $form, array $input ): array {
		$values = array(
			'name'        => '',
			'email'       => '',
			'subject'     => '',
			'description' => '',
			'category_id' => null,
			'priority'    => null,
		);
		$custom = array();
		$errors = array();
		$max    = (int) Settings::get( 'ticket_max_length' );

		foreach ( self::fields( $form ) as $field ) {
			if ( empty( $field['visible'] ) ) {
				continue;
			}
			$key   = $field['key'];
			$raw   = $input[ $key ] ?? null;
			$label = '' !== $field['label'] ? $field['label'] : $key;
			$empty = null === $raw || '' === $raw || array() === $raw || ( is_string( $raw ) && '' === trim( $raw ) );

			if ( $empty ) {
				if ( ! empty( $field['required'] ) ) {
					/* translators: %s: field label */
					$errors[ $key ] = sprintf( __( '%s is required.', 'softtara-live-chat' ), $label );
				}
				continue;
			}

			switch ( $field['type'] ) {
				case 'email':
					$value = Contacts::normalize_email( is_string( $raw ) ? $raw : '' );
					if ( '' === $value ) {
						$errors[ $key ] = __( 'Enter a valid email address.', 'softtara-live-chat' );
						continue 2;
					}
					break;
				case 'textarea':
					$value = Text::clean_body( is_string( $raw ) ? $raw : '' );
					$limit = 'description' === $key ? $max : 5000;
					if ( null === $value ) {
						/* translators: %s: field label */
						$errors[ $key ] = sprintf( __( '%s is required.', 'softtara-live-chat' ), $label );
						continue 2;
					}
					if ( Text::length( $value ) > $limit ) {
						/* translators: %d: maximum characters */
						$errors[ $key ] = sprintf( __( 'Keep this under %d characters.', 'softtara-live-chat' ), $limit );
						continue 2;
					}
					break;
				case 'select':
				case 'radio':
					$value = is_string( $raw ) ? $raw : '';
					if ( ! in_array( $value, $field['options'], true ) ) {
						$errors[ $key ] = __( 'Choose one of the options.', 'softtara-live-chat' );
						continue 2;
					}
					break;
				case 'checkbox':
					if ( $field['options'] ) {
						$value = array_values( array_intersect( $field['options'], array_map( 'strval', (array) $raw ) ) );
						if ( ! $value && ! empty( $field['required'] ) ) {
							$errors[ $key ] = __( 'Choose at least one option.', 'softtara-live-chat' );
							continue 2;
						}
					} else {
						$value = in_array( $raw, array( true, 1, '1', 'true', 'on', 'yes' ), true );
						if ( ! $value && ! empty( $field['required'] ) ) {
							/* translators: %s: field label */
							$errors[ $key ] = sprintf( __( '%s is required.', 'softtara-live-chat' ), $label );
							continue 2;
						}
					}
					break;
				case 'category':
					$value = (int) $raw;
					if ( ! TicketCategories::is_active( $value ) ) {
						$errors[ $key ] = __( 'Choose one of the topics.', 'softtara-live-chat' );
						continue 2;
					}
					break;
				case 'priority':
					$value = is_string( $raw ) ? $raw : '';
					if ( ! in_array( $value, Tickets::PRIORITIES, true ) ) {
						$errors[ $key ] = __( 'Choose one of the options.', 'softtara-live-chat' );
						continue 2;
					}
					break;
				default:
					$value = Text::clean_line( $raw, 'subject' === $key ? 255 : ( 'name' === $key ? 120 : 255 ) );
					if ( '' === $value ) {
						/* translators: %s: field label */
						$errors[ $key ] = sprintf( __( '%s is required.', 'softtara-live-chat' ), $label );
						continue 2;
					}
			}

			if ( 'category' === $key ) {
				$values['category_id'] = $value;
			} elseif ( in_array( $key, self::CORE_KEYS, true ) ) {
				$values[ $key ] = $value;
			} else {
				$custom[ $key ] = array(
					'label' => $label,
					'value' => $value,
				);
			}
		}
		return array(
			'values' => $values,
			'custom' => $custom,
			'errors' => $errors,
		);
	}

	/**
	 * The definition shown to customers: visible fields, with active
	 * categories as options for the category field.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function public_definition( object $form ): array {
		$out = array();
		foreach ( self::fields( $form ) as $field ) {
			if ( empty( $field['visible'] ) ) {
				continue;
			}
			$item = array(
				'key'      => $field['key'],
				'type'     => $field['type'],
				'label'    => $field['label'],
				'help'     => $field['help'],
				'required' => (bool) $field['required'],
				'options'  => $field['options'] ?? array(),
			);
			if ( 'category' === $field['type'] ) {
				$item['options'] = array_map(
					static fn( $c ) => array(
						'value' => (int) $c->id,
						'label' => $c->name,
					),
					TicketCategories::all()
				);
				if ( ! $item['options'] ) {
					continue; // No categories: nothing to choose.
				}
			}
			if ( 'priority' === $field['type'] ) {
				$item['options'] = array_map(
					static fn( $p ) => array(
						'value' => $p,
						'label' => Tickets::priority_label( $p ),
					),
					Tickets::PRIORITIES
				);
			}
			$out[] = $item;
		}
		return $out;
	}

	private static function core_type( string $key ): ?string {
		return array(
			'name'        => 'text',
			'email'       => 'email',
			'subject'     => 'text',
			'description' => 'textarea',
			'category'    => 'category',
			'priority'    => 'priority',
		)[ $key ] ?? null;
	}
}
