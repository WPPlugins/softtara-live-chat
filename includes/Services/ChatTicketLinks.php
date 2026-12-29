<?php
/**
 * Links between chats and tickets, and converting a chat into a ticket.
 *
 * Conversion copies only public visitor and agent messages into the ticket's
 * description; private notes and internal events never cross over. The chat
 * itself is kept unchanged, and both sides record the link.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class ChatTicketLinks {

	/**
	 * @return array{ticket:object,created:bool}|\WP_Error
	 */
	public static function convert( int $conversation_id, int $actor_id, string $subject = '', bool $notify_customer = true ) {
		$conversation = Conversations::find( $conversation_id );
		if ( ! $conversation ) {
			return new \WP_Error( 'not_found', __( 'Chat not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$contact = Contacts::find( (int) $conversation->contact_id );
		if ( ! $contact || ! is_email( $contact->email ) ) {
			return new \WP_Error( 'contact_email_missing', __( 'This visitor has no email address, so a ticket cannot be created for them.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$transcript = self::public_transcript( $conversation_id, $contact );
		if ( '' === $transcript ) {
			return new \WP_Error( 'empty_chat', __( 'This chat has no messages to turn into a ticket.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$subject = Text::clean_line( $subject, 255 );
		$result  = Tickets::create(
			array(
				'name'            => '' !== $contact->name ? $contact->name : $contact->email,
				'email'           => $contact->email,
				'subject'         => '' !== $subject ? $subject : ( '' !== $conversation->subject ? $conversation->subject : sprintf( /* translators: %d: chat number */ __( 'Follow-up to chat #%d', 'softtara-live-chat' ), $conversation_id ) ),
				'description'     => $transcript,
				'team_id'         => $conversation->team_id ? (int) $conversation->team_id : null,
				'wp_user_id'      => $contact->wp_user_id ? (int) $contact->wp_user_id : null,
				'idempotency_key' => 'convert-chat-' . $conversation_id,
				'notify_customer' => $notify_customer,
			),
			'chat',
			$actor_id
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( $result['created'] ) {
			self::store_link( $conversation_id, (int) $result['ticket']->id, 'converted', $actor_id );
			Messages::event( $conversation_id, 'ticket_created', array( 'ticket_number' => $result['ticket']->ticket_number ), 'public' );
			TicketReplies::event(
				(int) $result['ticket']->id,
				'converted_from_chat',
				array(
					'conversation_id' => $conversation_id,
					'by_id'           => $actor_id,
				)
			);
			AuditLog::record( 'conversation', $conversation_id, 'agent', $actor_id, 'converted', null, $result['ticket']->ticket_number );
		}
		return $result;
	}

	/** @return true|\WP_Error */
	public static function link( int $conversation_id, int $ticket_id, int $actor_id ) {
		if ( ! Conversations::find( $conversation_id ) || ! Tickets::find( $ticket_id ) ) {
			return new \WP_Error( 'not_found', __( 'Chat or ticket not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		if ( self::store_link( $conversation_id, $ticket_id, 'linked', $actor_id ) ) {
			Messages::event(
				$conversation_id,
				'ticket_linked',
				array(
					'ticket_id' => $ticket_id,
					'by_id'     => $actor_id,
				),
				'private'
			);
			TicketReplies::event(
				$ticket_id,
				'chat_linked',
				array(
					'conversation_id' => $conversation_id,
					'by_id'           => $actor_id,
				)
			);
			AuditLog::record( 'conversation', $conversation_id, 'agent', $actor_id, 'ticket_linked', null, $ticket_id );
			AuditLog::record( 'ticket', $ticket_id, 'agent', $actor_id, 'chat_linked', null, $conversation_id );
		}
		return true;
	}

	public static function unlink( int $conversation_id, int $ticket_id, int $actor_id ): bool {
		global $wpdb;
		$removed = (int) $wpdb->delete(
			Schema::table( 'conversation_ticket_links' ),
			array(
				'conversation_id' => $conversation_id,
				'ticket_id'       => $ticket_id,
			)
		);
		if ( $removed ) {
			AuditLog::record( 'conversation', $conversation_id, 'agent', $actor_id, 'ticket_unlinked', $ticket_id, null );
			AuditLog::record( 'ticket', $ticket_id, 'agent', $actor_id, 'chat_unlinked', $conversation_id, null );
		}
		return (bool) $removed;
	}

	/** @return array<int,array<string,mixed>> */
	public static function tickets_for( int $conversation_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT t.id, t.ticket_number, t.subject, t.status, l.link_type FROM %i l INNER JOIN %i t ON t.id = l.ticket_id WHERE l.conversation_id = %d ORDER BY l.id ASC',
				Schema::table( 'conversation_ticket_links' ),
				Schema::table( 'tickets' ),
				$conversation_id
			)
		);
		return array_map(
			static fn( $r ) => array(
				'id'        => (int) $r->id,
				'number'    => $r->ticket_number,
				'subject'   => $r->subject,
				'status'    => $r->status,
				'link_type' => $r->link_type,
			),
			$rows
		);
	}

	/** @return array<int,array<string,mixed>> */
	public static function conversations_for( int $ticket_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT c.id, c.status, c.subject, l.link_type FROM %i l INNER JOIN %i c ON c.id = l.conversation_id WHERE l.ticket_id = %d ORDER BY l.id ASC',
				Schema::table( 'conversation_ticket_links' ),
				Schema::table( 'conversations' ),
				$ticket_id
			)
		);
		return array_map(
			static fn( $r ) => array(
				'id'        => (int) $r->id,
				'status'    => $r->status,
				'subject'   => $r->subject,
				'link_type' => $r->link_type,
			),
			$rows
		);
	}

	private static function store_link( int $conversation_id, int $ticket_id, string $type, int $actor_id ): bool {
		global $wpdb;
		return 1 === (int) $wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (conversation_id, ticket_id, link_type, created_by, created_at) VALUES (%d, %d, %s, %d, %s)',
				Schema::table( 'conversation_ticket_links' ),
				$conversation_id,
				$ticket_id,
				$type,
				$actor_id,
				Clock::now()
			)
		);
	}

	/** Public visitor and agent text only, oldest first. */
	public static function public_transcript( int $conversation_id, object $contact ): string {
		global $wpdb;
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT author_type, author_id, body, created_at FROM %i WHERE conversation_id = %d AND visibility = 'public' AND kind = 'text' ORDER BY id ASC LIMIT 500",
				Schema::table( 'messages' ),
				$conversation_id
			)
		);
		$lines = array();
		foreach ( $rows as $row ) {
			if ( '' === trim( (string) $row->body ) ) {
				continue;
			}
			$who     = 'visitor' === $row->author_type ? ( '' !== $contact->name ? $contact->name : __( 'Visitor', 'softtara-live-chat' ) ) : Messages::agent_name( (int) $row->author_id );
			$when    = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) Clock::to_timestamp( $row->created_at ) );
			$lines[] = $who . ' (' . $when . "):\n" . $row->body;
		}
		return implode( "\n\n", $lines );
	}
}
