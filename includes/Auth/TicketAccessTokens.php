<?php
/**
 * Guest access to tickets through emailed links.
 *
 * A link carries a 256-bit secret; only its keyed hash is stored. Links expire,
 * can be limited to a number of uses, can be revoked, and verification is rate
 * limited. A ticket number is never treated as authorization.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Auth;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\ClientIp;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\RateLimiter;
use SoftTara\LiveChatSupport\Support\Token;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketAccessTokens {

	/** Opens one ticket (sent in ticket emails). */
	public const PURPOSE_TICKET = 'ticket';

	/** Signs a guest into the portal for all tickets of one email address. */
	public const PURPOSE_PORTAL = 'portal';

	/** A portal session cookie created from one of the links above. Never accepted as a link. */
	public const PURPOSE_SESSION = 'session';

	/**
	 * @return array{id:int,token:string,expires_at:string}|null
	 */
	public static function issue( int $contact_id, ?int $ticket_id, string $purpose, int $ttl_seconds, int $max_uses = 0, string $scope_email = '' ) {
		if ( ! in_array( $purpose, array( self::PURPOSE_TICKET, self::PURPOSE_PORTAL, self::PURPOSE_SESSION ), true ) ) {
			return null;
		}
		$scope_email = strtolower( trim( $scope_email ) );
		if ( ( self::PURPOSE_TICKET === $purpose && ! $ticket_id )
			|| ( self::PURPOSE_PORTAL === $purpose && ! is_email( $scope_email ) )
			|| ( self::PURPOSE_SESSION === $purpose && ! $ticket_id && ! is_email( $scope_email ) ) ) {
			return null;
		}
		global $wpdb;
		$raw     = Token::url_safe();
		$expires = Clock::in( max( 60, $ttl_seconds ) );
		$ok      = $wpdb->insert(
			Schema::table( 'ticket_access_tokens' ),
			array(
				'contact_id'  => $contact_id,
				'ticket_id'   => $ticket_id,
				'purpose'     => $purpose,
				'scope_email' => $scope_email,
				'token_hash'  => Token::hash( $raw ),
				'max_uses'    => max( 0, min( 65535, $max_uses ) ),
				'created_at'  => Clock::now(),
				'expires_at'  => $expires,
			)
		);
		if ( ! $ok ) {
			return null;
		}
		return array(
			'id'         => (int) $wpdb->insert_id,
			'token'      => $raw,
			'expires_at' => $expires,
		);
	}

	/**
	 * Verifies a raw token and records its use.
	 *
	 * Errors: rate_limited, invalid, expired, revoked, used_up. "expired" is
	 * reported separately so the portal can offer a new link; with 256-bit
	 * secrets this does not help anyone guess tokens.
	 *
	 * @param string[] $purposes Purposes accepted here; session tokens are never accepted as links.
	 * @return object|\WP_Error Token row on success.
	 */
	public static function verify( string $raw, ?string $rate_subject = null, array $purposes = array( self::PURPOSE_TICKET, self::PURPOSE_PORTAL ) ) {
		if ( ! RateLimiter::check( 'token_verify', $rate_subject ?? ClientIp::subject() ) ) {
			return new \WP_Error( 'rate_limited', __( 'Too many attempts. Wait a few minutes and try again.', 'softtara-live-chat' ) );
		}
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $raw ) ) {
			return new \WP_Error( 'invalid', __( 'This link is not valid.', 'softtara-live-chat' ) );
		}

		global $wpdb;
		$table = Schema::table( 'ticket_access_tokens' );
		$hash  = Token::hash( $raw );
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash = %s', $table, $hash ) );

		if ( ! $row || ! Token::equals( $row->token_hash, $hash ) || ! in_array( $row->purpose, $purposes, true ) ) {
			return new \WP_Error( 'invalid', __( 'This link is not valid.', 'softtara-live-chat' ) );
		}
		if ( $row->revoked_at ) {
			return new \WP_Error( 'revoked', __( 'This link has been turned off. Request a new one.', 'softtara-live-chat' ) );
		}
		if ( Clock::to_timestamp( $row->expires_at ) <= time() ) {
			return new \WP_Error( 'expired', __( 'This link has expired. Request a new one.', 'softtara-live-chat' ) );
		}

		// Atomic use counting so a limited link cannot be raced past its limit.
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET use_count = use_count + 1, last_used_at = %s WHERE id = %d AND revoked_at IS NULL AND (max_uses = 0 OR use_count < max_uses)',
				$table,
				Clock::now(),
				(int) $row->id
			)
		);
		if ( 1 !== (int) $updated ) {
			return new \WP_Error( 'used_up', __( 'This link has already been used. Request a new one.', 'softtara-live-chat' ) );
		}
		$row->use_count = (int) $row->use_count + 1;
		return $row;
	}

	/**
	 * Looks up a live portal session from its cookie value. No use counting or
	 * rate limiting: it is checked on every portal request.
	 */
	public static function session( string $raw ): ?object {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{43}$/', $raw ) ) {
			return null;
		}
		global $wpdb;
		$hash = Token::hash( $raw );
		$row  = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE token_hash = %s AND purpose = %s AND revoked_at IS NULL AND expires_at > %s',
				Schema::table( 'ticket_access_tokens' ),
				$hash,
				self::PURPOSE_SESSION,
				Clock::now()
			)
		);
		return $row && Token::equals( $row->token_hash, $hash ) ? $row : null;
	}

	public static function revoke( int $token_id ): void {
		self::revoke_where( 'id', $token_id );
	}

	public static function revoke_for_ticket( int $ticket_id ): int {
		return self::revoke_where( 'ticket_id', $ticket_id );
	}

	public static function revoke_for_contact( int $contact_id ): int {
		return self::revoke_where( 'contact_id', $contact_id );
	}

	/** Deletes tokens that expired more than 30 days ago. */
	public static function purge_stale(): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE expires_at < %s',
				Schema::table( 'ticket_access_tokens' ),
				Clock::ago( 30 * DAY_IN_SECONDS )
			)
		);
	}

	private static function revoke_where( string $column, int $value ): int {
		global $wpdb;
		if ( ! in_array( $column, array( 'id', 'ticket_id', 'contact_id' ), true ) ) {
			return 0;
		}
		return (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET revoked_at = %s WHERE %i = %d AND revoked_at IS NULL',
				Schema::table( 'ticket_access_tokens' ),
				Clock::now(),
				$column,
				$value
			)
		);
	}
}
