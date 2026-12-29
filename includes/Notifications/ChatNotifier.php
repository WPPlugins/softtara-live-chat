<?php
/**
 * Chat email notifications. Only visitor-written text is ever included;
 * private notes and internal events never are.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Notifications;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Services\Presence;
use SoftTara\LiveChatSupport\Support\RateLimiter;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class ChatNotifier {

	/** Default per-agent email preferences. */
	public const DEFAULT_PREFS = array(
		'email_assigned'       => true,
		'email_visitor_reply'  => true,
		'email_new_ticket'     => true,
		'email_customer_reply' => true,
		'email_sla'            => true,
	);

	public static function agent_pref( int $user_id, string $key ): bool {
		$agent = AgentDirectory::get( $user_id );
		$prefs = $agent ? json_decode( (string) $agent->notification_prefs, true ) : null;
		if ( is_array( $prefs ) && array_key_exists( $key, $prefs ) ) {
			return (bool) $prefs[ $key ];
		}
		return self::DEFAULT_PREFS[ $key ] ?? false;
	}

	/** @return string[] */
	public static function offline_recipients(): array {
		$list = array_filter( array_map( 'trim', explode( ',', (string) Settings::get( 'offline_notify_emails' ) ) ) );
		if ( ! $list ) {
			$list = array( (string) get_option( 'admin_email' ) );
		}
		return array_values( array_filter( $list, 'is_email' ) );
	}

	/** Link that opens the chat in the agent workspace. */
	public static function workspace_link( int $conversation_id ): string {
		return admin_url( 'admin.php?page=softtara-live-chat#chat=' . $conversation_id );
	}

	public static function conversation_started( object $conversation, object $contact, string $first_message ): void {
		if ( $conversation->owner_id ) {
			return; // assigned() already notified the agent if they want it.
		}
		if ( ! (int) $conversation->is_offline ) {
			return; // Agents are online and will see it in the inbox.
		}
		$subject = sprintf(
			/* translators: 1: site name, 2: visitor name */
			__( '[%1$s] New offline message from %2$s', 'softtara-live-chat' ),
			Mailer::site_name(),
			'' !== $contact->name ? $contact->name : __( 'a visitor', 'softtara-live-chat' )
		);
		$body = self::visitor_block( $conversation, $contact, $first_message )
			. "\n\n" . __( 'Nobody was online when this message arrived. It is waiting in the chat queue.', 'softtara-live-chat' )
			. "\n" . self::workspace_link( (int) $conversation->id );
		foreach ( self::offline_recipients() as $to ) {
			Mailer::send( 'chat_offline', $to, $subject, $body, 'conversation', (int) $conversation->id );
		}
	}

	public static function assigned( object $conversation, int $user_id, ?int $by_user_id ): void {
		if ( $by_user_id === $user_id || ! self::agent_pref( $user_id, 'email_assigned' ) ) {
			return;
		}
		// Online agents see the assignment in the workspace.
		if ( 'online' === Presence::effective( AgentDirectory::get( $user_id ) ) && null === $by_user_id ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$subject = sprintf(
			/* translators: 1: site name, 2: chat number */
			__( '[%1$s] Chat #%2$d was assigned to you', 'softtara-live-chat' ),
			Mailer::site_name(),
			(int) $conversation->id
		);
		$body = sprintf(
			/* translators: %d: chat number */
			__( 'Chat #%d is now yours. Open it to reply:', 'softtara-live-chat' ),
			(int) $conversation->id
		) . "\n" . self::workspace_link( (int) $conversation->id );
		Mailer::send( 'chat_assigned', $user->user_email, $subject, $body, 'conversation', (int) $conversation->id );
	}

	/** Emails the owner about a visitor reply only when they are not online, at most every 15 minutes per chat. */
	public static function visitor_replied( ?object $conversation ): void {
		if ( ! $conversation || ! $conversation->owner_id ) {
			return;
		}
		$owner = (int) $conversation->owner_id;
		if ( 'online' === Presence::effective( AgentDirectory::get( $owner ) ) || ! self::agent_pref( $owner, 'email_visitor_reply' ) ) {
			return;
		}
		if ( ! RateLimiter::attempt( 'notify_visitor_reply', $conversation->id . ':' . $owner, 1, 15 * MINUTE_IN_SECONDS ) ) {
			return;
		}
		$user = get_userdata( $owner );
		if ( ! $user ) {
			return;
		}
		$subject = sprintf(
			/* translators: 1: site name, 2: chat number */
			__( '[%1$s] New reply in chat #%2$d', 'softtara-live-chat' ),
			Mailer::site_name(),
			(int) $conversation->id
		);
		$body = sprintf(
			/* translators: %d: chat number */
			__( 'The visitor replied in chat #%d while you were away. Open it to read and reply:', 'softtara-live-chat' ),
			(int) $conversation->id
		) . "\n" . self::workspace_link( (int) $conversation->id );
		Mailer::send( 'chat_visitor_reply', $user->user_email, $subject, $body, 'conversation', (int) $conversation->id );
	}

	private static function visitor_block( object $conversation, object $contact, string $message ): string {
		$lines = array(
			/* translators: %s: visitor name */
			sprintf( __( 'Name: %s', 'softtara-live-chat' ), '' !== $contact->name ? $contact->name : '-' ),
			/* translators: %s: visitor email */
			sprintf( __( 'Email: %s', 'softtara-live-chat' ), '' !== $contact->email ? $contact->email : '-' ),
		);
		if ( $conversation->page_url ) {
			/* translators: %s: page address */
			$lines[] = sprintf( __( 'Page: %s', 'softtara-live-chat' ), $conversation->page_url );
		}
		/* translators: %d: chat number */
		$lines[] = sprintf( __( 'Chat: #%d', 'softtara-live-chat' ), (int) $conversation->id );
		return implode( "\n", $lines ) . "\n\n" . __( 'Message:', 'softtara-live-chat' ) . "\n" . $message;
	}
}
