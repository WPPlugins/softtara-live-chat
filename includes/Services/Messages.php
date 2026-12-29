<?php
/**
 * Chat messages, private notes and system events.
 *
 * Visitor-facing reads always filter visibility = 'public' in SQL. Bodies are
 * plain text and must be escaped (textContent in JS, esc_html in PHP) on output.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Notifications\ChatNotifier;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Messages {

	/** New-message polls also return messages from this many recent seconds (client de-duplicates by id). */
	public const OVERLAP_SECONDS = 10;
	public const MAX_PAGE        = 100;

	/** @var array<int,string> */
	private static array $agent_names = array();

	/** @return string|\WP_Error Clean body. */
	public static function validate_body( string $raw ) {
		$body = Text::clean_body( $raw );
		if ( null === $body ) {
			return new \WP_Error( 'empty_message', __( 'Write a message before sending.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$max = (int) Settings::get( 'chat_max_message_length' );
		if ( Text::length( $body ) > $max ) {
			/* translators: %d: maximum characters */
			return new \WP_Error( 'message_too_long', sprintf( __( 'Messages can be up to %d characters.', 'softtara-live-chat' ), $max ), array( 'status' => 400 ) );
		}
		return $body;
	}

	public static function clean_client_ref( mixed $ref ): ?string {
		return is_string( $ref ) && preg_match( '/^[A-Za-z0-9_-]{8,64}$/', $ref ) ? $ref : null;
	}

	/**
	 * Adds a message. Retrying with the same client_ref returns the original
	 * message instead of creating a duplicate.
	 *
	 * @param string $visibility public | private.
	 * @param array<int,array<string,mixed>> $files Validated files (Attachments::validate).
	 * @return array{message:object,duplicate:bool}|\WP_Error
	 */
	public static function post( object $conversation, string $author_type, ?int $author_id, string $raw_body, string $visibility = 'public', ?string $client_ref = null, array $files = array() ) {
		global $wpdb;
		if ( ! in_array( $author_type, array( 'visitor', 'agent' ), true ) || ! in_array( $visibility, array( 'public', 'private' ), true ) ) {
			return new \WP_Error( 'invalid_message', __( 'Invalid message.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( 'visitor' === $author_type && 'public' !== $visibility ) {
			return new \WP_Error( 'invalid_message', __( 'Invalid message.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( 'visitor' === $author_type && ! in_array( $conversation->status, Conversations::ACTIVE, true ) ) {
			return new \WP_Error( 'conversation_closed', __( 'This chat has ended. Start a new chat to keep talking.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$body = ( $files && null === Text::clean_body( $raw_body ) ) ? '' : self::validate_body( $raw_body );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$client_ref = self::clean_client_ref( $client_ref );
		$table      = Schema::table( 'messages' );
		$now        = Clock::now();

		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert(
			$table,
			array(
				'conversation_id' => (int) $conversation->id,
				'author_type'     => $author_type,
				'author_id'       => $author_id,
				'visibility'      => $visibility,
				'kind'            => 'private' === $visibility ? 'note' : 'text',
				'body'            => $body,
				'client_ref'      => $client_ref,
				'created_at'      => $now,
			)
		);
		$wpdb->suppress_errors( $suppress );

		if ( ! $ok ) {
			if ( $client_ref && str_contains( (string) $wpdb->last_error, 'Duplicate' ) ) {
				$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE conversation_id = %d AND client_ref = %s', $table, (int) $conversation->id, $client_ref ) );
				if ( $existing ) {
					return array(
						'message'   => $existing,
						'duplicate' => true,
					);
				}
			}
			return new \WP_Error( 'send_failed', __( 'The message could not be saved. Please try again.', 'softtara-live-chat' ), array( 'status' => 500 ) );
		}
		$message_id = (int) $wpdb->insert_id;
		if ( $files ) {
			Attachments::store( 'conversation', (int) $conversation->id, $message_id, $author_type, $author_id, $files );
		}
		self::after_insert( $conversation, $message_id, $author_type, $visibility, $now );

		if ( 'visitor' === $author_type ) {
			ChatNotifier::visitor_replied( Conversations::find( (int) $conversation->id ) );
		}

		return array(
			'message'   => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $message_id ) ),
			'duplicate' => false,
		);
	}

	/**
	 * System event in the timeline. Public events are shown to the visitor.
	 *
	 * @param array<string,mixed> $data
	 */
	public static function event( int $conversation_id, string $event_type, array $data = array(), string $visibility = 'private' ): int {
		global $wpdb;
		$now = Clock::now();
		$wpdb->insert(
			Schema::table( 'messages' ),
			array(
				'conversation_id' => $conversation_id,
				'author_type'     => 'system',
				'author_id'       => null,
				'visibility'      => 'public' === $visibility ? 'public' : 'private',
				'kind'            => 'event',
				'event_type'      => substr( sanitize_key( $event_type ), 0, 40 ),
				'event_data'      => $data ? wp_json_encode( $data ) : null,
				'created_at'      => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET last_message_id = GREATEST(last_message_id, %d), updated_at = %s WHERE id = %d',
				Schema::table( 'conversations' ),
				$id,
				$now,
				$conversation_id
			)
		);
		return $id;
	}

	private static function after_insert( object $conversation, int $message_id, string $author_type, string $visibility, string $now ): void {
		global $wpdb;
		$table = Schema::table( 'conversations' );
		$id    = (int) $conversation->id;

		if ( 'visitor' === $author_type ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET last_message_id = GREATEST(last_message_id, %d), last_visitor_message_at = %s, last_activity_at = %s, updated_at = %s,
					status = IF(status = 'pending', 'open', status) WHERE id = %d",
					$table,
					$message_id,
					$now,
					$now,
					$now,
					$id
				)
			);
			// The visitor has obviously read everything up to their own message.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET visitor_last_read_id = GREATEST(visitor_last_read_id, %d) WHERE id = %d', $table, $message_id, $id ) );
			return;
		}

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET last_message_id = GREATEST(last_message_id, %d), last_activity_at = %s, updated_at = %s WHERE id = %d',
				$table,
				$message_id,
				$now,
				$now,
				$id
			)
		);
		if ( 'public' === $visibility ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_agent_message_at = %s WHERE id = %d', $table, $now, $id ) );
			// First human public reply; private notes and events never count.
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET first_response_at = %s WHERE id = %d AND first_response_at IS NULL', $table, $now, $id ) );
		}
	}

	/**
	 * Cursor-paginated messages.
	 *
	 * after_id: newer than the cursor, plus a short overlap window so messages
	 * committed slightly out of id order are not missed (client de-duplicates).
	 * before_id: older history, newest first internally, returned oldest first.
	 *
	 * @param string $audience visitor | agent.
	 * @return array{messages:object[],has_more:bool}
	 */
	public static function page( int $conversation_id, string $audience, ?int $after_id, ?int $before_id, int $limit = 50 ): array {
		global $wpdb;
		$table  = Schema::table( 'messages' );
		$limit  = max( 1, min( self::MAX_PAGE, $limit ) );
		$public = 'agent' !== $audience;
		$vis    = $public ? "AND visibility = 'public'" : '';

		if ( null !== $after_id ) {
			$rows     = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
				$wpdb->prepare(
					"SELECT * FROM %i WHERE conversation_id = %d {$vis} AND (id > %d OR created_at >= %s) ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $vis is a fixed literal.
					$table,
					$conversation_id,
					$after_id,
					Clock::ago( self::OVERLAP_SECONDS ),
					$limit + 1
				)
			);
			$has_more = count( $rows ) > $limit;
			return array(
				'messages' => array_slice( $rows, 0, $limit ),
				'has_more' => $has_more,
			);
		}

		if ( null !== $before_id ) {
			$rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
				$wpdb->prepare(
					"SELECT * FROM %i WHERE conversation_id = %d {$vis} AND id < %d ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$table,
					$conversation_id,
					$before_id,
					$limit + 1
				)
			);
		} else {
			$rows = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
				$wpdb->prepare(
					"SELECT * FROM %i WHERE conversation_id = %d {$vis} ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$table,
					$conversation_id,
					$limit + 1
				)
			);
		}
		$has_more = count( $rows ) > $limit;
		return array(
			'messages' => array_reverse( array_slice( $rows, 0, $limit ) ),
			'has_more' => $has_more,
		);
	}

	/**
	 * Shapes a message for an audience. Visitors never see agent ids, private
	 * rows (already excluded in SQL) or internal event data.
	 *
	 * @return array<string,mixed>
	 */
	/**
	 * @param array<int,array<int,array<string,mixed>>> $attachments Keyed by message id.
	 */
	public static function to_array( object $row, string $audience, ?object $contact = null, array $attachments = array() ): array {
		$is_event = 'event' === $row->kind;
		$out      = array(
			'id'          => (int) $row->id,
			'type'        => $is_event ? 'event' : ( 'note' === $row->kind ? 'note' : 'message' ),
			'author'      => array(
				'type' => $row->author_type,
				'name' => self::author_name( $row, $contact ),
			),
			'body'        => $is_event ? null : (string) $row->body,
			'attachments' => $attachments[ (int) $row->id ] ?? array(),
			'created_at'  => Text::iso( $row->created_at ),
		);

		if ( $is_event ) {
			$data         = json_decode( (string) $row->event_data, true );
			$data         = is_array( $data ) ? $data : array();
			$out['event'] = array( 'type' => $row->event_type ) + self::event_details( $data, $audience );
		}

		if ( 'agent' === $audience ) {
			$out['visibility'] = $row->visibility;
			$out['author_id']  = $row->author_id ? (int) $row->author_id : null;
			$out['client_ref'] = $row->client_ref;
		} elseif ( 'visitor' === $row->author_type ) {
			$out['client_ref'] = $row->client_ref;
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	private static function event_details( array $data, string $audience ): array {
		$out = array();
		if ( isset( $data['agent_id'] ) ) {
			$out['agent_name'] = self::agent_name( (int) $data['agent_id'] );
		}
		// The visitor's own request number, shown when a chat becomes a ticket.
		if ( isset( $data['ticket_number'] ) && is_string( $data['ticket_number'] ) ) {
			$out['ticket_number'] = $data['ticket_number'];
		}
		if ( 'agent' !== $audience ) {
			return $out; // Visitors get names only, never ids or who-did-what.
		}
		foreach ( array( 'agent_id', 'previous_id', 'by_id', 'team_id' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$out[ $key ] = (int) $data[ $key ];
			}
		}
		foreach ( array( 'from', 'to' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$out[ $key ] = (string) $data[ $key ];
			}
		}
		if ( isset( $data['rating'] ) ) {
			$out['rating'] = (int) $data['rating'];
		}
		return $out;
	}

	private static function author_name( object $row, ?object $contact ): string {
		if ( 'agent' === $row->author_type && $row->author_id ) {
			return self::agent_name( (int) $row->author_id );
		}
		if ( 'visitor' === $row->author_type ) {
			return $contact && '' !== $contact->name ? $contact->name : __( 'Visitor', 'softtara-live-chat' );
		}
		return '';
	}

	/** Forget a cached name after it changes. */
	public static function forget_agent_name( int $user_id ): void {
		unset( self::$agent_names[ $user_id ] );
	}

	public static function agent_name( int $user_id ): string {
		if ( ! isset( self::$agent_names[ $user_id ] ) ) {
			$agent = AgentDirectory::get( $user_id );
			$name  = $agent && '' !== $agent->display_name ? $agent->display_name : '';
			if ( '' === $name ) {
				$user = get_userdata( $user_id );
				$name = $user ? $user->display_name : __( 'Support', 'softtara-live-chat' );
			}
			self::$agent_names[ $user_id ] = $name;
		}
		return self::$agent_names[ $user_id ];
	}

	public static function unread_for_visitor( object $conversation ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE conversation_id = %d AND visibility = 'public' AND author_type <> 'visitor' AND kind <> 'event' AND id > %d",
				Schema::table( 'messages' ),
				(int) $conversation->id,
				(int) $conversation->visitor_last_read_id
			)
		);
	}

	public static function last_public( int $conversation_id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE conversation_id = %d AND visibility = 'public' AND kind <> 'event' ORDER BY id DESC LIMIT 1",
				Schema::table( 'messages' ),
				$conversation_id
			)
		);
		return $row ? $row : null;
	}
}
