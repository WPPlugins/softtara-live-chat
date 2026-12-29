<?php
/**
 * Ticket replies, private notes and events. A separate model from chat
 * messages, with its own status automation:
 *
 * - customer reply: waiting_customer or reopenable resolved → open; closed is final;
 * - first public agent reply sets first_response_at (descriptions and automatic
 *   receipts never count), then, by default, waiting_customer.
 *
 * Customer-facing reads filter visibility = 'public' in SQL.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Notifications\TicketNotifier;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketReplies {

	public const OVERLAP_SECONDS = 10;

	/**
	 * @param array<int,array<string,mixed>> $files Validated files (Attachments::validate).
	 * @return array{reply:object,duplicate:bool}|\WP_Error
	 */
	public static function post( object $ticket, string $author_type, ?int $author_id, string $raw_body, string $visibility = 'public', ?string $client_ref = null, array $files = array() ) {
		global $wpdb;
		if ( ! in_array( $author_type, array( 'customer', 'agent' ), true ) || ! in_array( $visibility, array( 'public', 'private' ), true ) || ( 'customer' === $author_type && 'public' !== $visibility ) ) {
			return new \WP_Error( 'invalid_reply', __( 'Invalid reply.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( 'customer' === $author_type ) {
			if ( 'spam' === $ticket->status ) {
				return new \WP_Error( 'not_found', __( 'Ticket not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
			}
			if ( 'closed' === $ticket->status || ( 'resolved' === $ticket->status && ! Tickets::customer_can_reopen( $ticket ) ) ) {
				return new \WP_Error( 'ticket_closed', __( 'This ticket is closed. Open a new ticket and mention this ticket number.', 'softtara-live-chat' ), array( 'status' => 409 ) );
			}
		}

		$body = Text::clean_body( $raw_body );
		if ( null === $body && ! $files ) {
			return new \WP_Error( 'empty_reply', __( 'Write a reply or attach a file before sending.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( null !== $body && Text::length( $body ) > (int) Settings::get( 'ticket_max_length' ) ) {
			return new \WP_Error( 'reply_too_long', __( 'The reply is too long.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$client_ref = Messages::clean_client_ref( $client_ref );
		$table      = Schema::table( 'ticket_replies' );
		$now        = Clock::now();

		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert(
			$table,
			array(
				'ticket_id'   => (int) $ticket->id,
				'author_type' => $author_type,
				'author_id'   => $author_id,
				'visibility'  => $visibility,
				'kind'        => 'private' === $visibility ? 'note' : 'text',
				'body'        => (string) $body,
				'client_ref'  => $client_ref,
				'created_at'  => $now,
			)
		);
		$wpdb->suppress_errors( $suppress );
		if ( ! $ok ) {
			if ( $client_ref && str_contains( (string) $wpdb->last_error, 'Duplicate' ) ) {
				$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ticket_id = %d AND client_ref = %s', $table, (int) $ticket->id, $client_ref ) );
				if ( $existing ) {
					return array(
						'reply'     => $existing,
						'duplicate' => true,
					);
				}
			}
			return new \WP_Error( 'send_failed', __( 'The reply could not be saved. Please try again.', 'softtara-live-chat' ), array( 'status' => 500 ) );
		}
		$reply_id = (int) $wpdb->insert_id;
		if ( $files ) {
			Attachments::store( 'ticket', (int) $ticket->id, $reply_id, $author_type, $author_id, $files );
		}

		self::after_insert( $ticket, $author_type, $author_id, $visibility, $now );
		$reply = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $reply_id ) );

		$fresh = Tickets::find( (int) $ticket->id );
		if ( ! $fresh ) {
			// Deleted a moment ago by someone else: the reply was saved; nobody to notify.
			$fresh = null;
		} elseif ( 'customer' === $author_type ) {
			TicketNotifier::customer_replied( $fresh, $reply );
		} elseif ( 'public' === $visibility ) {
			TicketNotifier::agent_replied( $fresh, $reply );
		}
		return array(
			'reply'     => $reply,
			'duplicate' => false,
		);
	}

	/**
	 * The ticket's opening message. Never counts as a response.
	 */
	public static function insert_description( object $ticket, string $body, string $author_type, ?int $author_id ): int {
		global $wpdb;
		$wpdb->insert(
			Schema::table( 'ticket_replies' ),
			array(
				'ticket_id'   => (int) $ticket->id,
				'author_type' => $author_type,
				'author_id'   => $author_id,
				'visibility'  => 'public',
				'kind'        => 'description',
				'body'        => $body,
				'created_at'  => $ticket->created_at,
			)
		);
		return (int) $wpdb->insert_id;
	}

	private static function after_insert( object $ticket, string $author_type, ?int $author_id, string $visibility, string $now ): void {
		global $wpdb;
		$table = Schema::table( 'tickets' );
		$id    = (int) $ticket->id;

		if ( 'customer' === $author_type ) {
			$wpdb->update(
				$table,
				array(
					'last_customer_reply_at' => $now,
					'last_activity_at'       => $now,
					'updated_at'             => $now,
				),
				array( 'id' => $id )
			);
			if ( in_array( $ticket->status, array( 'waiting_customer', 'resolved' ), true ) ) {
				Tickets::set_status( $id, 'open', 'customer', $author_id );
			}
			return;
		}
		$wpdb->update(
			$table,
			array(
				'last_activity_at' => $now,
				'updated_at'       => $now,
			),
			array( 'id' => $id )
		);
		if ( 'public' !== $visibility ) {
			return;
		}
		$wpdb->update( $table, array( 'last_agent_reply_at' => $now ), array( 'id' => $id ) );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET first_response_at = %s WHERE id = %d AND first_response_at IS NULL', $table, $now, $id ) );
		if ( 'waiting_customer' === Settings::get( 'ticket_status_after_reply' ) && in_array( $ticket->status, array( 'new', 'open', 'in_progress', 'waiting_staff' ), true ) ) {
			Tickets::set_status( $id, 'waiting_customer', 'system', $author_id );
		}
	}

	/**
	 * @param array<string,mixed> $data
	 */
	public static function event( int $ticket_id, string $event_type, array $data = array(), string $visibility = 'private' ): int {
		global $wpdb;
		$now = Clock::now();
		$wpdb->insert(
			Schema::table( 'ticket_replies' ),
			array(
				'ticket_id'   => $ticket_id,
				'author_type' => 'system',
				'visibility'  => 'public' === $visibility ? 'public' : 'private',
				'kind'        => 'event',
				'event_type'  => substr( sanitize_key( $event_type ), 0, 40 ),
				'event_data'  => $data ? wp_json_encode( $data ) : null,
				'created_at'  => $now,
			)
		);
		$wpdb->update( Schema::table( 'tickets' ), array( 'updated_at' => $now ), array( 'id' => $ticket_id ) );
		return (int) $wpdb->insert_id;
	}

	/**
	 * @param string $audience customer | agent.
	 * @return array{replies:object[],has_more:bool}
	 */
	public static function page( int $ticket_id, string $audience, ?int $after_id, ?int $before_id, int $limit = 50 ): array {
		global $wpdb;
		$table = Schema::table( 'ticket_replies' );
		$limit = max( 1, min( 100, $limit ) );
		$vis   = 'agent' === $audience ? '' : "AND visibility = 'public'";

		if ( null !== $after_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ticket_id = %d {$vis} AND (id > %d OR created_at >= %s) ORDER BY id ASC LIMIT %d", $table, $ticket_id, $after_id, Clock::ago( self::OVERLAP_SECONDS ), $limit + 1 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			return array(
				'replies'  => array_slice( $rows, 0, $limit ),
				'has_more' => count( $rows ) > $limit,
			);
		}
		if ( null !== $before_id ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ticket_id = %d {$vis} AND id < %d ORDER BY id DESC LIMIT %d", $table, $ticket_id, $before_id, $limit + 1 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE ticket_id = %d {$vis} ORDER BY id DESC LIMIT %d", $table, $ticket_id, $limit + 1 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
		}
		return array(
			'replies'  => array_reverse( array_slice( $rows, 0, $limit ) ),
			'has_more' => count( $rows ) > $limit,
		);
	}

	/**
	 * @param array<int,array<int,array<string,mixed>>> $attachments Keyed by reply id.
	 * @return array<string,mixed>
	 */
	public static function to_array( object $row, string $audience, object $ticket, array $attachments = array() ): array {
		$is_event = 'event' === $row->kind;
		$name     = '';
		if ( 'agent' === $row->author_type && $row->author_id ) {
			$name = Messages::agent_name( (int) $row->author_id );
		} elseif ( 'customer' === $row->author_type ) {
			$name = $ticket->requester_name;
		}
		$out = array(
			'id'          => (int) $row->id,
			'type'        => $is_event ? 'event' : ( 'note' === $row->kind ? 'note' : ( 'description' === $row->kind ? 'description' : 'reply' ) ),
			'author'      => array(
				'type' => $row->author_type,
				'name' => $name,
			),
			'body'        => $is_event ? null : (string) $row->body,
			'attachments' => $attachments[ (int) $row->id ] ?? array(),
			'created_at'  => Text::iso( $row->created_at ),
		);
		if ( $is_event ) {
			$data  = json_decode( (string) $row->event_data, true );
			$data  = is_array( $data ) ? $data : array();
			$event = array( 'type' => $row->event_type );
			if ( isset( $data['from'] ) && in_array( $data['from'], Tickets::STATUSES, true ) ) {
				$event['from'] = $data['from'];
			}
			if ( isset( $data['to'] ) && in_array( $data['to'], Tickets::STATUSES, true ) ) {
				$event['to']       = $data['to'];
				$event['to_label'] = Tickets::status_label( $data['to'] );
			}
			if ( 'agent' === $audience ) {
				foreach ( array( 'agent_id', 'previous_id', 'by_id', 'team_id' ) as $key ) {
					if ( isset( $data[ $key ] ) ) {
						$event[ $key ] = (int) $data[ $key ];
					}
				}
				if ( isset( $data['agent_id'] ) ) {
					$event['agent_name'] = Messages::agent_name( (int) $data['agent_id'] );
				}
				foreach ( array( 'target', 'conversation_id' ) as $key ) {
					if ( isset( $data[ $key ] ) ) {
						$event[ $key ] = $data[ $key ];
					}
				}
				if ( isset( $data['from'] ) && ! isset( $event['from'] ) ) {
					$event['from'] = (string) $data['from'];
				}
				if ( isset( $data['to'] ) && ! isset( $event['to'] ) ) {
					$event['to'] = (string) $data['to'];
				}
			}
			$out['event'] = $event;
		}
		if ( 'agent' === $audience ) {
			$out['visibility'] = $row->visibility;
			$out['author_id']  = $row->author_id ? (int) $row->author_id : null;
			$out['client_ref'] = $row->client_ref;
		} elseif ( 'customer' === $row->author_type ) {
			$out['client_ref'] = $row->client_ref;
		}
		return $out;
	}
}
