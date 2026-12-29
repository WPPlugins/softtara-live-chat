<?php
/**
 * Ticket categories with routing and SLA defaults.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketCategories {

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'ticket_categories' ), $id ) );
		return $row ? $row : null;
	}

	/** @return object[] */
	public static function all( bool $include_archived = false ): array {
		global $wpdb;
		$table = Schema::table( 'ticket_categories' );
		return $include_archived
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY sort_order ASC, name ASC', $table ) )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE status = %s ORDER BY sort_order ASC, name ASC', $table, 'active' ) );
	}

	public static function is_active( int $id ): bool {
		$category = self::find( $id );
		return $category && 'active' === $category->status;
	}

	/**
	 * @param array<string,mixed> $data name, description, default_team_id, default_priority, sla_overrides, sort_order.
	 * @return int|\WP_Error
	 */
	public static function create( array $data ) {
		global $wpdb;
		$fields = self::clean( $data, true );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		$now  = Clock::now();
		$base = sanitize_title( $fields['name'] );
		$slug = '' === $base ? 'category' : $base;
		$n    = 2;
		while ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', Schema::table( 'ticket_categories' ), $slug ) ) ) {
			$slug = $base . '-' . $n;
			++$n;
		}
		$wpdb->insert(
			Schema::table( 'ticket_categories' ),
			$fields + array(
				'slug'       => $slug,
				'status'     => 'active',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** @return true|\WP_Error */
	public static function update( int $id, array $data ) {
		global $wpdb;
		if ( ! self::find( $id ) ) {
			return new \WP_Error( 'not_found', __( 'That category no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$fields = self::clean( $data, false );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( isset( $data['status'] ) ) {
			if ( ! in_array( $data['status'], array( 'active', 'archived' ), true ) ) {
				return new \WP_Error( 'invalid_status', __( 'Choose active or archived.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['status'] = $data['status'];
		}
		$fields['updated_at'] = Clock::now();
		$wpdb->update( Schema::table( 'ticket_categories' ), $fields, array( 'id' => $id ) );
		return true;
	}

	/**
	 * Deletes a category; its tickets move to $reassign_to or become uncategorised.
	 *
	 * @return true|\WP_Error
	 */
	public static function delete( int $id, ?int $reassign_to = null ) {
		global $wpdb;
		if ( ! self::find( $id ) ) {
			return new \WP_Error( 'not_found', __( 'That category no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		if ( $reassign_to && ( $reassign_to === $id || ! self::find( $reassign_to ) ) ) {
			return new \WP_Error( 'invalid_target', __( 'Choose a different, existing category to move tickets to.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$table = Schema::table( 'tickets' );
		if ( $reassign_to ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET category_id = %d WHERE category_id = %d', $table, $reassign_to, $id ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET category_id = NULL WHERE category_id = %d', $table, $id ) );
		}
		$wpdb->delete( Schema::table( 'ticket_categories' ), array( 'id' => $id ) );
		return true;
	}

	/**
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function clean( array $data, bool $creating ) {
		$fields = array();
		if ( $creating || isset( $data['name'] ) ) {
			$name = Text::clean_line( $data['name'] ?? '', 120 );
			if ( '' === $name ) {
				return new \WP_Error( 'invalid_name', __( 'Give the category a name.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['name'] = $name;
		}
		if ( isset( $data['description'] ) ) {
			$fields['description'] = sanitize_textarea_field( (string) $data['description'] );
		}
		if ( array_key_exists( 'default_team_id', $data ) ) {
			$team = $data['default_team_id'] ? (int) $data['default_team_id'] : null;
			if ( $team && ! Teams::find( $team ) ) {
				return new \WP_Error( 'invalid_team', __( 'Choose an existing team.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['default_team_id'] = $team;
		}
		if ( isset( $data['default_priority'] ) ) {
			if ( '' !== $data['default_priority'] && ! in_array( $data['default_priority'], Tickets::PRIORITIES, true ) ) {
				return new \WP_Error( 'invalid_priority', __( 'Choose a valid priority.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
			$fields['default_priority'] = (string) $data['default_priority'];
		}
		if ( array_key_exists( 'sla_overrides', $data ) ) {
			$clean = array();
			foreach ( (array) $data['sla_overrides'] as $priority => $targets ) {
				if ( ! in_array( $priority, Tickets::PRIORITIES, true ) || ! is_array( $targets ) ) {
					continue;
				}
				foreach ( array( 'first_response', 'resolution' ) as $kind ) {
					if ( isset( $targets[ $kind ] ) && (int) $targets[ $kind ] > 0 ) {
						$clean[ $priority ][ $kind ] = min( 525600, (int) $targets[ $kind ] );
					}
				}
			}
			$fields['sla_overrides'] = $clean ? wp_json_encode( $clean ) : null;
		}
		if ( isset( $data['sort_order'] ) ) {
			$fields['sort_order'] = (int) $data['sort_order'];
		}
		return $fields;
	}
}
