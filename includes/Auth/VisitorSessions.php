<?php
/**
 * Visitor sessions: a random cookie token, of which only a keyed hash is stored.
 *
 * Ownership of every visitor-facing record is checked against the session
 * resolved here, never against an ID supplied by the browser.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Auth;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Logger;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Token;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class VisitorSessions {

	public const COOKIE = 'softtara_slcs_vs';

	/** Refresh last-seen and the sliding expiry at most this often. */
	private const TOUCH_INTERVAL = 300;

	private static ?object $current = null;
	private static bool $resolved   = false;

	public static function lifetime(): int {
		return (int) Settings::get( 'visitor_session_days' ) * DAY_IN_SECONDS;
	}

	/**
	 * Resolves the session from the request cookie, once per request.
	 */
	public static function current(): ?object {
		if ( ! self::$resolved ) {
			self::$resolved = true;
			$raw            = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
			self::$current  = '' === $raw ? null : self::lookup( $raw );
			if ( self::$current ) {
				self::maybe_touch( self::$current, $raw );
			}
		}
		return self::$current;
	}

	/**
	 * Finds a live session for a raw token. Returns null for malformed,
	 * unknown, expired or revoked tokens.
	 */
	public static function lookup( string $raw ): ?object {
		if ( 64 !== strlen( $raw ) || ! ctype_xdigit( $raw ) ) {
			return null;
		}
		global $wpdb;
		$hash = Token::hash( strtolower( $raw ) );
		$row  = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE token_hash = %s AND revoked_at IS NULL AND expires_at > %s',
				Schema::table( 'visitor_sessions' ),
				$hash,
				Clock::now()
			)
		);
		if ( ! $row || ! Token::equals( $row->token_hash, $hash ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Starts a new session and sets the cookie.
	 *
	 * @return array{session:object,token:string}|null
	 */
	public static function create( ?int $contact_id = null ): ?array {
		global $wpdb;
		$raw = Token::hex();
		$now = Clock::now();
		$ok  = $wpdb->insert(
			Schema::table( 'visitor_sessions' ),
			array(
				'contact_id'   => $contact_id,
				'token_hash'   => Token::hash( $raw ),
				'created_at'   => $now,
				'last_seen_at' => $now,
				'expires_at'   => Clock::in( self::lifetime() ),
			)
		);
		if ( ! $ok ) {
			Logger::error( 'session_create_failed' );
			return null;
		}
		$session = self::lookup( $raw );
		if ( ! $session ) {
			return null;
		}
		self::set_cookie( $raw, time() + self::lifetime() );
		self::$current  = $session;
		self::$resolved = true;
		return array(
			'session' => $session,
			'token'   => $raw,
		);
	}

	/**
	 * Replaces a session with a fresh token (used when the visitor identifies
	 * themselves), so a token planted before identification is useless after.
	 *
	 * @return array{session:object,token:string}|null
	 */
	public static function rotate( object $session, ?int $contact_id = null ): ?array {
		self::revoke( (int) $session->id );
		return self::create( $contact_id ?? ( $session->contact_id ? (int) $session->contact_id : null ) );
	}

	public static function revoke( int $session_id ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'visitor_sessions' ),
			array( 'revoked_at' => Clock::now() ),
			array( 'id' => $session_id )
		);
		if ( self::$current && (int) self::$current->id === $session_id ) {
			self::$current = null;
		}
	}

	public static function revoke_for_contact( int $contact_id ): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET revoked_at = %s WHERE contact_id = %d AND revoked_at IS NULL',
				Schema::table( 'visitor_sessions' ),
				Clock::now(),
				$contact_id
			)
		);
	}

	/** Deletes sessions that expired or were revoked more than 30 days ago. */
	public static function purge_stale(): int {
		global $wpdb;
		$cutoff = Clock::ago( 30 * DAY_IN_SECONDS );
		return (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE expires_at < %s OR (revoked_at IS NOT NULL AND revoked_at < %s)',
				Schema::table( 'visitor_sessions' ),
				$cutoff,
				$cutoff
			)
		);
	}

	/** Resets per-request state (used by tests and long-running processes). */
	public static function reset_request_state(): void {
		self::$current  = null;
		self::$resolved = false;
	}

	private static function maybe_touch( object $session, string $raw ): void {
		$last = \SoftTara\LiveChatSupport\Support\Clock::to_timestamp( $session->last_seen_at );
		if ( $last && ( time() - $last ) < self::TOUCH_INTERVAL ) {
			return;
		}
		global $wpdb;
		$wpdb->update(
			Schema::table( 'visitor_sessions' ),
			array(
				'last_seen_at' => Clock::now(),
				'expires_at'   => Clock::in( self::lifetime() ),
			),
			array( 'id' => (int) $session->id )
		);
		self::set_cookie( $raw, time() + self::lifetime() );
	}

	private static function set_cookie( string $raw, int $expires ): bool {
		$_COOKIE[ self::COOKIE ] = $raw;
		if ( headers_sent() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		return setcookie(
			self::COOKIE,
			$raw,
			array(
				'expires'  => $expires,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
