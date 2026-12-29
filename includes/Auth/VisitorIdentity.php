<?php
/**
 * Resolves "who is this visitor" from their session cookie, or from their
 * WordPress login when they are signed in.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Auth;

use SoftTara\LiveChatSupport\Services\Contacts;
use SoftTara\LiveChatSupport\Support\ClientIp;
use SoftTara\LiveChatSupport\Support\RateLimiter;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

final class VisitorIdentity {

	private static ?object $contact = null;
	private static bool $resolved   = false;

	public static function current_contact(): ?object {
		if ( self::$resolved ) {
			return self::$contact;
		}
		self::$resolved = true;
		$user_id        = get_current_user_id();
		$session        = VisitorSessions::current();

		if ( $session && $session->contact_id ) {
			$contact = Contacts::find( (int) $session->contact_id );
			// A session belonging to a different WordPress account (shared computer) is ignored.
			if ( $contact && ( ! $contact->wp_user_id || ! $user_id || (int) $contact->wp_user_id === $user_id ) ) {
				Contacts::touch( $contact );
				self::$contact = $contact;
				return $contact;
			}
		}

		if ( $user_id && Settings::get( 'chat_logged_in_resume' ) ) {
			$contact = Contacts::find_by_user( $user_id );
			if ( $contact ) {
				VisitorSessions::create( (int) $contact->id );
				self::$contact = $contact;
				return $contact;
			}
		}
		return null;
	}

	/**
	 * Records the visitor's details from the pre-chat form.
	 *
	 * Always creates a fresh session token afterwards, so a token planted
	 * before identification cannot be used to read the chat.
	 *
	 * @param array{name?:string,email?:string,locale?:string,timezone?:string,consent?:bool} $input
	 * @return object|\WP_Error Contact.
	 */
	public static function identify( array $input ) {
		if ( ! RateLimiter::check( 'session_create', ClientIp::subject() ) ) {
			return new \WP_Error( 'rate_limited', __( 'Too many attempts. Wait a few minutes and try again.', 'softtara-live-chat' ), array( 'status' => 429 ) );
		}
		$user  = wp_get_current_user();
		$name  = Text::clean_line( $input['name'] ?? '', 120 );
		$email = Contacts::normalize_email( $input['email'] ?? '' );
		if ( $user->exists() ) {
			$name  = '' !== $name ? $name : $user->display_name;
			$email = '' !== $email ? $email : Contacts::normalize_email( $user->user_email );
		}

		if ( Settings::get( 'prechat_name_required' ) && '' === $name ) {
			return new \WP_Error(
				'name_required',
				__( 'Enter your name.', 'softtara-live-chat' ),
				array(
					'status' => 400,
					'field'  => 'name',
				)
			);
		}
		if ( '' !== (string) ( $input['email'] ?? '' ) && '' === $email ) {
			return new \WP_Error(
				'email_invalid',
				__( 'Enter a valid email address.', 'softtara-live-chat' ),
				array(
					'status' => 400,
					'field'  => 'email',
				)
			);
		}
		if ( Settings::get( 'prechat_email_required' ) && '' === $email ) {
			return new \WP_Error(
				'email_required',
				__( 'Enter your email address.', 'softtara-live-chat' ),
				array(
					'status' => 400,
					'field'  => 'email',
				)
			);
		}

		$consent = (string) Settings::get( 'privacy_consent' );
		if ( 'checkbox' === $consent && empty( $input['consent'] ) ) {
			return new \WP_Error(
				'consent_required',
				__( 'Please agree before starting the chat.', 'softtara-live-chat' ),
				array(
					'status' => 400,
					'field'  => 'consent',
				)
			);
		}

		$details = array(
			'name'     => $name,
			'email'    => $email,
			'locale'   => $input['locale'] ?? '',
			'timezone' => $input['timezone'] ?? '',
		);

		$existing = self::current_contact();
		if ( $existing ) {
			Contacts::update( (int) $existing->id, $details );
			$contact_id = (int) $existing->id;
		} else {
			$contact_id = Contacts::create( $details + array( 'wp_user_id' => $user->exists() ? $user->ID : null ) );
		}

		$session = VisitorSessions::current();
		if ( $session ) {
			VisitorSessions::rotate( $session, $contact_id );
		} else {
			VisitorSessions::create( $contact_id );
		}

		if ( 'checkbox' === $consent ) {
			\SoftTara\LiveChatSupport\Privacy\Consent::record( $contact_id, 'chat' );
		}
		self::$contact  = Contacts::find( $contact_id );
		self::$resolved = true;
		if ( ! self::$contact ) {
			return new \WP_Error( 'identity_failed', __( 'We could not start your chat. Please try again.', 'softtara-live-chat' ), array( 'status' => 500 ) );
		}
		return self::$contact;
	}

	public static function reset_request_state(): void {
		self::$contact  = null;
		self::$resolved = false;
	}
}
