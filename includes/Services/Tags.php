<?php
/**
 * Tags shared by conversations, tickets and contacts.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Tags {

	public const OBJECT_TYPES = array( 'conversation', 'ticket', 'contact' );

	public static function ensure( string $name ): ?int {
		global $wpdb;
		$name = Text::clean_line( $name, 80 );
		$slug = sanitize_title( $name );
		if ( '' === $name || '' === $slug ) {
			return null;
		}
		$table = Schema::table( 'tags' );
		$id    = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $table, $slug ) );
		if ( $id ) {
			return (int) $id;
		}
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (name, slug, created_at) VALUES (%s, %s, %s)', $table, $name, $slug, Clock::now() ) );
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE slug = %s', $table, $slug ) );
	}

	/**
	 * @param string[] $add    Tag names to add.
	 * @param string[] $remove Tag names to remove.
	 * @return string[] Tags now on the object.
	 */
	public static function apply( string $object_type, int $object_id, array $add, array $remove ): array {
		global $wpdb;
		if ( ! in_array( $object_type, self::OBJECT_TYPES, true ) ) {
			return array();
		}
		$links = Schema::table( 'tag_links' );
		foreach ( array_slice( $add, 0, 20 ) as $name ) {
			$tag_id = self::ensure( (string) $name );
			if ( $tag_id ) {
				$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (tag_id, object_type, object_id, created_at) VALUES (%d, %s, %d, %s)', $links, $tag_id, $object_type, $object_id, Clock::now() ) );
			}
		}
		foreach ( array_slice( $remove, 0, 20 ) as $name ) {
			$slug = sanitize_title( (string) $name );
			$wpdb->query(
				$wpdb->prepare(
					'DELETE l FROM %i l INNER JOIN %i t ON t.id = l.tag_id WHERE t.slug = %s AND l.object_type = %s AND l.object_id = %d',
					$links,
					Schema::table( 'tags' ),
					$slug,
					$object_type,
					$object_id
				)
			);
		}
		return self::for_object( $object_type, $object_id );
	}

	/** @return string[] */
	public static function for_object( string $object_type, int $object_id ): array {
		global $wpdb;
		return $wpdb->get_col(
			$wpdb->prepare(
				'SELECT t.name FROM %i t INNER JOIN %i l ON l.tag_id = t.id WHERE l.object_type = %s AND l.object_id = %d ORDER BY t.name ASC',
				Schema::table( 'tags' ),
				Schema::table( 'tag_links' ),
				$object_type,
				$object_id
			)
		);
	}

	public static function detach_all( string $object_type, int $object_id ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'tag_links' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			)
		);
	}
}
