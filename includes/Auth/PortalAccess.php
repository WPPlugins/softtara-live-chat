<?php
/**
 * Customer portal access.
 *
 * A customer can see a ticket only through:
 * 1. a portal session for that ticket (from the emailed ticket link, or from
 *    having just submitted it), or
 * 2. a portal session for an email address (from a sign-in link sent to that
 *    address), covering tickets requested with that address, or
 * 3. their WordPress login, covering tickets created while logged in.
 *
 * Chat sessions, ticket numbers and typed email addresses never grant access.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Auth;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Cookies;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class PortalAccess {

	public const COOKIE      = 'softtara_slcs_ps';
	public const SESSION_TTL = 12 * HOUR_IN_SECONDS;

	private static ?object $session = null;
	private static bool $resolved   = false;

	public static function session(): ?object {
		if ( ! self::$resolved ) {
			self::$resolved = true;
			$raw            = Cookies::get( self::COOKIE );
			self::$session  = '' === $raw ? null : TicketAccessTokens::session( $raw );
		}
		return self::$session;
	}

	/**
	 * Exchanges an emailed link for a portal session cookie.
	 *
	 * @return array{scope:string,ticket_id:?int,email:string}|\WP_Error
	 */
	public static function exchange( string $raw_link_token ) {
		$token = TicketAccessTokens::verify( $raw_link_token );
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		if ( TicketAccessTokens::PURPOSE_PORTAL === $token->purpose ) {
			self::mark_verified( $token->scope_email );
			return self::start( (int) $token->contact_id, null, $token->scope_email );
		}
		return self::start( (int) $token->contact_id, (int) $token->ticket_id, '' );
	}

	/**
	 * Starts a session for one ticket (also used right after a guest submits it).
	 *
	 * @return array{scope:string,ticket_id:?int,email:string}|\WP_Error
	 */
	public static function start( int $contact_id, ?int $ticket_id, string $email ) {
		$issued = TicketAccessTokens::issue( $contact_id, $ticket_id, TicketAccessTokens::PURPOSE_SESSION, self::SESSION_TTL, 0, $email );
		if ( ! $issued ) {
			return new \WP_Error( 'session_failed', __( 'Could not sign you in. Try the link again.', 'softtara-live-chat' ), array( 'status' => 500 ) );
		}
		Cookies::set( self::COOKIE, $issued['token'], time() + self::SESSION_TTL );
		self::$session  = TicketAccessTokens::session( $issued['token'] );
		self::$resolved = true;
		return array(
			'scope'     => $ticket_id ? 'ticket' : 'email',
			'ticket_id' => $ticket_id,
			'email'     => $email,
		);
	}

	public static function sign_out(): void {
		$session = self::session();
		if ( $session ) {
			TicketAccessTokens::revoke( (int) $session->id );
		}
		Cookies::clear( self::COOKIE );
		self::$session = null;
	}

	public static function can_access( object $ticket ): bool {
		if ( 'spam' === $ticket->status ) {
			return false;
		}
		$session = self::session();
		if ( $session ) {
			if ( $session->ticket_id && (int) $session->ticket_id === (int) $ticket->id ) {
				return true;
			}
			if ( '' !== $session->scope_email && hash_equals( strtolower( $session->scope_email ), strtolower( (string) $ticket->requester_email ) ) ) {
				return true;
			}
		}
		$user_id = get_current_user_id();
		return $user_id && (int) $ticket->wp_user_id === $user_id;
	}

	/**
	 * SQL condition for tickets alias "t" covering everything this customer may see.
	 *
	 * @return array{0:string,1:array<int,mixed>}|null Null when the customer has no access at all.
	 */
	public static function ticket_sql(): ?array {
		$parts   = array();
		$args    = array();
		$session = self::session();
		if ( $session && $session->ticket_id ) {
			$parts[] = 't.id = %d';
			$args[]  = (int) $session->ticket_id;
		}
		if ( $session && '' !== $session->scope_email ) {
			$parts[] = 't.requester_email = %s';
			$args[]  = strtolower( $session->scope_email );
		}
		if ( get_current_user_id() ) {
			$parts[] = 't.wp_user_id = %d';
			$args[]  = get_current_user_id();
		}
		if ( ! $parts ) {
			return null;
		}
		return array( "t.status <> 'spam' AND (" . implode( ' OR ', $parts ) . ')', $args );
	}

	/** @return array{signed_in:bool,scope:?string,email:?string,wp_user:bool} */
	public static function describe(): array {
		$session = self::session();
		return array(
			'signed_in' => (bool) $session || is_user_logged_in(),
			'scope'     => $session ? ( $session->ticket_id ? 'ticket' : 'email' ) : null,
			'email'     => $session && '' !== $session->scope_email ? $session->scope_email : null,
			'wp_user'   => is_user_logged_in(),
		);
	}

	/** Proving control of an address verifies the contacts behind its tickets. */
	private static function mark_verified( string $email ): void {
		global $wpdb;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i c INNER JOIN %i t ON t.contact_id = c.id SET c.email_verified_at = %s WHERE t.requester_email = %s AND c.email_verified_at IS NULL',
				Schema::table( 'contacts' ),
				Schema::table( 'tickets' ),
				Clock::now(),
				strtolower( $email )
			)
		);
	}

	public static function reset_request_state(): void {
		self::$session  = null;
		self::$resolved = false;
	}
}
