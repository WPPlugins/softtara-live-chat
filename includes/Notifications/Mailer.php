<?php
/**
 * Sends plain-text email through wp_mail and records the outcome.
 * The mail log stores a hash of the recipient and an error code, never the
 * address or the message.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Notifications;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Logger;
use SoftTara\LiveChatSupport\Support\Token;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Mailer {

	public static function send( string $context, string $to, string $subject, string $body, string $object_type = '', ?int $object_id = null ): bool {
		if ( ! is_email( $to ) ) {
			return false;
		}
		$error_code = '';
		$capture    = static function ( \WP_Error $error ) use ( &$error_code ) {
			$error_code = substr( sanitize_key( (string) $error->get_error_code() ), 0, 60 );
		};
		add_action( 'wp_mail_failed', $capture );
		$subject = wp_specialchars_decode( wp_strip_all_tags( $subject ), ENT_QUOTES );
		$ok      = (bool) wp_mail( $to, $subject, $body, array( 'Content-Type: text/plain; charset=UTF-8' ) );
		remove_action( 'wp_mail_failed', $capture );

		global $wpdb;
		$wpdb->insert(
			Schema::table( 'mail_log' ),
			array(
				'context'        => substr( $context, 0, 40 ),
				'object_type'    => $object_type,
				'object_id'      => $object_id,
				'recipient_hash' => Token::hash( strtolower( $to ) ),
				'status'         => $ok ? 'sent' : 'failed',
				'error_code'     => $ok ? '' : ( '' !== $error_code ? $error_code : 'wp_mail_false' ),
				'created_at'     => Clock::now(),
			)
		);
		if ( ! $ok ) {
			Logger::error(
				'mail_failed',
				array(
					'context'     => $context,
					'object_type' => $object_type,
					'object_id'   => $object_id,
					'error_code'  => $error_code,
				)
			);
		}
		return $ok;
	}

	public static function site_name(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/** How long delivery records are kept. */
	public const KEEP_DAYS = 90;

	/**
	 * Deletes delivery records older than KEEP_DAYS, in one bounded batch.
	 * Without this the log would grow by a row for every email ever sent.
	 */
	public static function prune(): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < %s LIMIT 5000',
				Schema::table( 'mail_log' ),
				Clock::ago( self::KEEP_DAYS * DAY_IN_SECONDS )
			)
		);
	}
}
