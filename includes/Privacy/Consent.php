<?php
/**
 * Privacy notice / consent checkbox for the chat and ticket form.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Privacy;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Services\Contacts;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Consent {

	public static function text(): string {
		$text = (string) Settings::get( 'privacy_consent_text' );
		if ( '' !== $text ) {
			return $text;
		}
		return __( 'We store your name, email and messages to answer you. See our privacy policy for details.', 'softtara-live-chat' );
	}

	/**
	 * What the widget and form need to show.
	 *
	 * @return array{mode:string,text:string,policy_url:?string}
	 */
	public static function config(): array {
		$policy = function_exists( 'get_privacy_policy_url' ) ? get_privacy_policy_url() : '';
		return array(
			'mode'       => (string) Settings::get( 'privacy_consent' ),
			'text'       => self::text(),
			'policy_url' => '' !== $policy ? $policy : null,
		);
	}

	/**
	 * Records when, where and to which wording consent was given.
	 */
	public static function record( int $contact_id, string $where ): void {
		global $wpdb;
		$contact = Contacts::find( $contact_id );
		if ( ! $contact ) {
			return;
		}
		$fields             = json_decode( (string) $contact->custom_fields, true );
		$fields             = is_array( $fields ) ? $fields : array();
		$fields['_consent'] = array(
			'at'    => Clock::now(),
			'where' => sanitize_key( $where ),
			'text'  => self::text(),
		);
		$wpdb->update( Schema::table( 'contacts' ), array( 'custom_fields' => wp_json_encode( $fields ) ), array( 'id' => $contact_id ) );
	}
}
