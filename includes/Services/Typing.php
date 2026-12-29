<?php
/**
 * Short-lived typing indicators. Only "is typing" is stored, never the text,
 * and entries expire after a few seconds.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

defined( 'ABSPATH' ) || exit;

final class Typing {

	public const TTL = 8;

	public static function visitor( int $conversation_id, bool $typing ): void {
		$key = 'softtara_slcs_tv_' . $conversation_id;
		$typing ? set_transient( $key, time(), self::TTL ) : delete_transient( $key );
	}

	public static function agent( int $conversation_id, int $user_id, bool $typing ): void {
		$key   = 'softtara_slcs_ta_' . $conversation_id;
		$state = self::fresh( get_transient( $key ) );
		if ( $typing ) {
			$state[ $user_id ] = time();
		} else {
			unset( $state[ $user_id ] );
		}
		$state ? set_transient( $key, $state, self::TTL ) : delete_transient( $key );
	}

	public static function is_visitor_typing( int $conversation_id ): bool {
		$at = (int) get_transient( 'softtara_slcs_tv_' . $conversation_id );
		return $at && time() - $at <= self::TTL;
	}

	/** @return int[] Agents currently typing. */
	public static function agents_typing( int $conversation_id, ?int $except = null ): array {
		$ids = array_keys( self::fresh( get_transient( 'softtara_slcs_ta_' . $conversation_id ) ) );
		return array_values( array_filter( array_map( 'intval', $ids ), static fn( $id ) => $id !== $except ) );
	}

	/** @return array<int,int> */
	private static function fresh( mixed $state ): array {
		if ( ! is_array( $state ) ) {
			return array();
		}
		return array_filter( $state, static fn( $at ) => time() - (int) $at <= self::TTL );
	}
}
