<?php
/**
 * Support ticket lifecycle. Independent of chat: own table, own statuses,
 * own replies; chats and tickets meet only through explicit links.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Notifications\TicketNotifier;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Tickets {

	public const STATUSES   = array( 'new', 'open', 'in_progress', 'waiting_customer', 'waiting_staff', 'resolved', 'closed', 'spam' );
	public const ACTIVE     = array( 'new', 'open', 'in_progress', 'waiting_customer', 'waiting_staff' );
	public const PRIORITIES = array( 'low', 'normal', 'high', 'urgent' );
	public const SOURCES    = array( 'form', 'portal', 'chat', 'agent' );


	private const TRANSITIONS = array(
		'new'              => array( 'open', 'in_progress', 'waiting_customer', 'waiting_staff', 'resolved', 'closed', 'spam' ),
		'open'             => array( 'in_progress', 'waiting_customer', 'waiting_staff', 'resolved', 'closed', 'spam' ),
		'in_progress'      => array( 'open', 'waiting_customer', 'waiting_staff', 'resolved', 'closed', 'spam' ),
		'waiting_customer' => array( 'open', 'in_progress', 'waiting_staff', 'resolved', 'closed', 'spam' ),
		'waiting_staff'    => array( 'open', 'in_progress', 'waiting_customer', 'resolved', 'closed', 'spam' ),
		'resolved'         => array( 'open', 'closed', 'spam' ),
		'closed'           => array( 'open', 'spam' ),
		'spam'             => array( 'new' ),
	);

	public static function status_label( string $status ): string {
		return array(
			'new'              => __( 'New', 'softtara-live-chat' ),
			'open'             => __( 'Open', 'softtara-live-chat' ),
			'in_progress'      => __( 'In progress', 'softtara-live-chat' ),
			'waiting_customer' => __( 'Waiting for your reply', 'softtara-live-chat' ),
			'waiting_staff'    => __( 'On hold', 'softtara-live-chat' ),
			'resolved'         => __( 'Resolved', 'softtara-live-chat' ),
			'closed'           => __( 'Closed', 'softtara-live-chat' ),
			'spam'             => __( 'Spam', 'softtara-live-chat' ),
		)[ $status ] ?? $status;
	}

	public static function priority_label( string $priority ): string {
		return array(
			'low'    => __( 'Low', 'softtara-live-chat' ),
			'normal' => __( 'Normal', 'softtara-live-chat' ),
			'high'   => __( 'High', 'softtara-live-chat' ),
			'urgent' => __( 'Urgent', 'softtara-live-chat' ),
		)[ $priority ] ?? $priority;
	}

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'tickets' ), $id ) );
		return $row ? $row : null;
	}

	/**
	 * Re-reads a support request after a change. Someone may have deleted it in the
	 * meantime; then callers get a clean "not found" instead of a fatal error.
	 *
	 * @return object|\WP_Error
	 */
	private static function reload( int $id ) {
		$row = self::find( $id );
		return $row ? $row : new \WP_Error( 'not_found', __( 'This support request no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
	}

	public static function find_by_number( string $number ): ?object {
		global $wpdb;
		$number = TicketNumbers::normalize( $number );
		if ( ! TicketNumbers::is_well_formed( $number ) ) {
			return null;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE ticket_number = %s', Schema::table( 'tickets' ), $number ) );
		return $row ? $row : null;
	}

	/**
	 * Creates a ticket with its description as the first reply.
	 *
	 * @param array{name?:string,email?:string,subject?:string,description?:string,category_id?:?int,priority?:?string,custom?:array,wp_user_id?:?int,form_id?:?int,idempotency_key?:mixed,team_id?:?int,notify_customer?:bool} $data Values from the request; each is validated here.
	 * @param string   $source     form | portal | chat | agent.
	 * @param int|null $actor_id   Agent creating it on the customer's behalf.
	 * @return array{ticket:object,created:bool,description_id?:int}|\WP_Error
	 */
	public static function create( array $data, string $source, ?int $actor_id = null ) {
		global $wpdb;
		if ( ! Settings::get( 'tickets_enabled' ) && 'agent' !== $source ) {
			return new \WP_Error( 'tickets_disabled', __( 'Support tickets are turned off.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$table = Schema::table( 'tickets' );
		$key   = isset( $data['idempotency_key'] ) && is_string( $data['idempotency_key'] ) && '' !== $data['idempotency_key']
			? hash( 'sha256', 'ticket|' . $data['idempotency_key'] )
			: null;
		if ( $key ) {
			$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE idempotency_key = %s', $table, $key ) );
			if ( $existing ) {
				return array(
					'ticket'  => $existing,
					'created' => false,
				);
			}
		}

		$email   = Contacts::normalize_email( $data['email'] ?? '' );
		$name    = Text::clean_line( $data['name'] ?? '', 190 );
		$subject = Text::clean_line( $data['subject'] ?? '', 255 );
		$body    = Text::clean_body( (string) ( $data['description'] ?? '' ) );
		if ( '' === $email || '' === $name || '' === $subject || null === $body ) {
			return new \WP_Error( 'invalid_ticket', __( 'Name, email, subject and description are required.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( Text::length( $body ) > (int) Settings::get( 'ticket_max_length' ) ) {
			return new \WP_Error( 'description_too_long', __( 'The description is too long.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$category_id = ! empty( $data['category_id'] ) && TicketCategories::is_active( (int) $data['category_id'] ) ? (int) $data['category_id'] : null;
		$category    = $category_id ? TicketCategories::find( $category_id ) : null;
		$priority    = in_array( $data['priority'] ?? null, self::PRIORITIES, true )
			? $data['priority']
			: ( $category && '' !== $category->default_priority ? $category->default_priority : (string) Settings::get( 'ticket_default_priority' ) );
		$team_id     = ! empty( $data['team_id'] ) ? (int) $data['team_id'] : ( $category && $category->default_team_id ? (int) $category->default_team_id : null );
		$wp_user_id  = ! empty( $data['wp_user_id'] ) ? (int) $data['wp_user_id'] : null;
		$contact_id  = self::resolve_contact( $name, $email, $wp_user_id );
		$now         = Clock::now();
		$deadlines   = Sla::deadlines( time(), $priority, $category_id );

		$ticket_id = 0;
		for ( $attempt = 0; $attempt < 4 && ! $ticket_id; $attempt++ ) {
			$suppress = $wpdb->suppress_errors( true );
			$ok       = $wpdb->insert(
				$table,
				array(
					'ticket_number'          => TicketNumbers::generate_unused(),
					'contact_id'             => $contact_id,
					'wp_user_id'             => $wp_user_id,
					'requester_name'         => $name,
					'requester_email'        => $email,
					'subject'                => $subject,
					'category_id'            => $category_id,
					'form_id'                => ! empty( $data['form_id'] ) ? (int) $data['form_id'] : null,
					'status'                 => 'new',
					'priority'               => $priority,
					'team_id'                => $team_id,
					'source'                 => in_array( $source, self::SOURCES, true ) ? $source : 'form',
					'custom_fields'          => ! empty( $data['custom'] ) ? wp_json_encode( $data['custom'] ) : null,
					'idempotency_key'        => $key,
					'first_response_due_at'  => $deadlines['first_response_due_at'],
					'resolution_due_at'      => $deadlines['resolution_due_at'],
					'last_customer_reply_at' => 'agent' === $source ? null : $now,
					'created_at'             => $now,
					'updated_at'             => $now,
					'last_activity_at'       => $now,
				)
			);
			$wpdb->suppress_errors( $suppress );
			if ( $ok ) {
				$ticket_id = (int) $wpdb->insert_id;
			} elseif ( $key && str_contains( (string) $wpdb->last_error, 'idempotency_key' ) ) {
				// A simultaneous retry created it first.
				$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE idempotency_key = %s', $table, $key ) );
				if ( $existing ) {
					return array(
						'ticket'  => $existing,
						'created' => false,
					);
				}
			} elseif ( ! str_contains( (string) $wpdb->last_error, 'ticket_number' ) ) {
				break; // Not a number collision; retrying will not help.
			}
		}
		if ( ! $ticket_id ) {
			return new \WP_Error( 'create_failed', __( 'Your request could not be saved. Please try again.', 'softtara-live-chat' ), array( 'status' => 500 ) );
		}

		$ticket = self::reload( $ticket_id );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$description_id = TicketReplies::insert_description( $ticket, $body, 'agent' === $source ? 'agent' : 'customer', 'agent' === $source ? $actor_id : $contact_id );
		AuditLog::record( 'ticket', $ticket_id, 'agent' === $source ? 'agent' : 'customer', 'agent' === $source ? $actor_id : $contact_id, 'created', null, $source );

		$owner = Routing::pick_ticket_agent( $team_id );
		if ( $owner ) {
			self::take_ownership( $ticket_id, $owner, 'system', null );
		}
		$ticket = self::reload( $ticket_id );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$notify = array_key_exists( 'notify_customer', $data ) ? (bool) $data['notify_customer'] : 'agent' !== $source;
		TicketNotifier::ticket_created( $ticket, $notify );
		return array(
			'ticket'         => $ticket,
			'created'        => true,
			'description_id' => $description_id,
		);
	}

	/**
	 * Picks the contact for a new ticket. A guest's typed email only reuses a
	 * contact whose email was previously verified through a ticket link.
	 */
	private static function resolve_contact( string $name, string $email, ?int $wp_user_id ): int {
		global $wpdb;
		if ( $wp_user_id ) {
			$contact = Contacts::find_by_user( $wp_user_id );
			if ( $contact ) {
				return (int) $contact->id;
			}
			return Contacts::create(
				array(
					'name'       => $name,
					'email'      => $email,
					'wp_user_id' => $wp_user_id,
				)
			);
		}
		$verified = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE email = %s AND email_verified_at IS NOT NULL AND wp_user_id IS NULL ORDER BY id ASC LIMIT 1',
				Schema::table( 'contacts' ),
				$email
			)
		);
		return $verified ? (int) $verified : Contacts::create(
			array(
				'name'  => $name,
				'email' => $email,
			)
		);
	}

	/** @return object|\WP_Error */
	public static function claim( int $ticket_id, int $user_id ) {
		$ticket = self::find( $ticket_id );
		if ( ! $ticket ) {
			return self::not_found();
		}
		if ( (int) $ticket->owner_id === $user_id ) {
			return $ticket;
		}
		if ( ! in_array( $ticket->status, self::ACTIVE, true ) ) {
			return new \WP_Error( 'not_claimable', __( 'Reopen the ticket before taking it.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$limit = self::over_limit( $user_id );
		if ( $limit ) {
			return $limit;
		}
		if ( ! self::take_ownership( $ticket_id, $user_id, 'agent', $user_id ) ) {
			$fresh = self::find( $ticket_id );
			if ( $fresh && (int) $fresh->owner_id === $user_id ) {
				return $fresh;
			}
			return new \WP_Error( 'already_claimed', __( 'Another agent has already taken this ticket.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		return self::reload( $ticket_id );
	}

	private static function take_ownership( int $ticket_id, int $user_id, string $actor_type, ?int $actor_id ): bool {
		global $wpdb;
		$now     = Clock::now();
		$updated = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET owner_id = %d, status = IF(status = 'new', 'open', status), updated_at = %s
				WHERE id = %d AND owner_id IS NULL AND status IN ('new','open','in_progress','waiting_customer','waiting_staff')",
				Schema::table( 'tickets' ),
				$user_id,
				$now,
				$ticket_id
			)
		);
		if ( 1 !== $updated ) {
			return false;
		}
		TicketReplies::event( $ticket_id, 'system' === $actor_type ? 'routed' : 'claimed', array( 'agent_id' => $user_id ) );
		AuditLog::record( 'ticket', $ticket_id, $actor_type, $actor_id, 'owner', null, $user_id );
		$ticket = self::find( $ticket_id );
		if ( $ticket ) {
			TicketNotifier::assigned( $ticket, $user_id, $actor_id );
		}
		return true;
	}

	/** @return object|\WP_Error */
	public static function assign( int $ticket_id, int $user_id, int $actor_id ) {
		global $wpdb;
		$ticket = self::find( $ticket_id );
		if ( ! $ticket ) {
			return self::not_found();
		}
		if ( (int) $ticket->owner_id === $user_id ) {
			return $ticket;
		}
		$valid = self::validate_assignee( $ticket, $user_id );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$previous = $ticket->owner_id ? (int) $ticket->owner_id : null;
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET owner_id = %d, status = IF(status = 'new', 'open', status), updated_at = %s WHERE id = %d",
				Schema::table( 'tickets' ),
				$user_id,
				Clock::now(),
				$ticket_id
			)
		);
		TicketReplies::event(
			$ticket_id,
			'assigned',
			array(
				'agent_id'    => $user_id,
				'previous_id' => $previous,
				'by_id'       => $actor_id,
			)
		);
		AuditLog::record( 'ticket', $ticket_id, 'agent', $actor_id, 'owner', $previous, $user_id );
		$ticket = self::reload( $ticket_id );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		TicketNotifier::assigned( $ticket, $user_id, $actor_id );
		return $ticket;
	}

	/** @return object|\WP_Error */
	public static function unassign( int $ticket_id, int $actor_id ) {
		global $wpdb;
		$ticket = self::find( $ticket_id );
		if ( ! $ticket ) {
			return self::not_found();
		}
		if ( ! $ticket->owner_id ) {
			return $ticket;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET owner_id = NULL, updated_at = %s WHERE id = %d', Schema::table( 'tickets' ), Clock::now(), $ticket_id ) );
		TicketReplies::event(
			$ticket_id,
			'unassigned',
			array(
				'previous_id' => (int) $ticket->owner_id,
				'by_id'       => $actor_id,
			)
		);
		AuditLog::record( 'ticket', $ticket_id, 'agent', $actor_id, 'owner', (int) $ticket->owner_id, null );
		return self::reload( $ticket_id );
	}

	/** @return object|\WP_Error */
	public static function transfer( int $ticket_id, ?int $team_id, int $actor_id ) {
		global $wpdb;
		$ticket = self::find( $ticket_id );
		if ( ! $ticket ) {
			return self::not_found();
		}
		if ( $team_id ) {
			$team = Teams::find( $team_id );
			if ( ! $team || 'active' !== $team->status ) {
				return new \WP_Error( 'invalid_team', __( 'Choose an active team.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
		}
		$table = Schema::table( 'tickets' );
		if ( $team_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET team_id = %d, owner_id = NULL, updated_at = %s WHERE id = %d', $table, $team_id, Clock::now(), $ticket_id ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET team_id = NULL, owner_id = NULL, updated_at = %s WHERE id = %d', $table, Clock::now(), $ticket_id ) );
		}
		TicketReplies::event(
			$ticket_id,
			'transferred',
			array(
				'team_id' => $team_id,
				'by_id'   => $actor_id,
			)
		);
		AuditLog::record( 'ticket', $ticket_id, 'agent', $actor_id, 'team', $ticket->team_id ? (int) $ticket->team_id : null, $team_id );
		if ( in_array( $ticket->status, self::ACTIVE, true ) ) {
			$owner = Routing::pick_ticket_agent( $team_id );
			if ( $owner ) {
				self::take_ownership( $ticket_id, $owner, 'system', null );
			}
		}
		return self::reload( $ticket_id );
	}

	/**
	 * @param string $actor_type agent | customer | system.
	 * @return object|\WP_Error
	 */
	public static function set_status( int $ticket_id, string $status, string $actor_type, ?int $actor_id ) {
		global $wpdb;
		$ticket = self::find( $ticket_id );
		if ( ! $ticket ) {
			return self::not_found();
		}
		$from = $ticket->status;
		if ( $from === $status ) {
			return $ticket;
		}
		if ( ! in_array( $status, self::TRANSITIONS[ $from ] ?? array(), true ) ) {
			return new \WP_Error( 'invalid_transition', __( 'That status change is not allowed.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$now    = Clock::now();
		$fields = array(
			'status'           => $status,
			'updated_at'       => $now,
			'last_activity_at' => $now,
		);
		if ( 'resolved' === $status ) {
			$fields['resolved_at'] = $now;
		}
		if ( 'closed' === $status ) {
			$fields['closed_at'] = $now;
			if ( ! $ticket->resolved_at ) {
				$fields['resolved_at'] = $now;
			}
		}
		$reopening = in_array( $from, array( 'resolved', 'closed' ), true ) && in_array( $status, self::ACTIVE, true );
		if ( $reopening ) {
			$fields['resolved_at']  = null;
			$fields['closed_at']    = null;
			$fields['reopen_count'] = (int) $ticket->reopen_count + 1;
		}
		$wpdb->update( Schema::table( 'tickets' ), $fields, array( 'id' => $ticket_id ) );
		Sla::on_status_change( $ticket, $from, $status );

		// Customers see status changes, except spam handling.
		$visibility = in_array( 'spam', array( $from, $status ), true ) ? 'private' : 'public';
		TicketReplies::event(
			$ticket_id,
			$reopening ? 'reopened' : 'status_changed',
			array(
				'from'  => $from,
				'to'    => $status,
				'by_id' => $actor_id,
			),
			$visibility
		);
		AuditLog::record( 'ticket', $ticket_id, $actor_type, $actor_id, 'status', $from, $status );

		$fresh = self::reload( $ticket_id );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		if ( 'agent' === $actor_type && in_array( $status, array( 'resolved', 'closed' ), true ) ) {
			TicketNotifier::status_changed( $fresh );
		}
		if ( 'spam' === $status ) {
			\SoftTara\LiveChatSupport\Auth\TicketAccessTokens::revoke_for_ticket( $ticket_id );
		}
		return $fresh;
	}

	/** @return object|\WP_Error */
	public static function set_priority( int $ticket_id, string $priority, int $actor_id ) {
		global $wpdb;
		$ticket = self::find( $ticket_id );
		if ( ! $ticket ) {
			return self::not_found();
		}
		if ( ! in_array( $priority, self::PRIORITIES, true ) ) {
			return new \WP_Error( 'invalid_priority', __( 'Choose low, normal, high or urgent.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( $priority === $ticket->priority ) {
			return $ticket;
		}
		$wpdb->update(
			Schema::table( 'tickets' ),
			array(
				'priority'   => $priority,
				'updated_at' => Clock::now(),
			),
			array( 'id' => $ticket_id )
		);
		AuditLog::record( 'ticket', $ticket_id, 'agent', $actor_id, 'priority', $ticket->priority, $priority );
		TicketReplies::event(
			$ticket_id,
			'priority_changed',
			array(
				'from'  => $ticket->priority,
				'to'    => $priority,
				'by_id' => $actor_id,
			)
		);
		$fresh = self::reload( $ticket_id );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		Sla::recalculate( $fresh );
		return self::reload( $ticket_id );
	}

	/** @return object|\WP_Error */
	public static function set_category( int $ticket_id, ?int $category_id, int $actor_id ) {
		global $wpdb;
		$ticket = self::find( $ticket_id );
		if ( ! $ticket ) {
			return self::not_found();
		}
		if ( $category_id && ! TicketCategories::is_active( $category_id ) ) {
			return new \WP_Error( 'invalid_category', __( 'Choose an active category.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$table = Schema::table( 'tickets' );
		if ( $category_id ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET category_id = %d, updated_at = %s WHERE id = %d', $table, $category_id, Clock::now(), $ticket_id ) );
		} else {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET category_id = NULL, updated_at = %s WHERE id = %d', $table, Clock::now(), $ticket_id ) );
		}
		AuditLog::record( 'ticket', $ticket_id, 'agent', $actor_id, 'category', $ticket->category_id ? (int) $ticket->category_id : null, $category_id );
		TicketReplies::event(
			$ticket_id,
			'category_changed',
			array(
				'to'    => (string) $category_id,
				'by_id' => $actor_id,
			)
		);
		$fresh = self::reload( $ticket_id );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		Sla::recalculate( $fresh );
		return self::reload( $ticket_id );
	}

	public static function follow( int $ticket_id, int $user_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (ticket_id, user_id, created_at) VALUES (%d, %d, %s)', Schema::table( 'ticket_followers' ), $ticket_id, $user_id, Clock::now() ) );
	}

	public static function unfollow( int $ticket_id, int $user_id ): void {
		global $wpdb;
		$wpdb->delete(
			Schema::table( 'ticket_followers' ),
			array(
				'ticket_id' => $ticket_id,
				'user_id'   => $user_id,
			)
		);
	}

	/** @return int[] */
	public static function followers( int $ticket_id ): array {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM %i WHERE ticket_id = %d', Schema::table( 'ticket_followers' ), $ticket_id ) ) );
	}

	public static function delete( int $ticket_id ): bool {
		global $wpdb;
		if ( ! self::find( $ticket_id ) ) {
			return false;
		}
		/** Fires before a ticket is removed, so attachments can be deleted. */
		do_action( 'softtara_slcs_ticket_deleting', $ticket_id );
		foreach ( array( 'ticket_replies', 'ticket_followers', 'conversation_ticket_links', 'ticket_access_tokens' ) as $table ) {
			$wpdb->delete( Schema::table( $table ), array( 'ticket_id' => $ticket_id ) );
		}
		Tags::detach_all( 'ticket', $ticket_id );
		AuditLog::delete_for_object( 'ticket', $ticket_id );
		$wpdb->delete( Schema::table( 'tickets' ), array( 'id' => $ticket_id ) );
		return true;
	}

	/** Can the customer still reopen this resolved ticket by replying? */
	public static function customer_can_reopen( object $ticket ): bool {
		if ( 'resolved' !== $ticket->status ) {
			return false;
		}
		$days = (int) Settings::get( 'ticket_reopen_days' );
		$at   = Clock::to_timestamp( $ticket->resolved_at );
		return $days > 0 && $at && time() - $at <= $days * DAY_IN_SECONDS;
	}

	public static function open_count_for( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE owner_id = %d AND status IN ('new','open','in_progress','waiting_customer','waiting_staff')",
				Schema::table( 'tickets' ),
				$user_id
			)
		);
	}

	public static function requeue_owned_by( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET owner_id = NULL, updated_at = %s WHERE owner_id = %d AND status IN ('new','open','in_progress','waiting_customer','waiting_staff')",
				Schema::table( 'tickets' ),
				Clock::now(),
				$user_id
			)
		);
	}

	/** @return true|\WP_Error */
	private static function validate_assignee( object $ticket, int $user_id ) {
		$agent = AgentDirectory::get( $user_id );
		if ( ! $agent || ! (int) $agent->is_active || ! user_can( $user_id, Capabilities::TICKET_REPLY ) ) {
			return new \WP_Error( 'invalid_assignee', __( 'That person cannot work on tickets.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( $ticket->team_id && ! Teams::is_member( (int) $ticket->team_id, $user_id ) && ! user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) ) {
			return new \WP_Error( 'assignee_not_in_team', __( 'That agent is not in the team this ticket belongs to.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$limit = self::over_limit( $user_id );
		return $limit ? $limit : true;
	}

	private static function over_limit( int $user_id ): ?\WP_Error {
		$agent = AgentDirectory::get( $user_id );
		if ( $agent && (int) $agent->max_tickets > 0 && self::open_count_for( $user_id ) >= (int) $agent->max_tickets ) {
			return new \WP_Error( 'workload_limit', __( 'That agent already has as many open tickets as their limit allows.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		return null;
	}

	private static function not_found(): \WP_Error {
		return new \WP_Error( 'not_found', __( 'Ticket not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
	}
}
