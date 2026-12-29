<?php
/**
 * Chat conversation lifecycle.
 *
 * Statuses: queued (waiting for an agent), open (an agent owns it), pending
 * (waiting on the visitor), resolved, closed, spam.
 *
 * Concurrency rules are enforced by the database, not by PHP checks:
 * - one open chat per visitor: open_lock is UNIQUE and holds the contact id
 *   while a chat is queued/open/pending;
 * - claiming: UPDATE ... WHERE owner_id IS NULL, then check affected rows.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Services;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\Capabilities;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Notifications\ChatNotifier;
use SoftTara\LiveChatSupport\Support\ClientIp;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;
use SoftTara\LiveChatSupport\Support\UserAgent;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class Conversations {

	public const ACTIVE     = array( 'queued', 'open', 'pending' );
	public const STATUSES   = array( 'queued', 'open', 'pending', 'resolved', 'closed', 'spam' );
	public const PRIORITIES = array( 'low', 'normal', 'high', 'urgent' );

	/** Allowed manual status changes. Claiming/assigning moves queued → open. */
	private const TRANSITIONS = array(
		'queued'   => array( 'resolved', 'closed', 'spam' ),
		'open'     => array( 'pending', 'resolved', 'closed', 'spam' ),
		'pending'  => array( 'open', 'resolved', 'closed', 'spam' ),
		'resolved' => array( 'open', 'closed', 'spam' ),
		'closed'   => array( 'open', 'spam' ),
		'spam'     => array( 'queued' ),
	);

	public static function find( int $id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'conversations' ), $id ) );
		return $row ? $row : null;
	}

	/**
	 * Re-reads a chat after a change. Someone may have deleted it in the
	 * meantime; then callers get a clean "not found" instead of a fatal error.
	 *
	 * @return object|\WP_Error
	 */
	private static function reload( int $id ) {
		$row = self::find( $id );
		return $row ? $row : new \WP_Error( 'not_found', __( 'This chat no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
	}

	public static function find_open_for_contact( int $contact_id ): ?object {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE contact_id = %d AND status IN ('queued','open','pending') ORDER BY id DESC LIMIT 1",
				Schema::table( 'conversations' ),
				$contact_id
			)
		);
		return $row ? $row : null;
	}

	/**
	 * Starts a chat from the visitor, or continues their open one.
	 *
	 * Works when no agent exists or is online: the chat is saved as queued and
	 * flagged as an offline message, and recipients are emailed.
	 *
	 * @param array<string,mixed> $context page_url, page_title, referrer, locale, timezone, user_agent.
	 * @return array{conversation:object,message:object,created:bool}|\WP_Error
	 */
	public static function start_from_visitor( object $contact, ?int $session_id, string $raw_body, ?string $client_ref, array $context = array() ) {
		global $wpdb;
		if ( ! Settings::get( 'chat_enabled' ) ) {
			return new \WP_Error( 'chat_disabled', __( 'Live chat is turned off.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$body = Messages::validate_body( $raw_body );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$one_open = (bool) Settings::get( 'chat_one_open_per_visitor' );

		if ( $one_open ) {
			$existing = self::find_open_for_contact( (int) $contact->id );
			if ( $existing ) {
				return self::continue_existing( $existing, $contact, $body, $client_ref );
			}
		}

		$available = Presence::anyone_available();
		$ua        = UserAgent::parse( (string) ( $context['user_agent'] ?? '' ) );
		$now       = Clock::now();
		$ip        = Settings::get( 'store_ip_address' ) ? inet_pton( ClientIp::get() ) : null;

		$suppress = $wpdb->suppress_errors( true );
		$ok       = $wpdb->insert(
			Schema::table( 'conversations' ),
			array(
				'contact_id'       => (int) $contact->id,
				'session_id'       => $session_id,
				'status'           => 'queued',
				'priority'         => 'normal',
				'source'           => 'widget',
				'is_offline'       => $available ? 0 : 1,
				'open_lock'        => $one_open ? (int) $contact->id : null,
				'subject'          => Text::excerpt( $body, 120 ),
				'page_url'         => esc_url_raw( (string) ( $context['page_url'] ?? '' ) ),
				'page_title'       => Text::clean_line( $context['page_title'] ?? '', 255 ),
				'referrer'         => esc_url_raw( (string) ( $context['referrer'] ?? '' ) ),
				'browser'          => $ua['browser'],
				'os'               => $ua['os'],
				'device'           => $ua['device'],
				'locale'           => Text::clean_line( $context['locale'] ?? '', 20 ),
				'timezone'         => Text::clean_line( $context['timezone'] ?? '', 64 ),
				'ip_address'       => false === $ip ? null : $ip,
				'created_at'       => $now,
				'updated_at'       => $now,
				'last_activity_at' => $now,
			)
		);
		$wpdb->suppress_errors( $suppress );

		if ( ! $ok ) {
			// A simultaneous request already opened a chat for this visitor.
			if ( $one_open && str_contains( (string) $wpdb->last_error, 'Duplicate' ) ) {
				$existing = self::find_open_for_contact( (int) $contact->id );
				if ( $existing ) {
					return self::continue_existing( $existing, $contact, $body, $client_ref );
				}
			}
			return new \WP_Error( 'create_failed', __( 'Your message could not be saved. Please try again.', 'softtara-live-chat' ), array( 'status' => 500 ) );
		}

		$conversation_id = (int) $wpdb->insert_id;
		$conversation    = self::reload( $conversation_id );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$posted = Messages::post( $conversation, 'visitor', (int) $contact->id, $body, 'public', $client_ref );
		if ( is_wp_error( $posted ) ) {
			return $posted;
		}
		AuditLog::record( 'conversation', $conversation_id, 'visitor', (int) $contact->id, 'created', null, $conversation->is_offline ? 'offline' : 'queued' );

		$owner = $available ? Routing::pick_agent( null ) : null;
		if ( $owner ) {
			self::take_ownership( $conversation_id, $owner, 'system', null );
		}

		$conversation = self::reload( $conversation_id );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		ChatNotifier::conversation_started( $conversation, $contact, $body );

		return array(
			'conversation' => $conversation,
			'message'      => $posted['message'],
			'created'      => true,
		);
	}

	/**
	 * @return array{conversation:object,message:object,created:bool}|\WP_Error
	 */
	private static function continue_existing( object $conversation, object $contact, string $body, ?string $client_ref ) {
		$posted = Messages::post( $conversation, 'visitor', (int) $contact->id, $body, 'public', $client_ref );
		if ( is_wp_error( $posted ) ) {
			return $posted;
		}
		$fresh = self::reload( (int) $conversation->id );
		if ( is_wp_error( $fresh ) ) {
			return $fresh;
		}
		return array(
			'conversation' => $fresh,
			'message'      => $posted['message'],
			'created'      => false,
		);
	}

	/**
	 * Race-safe claim of an unassigned chat.
	 *
	 * @return object|\WP_Error Updated conversation.
	 */
	public static function claim( int $conversation_id, int $user_id ) {
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		if ( (int) $conversation->owner_id === $user_id ) {
			return $conversation;
		}
		if ( ! in_array( $conversation->status, self::ACTIVE, true ) ) {
			return new \WP_Error( 'not_claimable', __( 'Only waiting or active chats can be claimed.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		if ( ! self::take_ownership( $conversation_id, $user_id, 'agent', $user_id ) ) {
			$fresh = self::find( $conversation_id );
			if ( $fresh && (int) $fresh->owner_id === $user_id ) {
				return $fresh;
			}
			return new \WP_Error( 'already_claimed', __( 'Another agent has already taken this chat.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		return self::reload( $conversation_id );
	}

	/**
	 * Conditional ownership write shared by routing and claiming.
	 * Returns false when someone else got there first.
	 */
	private static function take_ownership( int $conversation_id, int $user_id, string $actor_type, ?int $actor_id ): bool {
		global $wpdb;
		$now     = Clock::now();
		$updated = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET owner_id = %d, status = 'open', updated_at = %s, last_activity_at = %s
				WHERE id = %d AND owner_id IS NULL AND status IN ('queued','open','pending')",
				Schema::table( 'conversations' ),
				$user_id,
				$now,
				$now,
				$conversation_id
			)
		);
		if ( 1 !== $updated ) {
			return false;
		}
		$is_new = Participants::set_role( $conversation_id, $user_id, 'owner' );
		Messages::event( $conversation_id, 'system' === $actor_type ? 'routed' : 'claimed', array( 'agent_id' => $user_id ), 'private' );
		if ( $is_new ) {
			Messages::event( $conversation_id, 'agent_joined', array( 'agent_id' => $user_id ), 'public' );
		}
		AuditLog::record( 'conversation', $conversation_id, $actor_type, $actor_id, 'owner', null, $user_id );
		if ( 'system' === $actor_type ) {
			$conversation = self::find( $conversation_id );
			if ( $conversation ) {
				ChatNotifier::assigned( $conversation, $user_id, null );
			}
		}
		return true;
	}

	/**
	 * Hands a chat to a specific agent.
	 *
	 * @return object|\WP_Error
	 */
	public static function assign( int $conversation_id, int $target_user_id, int $actor_id ) {
		global $wpdb;
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		if ( ! in_array( $conversation->status, self::ACTIVE, true ) ) {
			return new \WP_Error( 'not_assignable', __( 'Reopen the chat before assigning it.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$valid = self::validate_assignee( $conversation, $target_user_id );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		$previous = $conversation->owner_id ? (int) $conversation->owner_id : null;
		if ( $previous === $target_user_id ) {
			return $conversation;
		}
		$now = Clock::now();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET owner_id = %d, status = IF(status = 'queued', 'open', status), updated_at = %s, last_activity_at = %s WHERE id = %d",
				Schema::table( 'conversations' ),
				$target_user_id,
				$now,
				$now,
				$conversation_id
			)
		);
		if ( $previous ) {
			Participants::set_role( $conversation_id, $previous, 'participant' );
		}
		$is_new = Participants::set_role( $conversation_id, $target_user_id, 'owner' );
		Messages::event(
			$conversation_id,
			'assigned',
			array(
				'agent_id'    => $target_user_id,
				'previous_id' => $previous,
				'by_id'       => $actor_id,
			),
			'private'
		);
		if ( $is_new ) {
			Messages::event( $conversation_id, 'agent_joined', array( 'agent_id' => $target_user_id ), 'public' );
		}
		AuditLog::record( 'conversation', $conversation_id, 'agent', $actor_id, 'owner', $previous, $target_user_id );
		$conversation = self::reload( $conversation_id );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		ChatNotifier::assigned( $conversation, $target_user_id, $actor_id );
		return $conversation;
	}

	/** @return object|\WP_Error */
	public static function unassign( int $conversation_id, int $actor_id ) {
		global $wpdb;
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		if ( ! $conversation->owner_id ) {
			return $conversation;
		}
		$now = Clock::now();
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET owner_id = NULL, status = IF(status IN ('open','pending'), 'queued', status), updated_at = %s WHERE id = %d",
				Schema::table( 'conversations' ),
				$now,
				$conversation_id
			)
		);
		Participants::set_role( $conversation_id, (int) $conversation->owner_id, 'participant' );
		Messages::event(
			$conversation_id,
			'unassigned',
			array(
				'previous_id' => (int) $conversation->owner_id,
				'by_id'       => $actor_id,
			),
			'private'
		);
		AuditLog::record( 'conversation', $conversation_id, 'agent', $actor_id, 'owner', (int) $conversation->owner_id, null );
		return self::reload( $conversation_id );
	}

	/**
	 * Moves a chat to a team (or to no team), back into the queue, then routes it.
	 *
	 * @return object|\WP_Error
	 */
	public static function transfer( int $conversation_id, ?int $team_id, int $actor_id ) {
		global $wpdb;
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		if ( ! in_array( $conversation->status, self::ACTIVE, true ) ) {
			return new \WP_Error( 'not_transferable', __( 'Reopen the chat before transferring it.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		if ( $team_id ) {
			$team = Teams::find( $team_id );
			if ( ! $team || 'active' !== $team->status ) {
				return new \WP_Error( 'invalid_team', __( 'Choose an active team.', 'softtara-live-chat' ), array( 'status' => 400 ) );
			}
		}
		$previous_owner = $conversation->owner_id ? (int) $conversation->owner_id : null;
		if ( $team_id ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET team_id = %d, owner_id = NULL, status = 'queued', updated_at = %s WHERE id = %d",
					Schema::table( 'conversations' ),
					$team_id,
					Clock::now(),
					$conversation_id
				)
			);
		} else {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET team_id = NULL, owner_id = NULL, status = 'queued', updated_at = %s WHERE id = %d",
					Schema::table( 'conversations' ),
					Clock::now(),
					$conversation_id
				)
			);
		}
		if ( $previous_owner ) {
			Participants::set_role( $conversation_id, $previous_owner, 'participant' );
		}
		Messages::event(
			$conversation_id,
			'transferred',
			array(
				'team_id' => $team_id,
				'by_id'   => $actor_id,
			),
			'private'
		);
		AuditLog::record( 'conversation', $conversation_id, 'agent', $actor_id, 'team', $conversation->team_id ? (int) $conversation->team_id : null, $team_id );

		$owner = Routing::pick_agent( $team_id );
		if ( $owner ) {
			self::take_ownership( $conversation_id, $owner, 'system', null );
		}
		return self::reload( $conversation_id );
	}

	/** @return object|\WP_Error */
	public static function join( int $conversation_id, int $user_id ) {
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		if ( Participants::role( $conversation_id, $user_id ) ) {
			return $conversation;
		}
		Participants::set_role( $conversation_id, $user_id, 'participant' );
		Messages::event( $conversation_id, 'agent_joined', array( 'agent_id' => $user_id ), 'public' );
		return self::reload( $conversation_id );
	}

	/** @return object|\WP_Error */
	public static function leave( int $conversation_id, int $user_id ) {
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		if ( (int) $conversation->owner_id === $user_id ) {
			return new \WP_Error( 'owner_cannot_leave', __( 'You own this chat. Assign it to someone else or return it to the queue first.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		Participants::leave( $conversation_id, $user_id );
		return self::reload( $conversation_id );
	}

	/**
	 * Manual status change by an agent (or the system).
	 *
	 * @return object|\WP_Error
	 */
	public static function set_status( int $conversation_id, string $status, string $actor_type, ?int $actor_id ) {
		global $wpdb;
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		$from = $conversation->status;
		if ( $from === $status ) {
			return $conversation;
		}
		if ( ! in_array( $status, self::TRANSITIONS[ $from ] ?? array(), true ) ) {
			return new \WP_Error( 'invalid_transition', __( 'That status change is not allowed.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}

		$table  = Schema::table( 'conversations' );
		$now    = Clock::now();
		$target = $status;
		// Reopening a chat without an owner puts it back in the queue.
		if ( 'open' === $status && ! $conversation->owner_id ) {
			$target = 'queued';
		}

		if ( in_array( $target, self::ACTIVE, true ) && ! in_array( $from, self::ACTIVE, true ) ) {
			// Reactivating: must take the visitor's open-chat lock again.
			$lock     = Settings::get( 'chat_one_open_per_visitor' ) ? (int) $conversation->contact_id : null;
			$suppress = $wpdb->suppress_errors( true );
			$ok       = false !== $wpdb->update(
				$table,
				array(
					'status'      => $target,
					'open_lock'   => $lock,
					'resolved_at' => null,
					'closed_at'   => null,
					'updated_at'  => $now,
				),
				array( 'id' => $conversation_id )
			);
			$wpdb->suppress_errors( $suppress );
			if ( ! $ok ) {
				return new \WP_Error( 'visitor_has_open_chat', __( 'This visitor already has another open chat. Close that one first.', 'softtara-live-chat' ), array( 'status' => 409 ) );
			}
		} else {
			$fields = array(
				'status'     => $target,
				'updated_at' => $now,
			);
			if ( ! in_array( $target, self::ACTIVE, true ) ) {
				$fields['open_lock'] = null;
			}
			if ( 'resolved' === $target ) {
				$fields['resolved_at'] = $now;
			}
			if ( 'closed' === $target ) {
				$fields['closed_at'] = $now;
				if ( ! $conversation->resolved_at ) {
					$fields['resolved_at'] = $now;
				}
			}
			$wpdb->update( $table, $fields, array( 'id' => $conversation_id ) );
		}

		$public = array( 'resolved', 'closed' );
		if ( in_array( $target, $public, true ) ) {
			Messages::event( $conversation_id, 'conversation_' . $target, array(), 'public' );
		} elseif ( ! in_array( $from, self::ACTIVE, true ) && in_array( $target, self::ACTIVE, true ) ) {
			Messages::event( $conversation_id, 'conversation_reopened', array(), 'public' );
		} else {
			Messages::event(
				$conversation_id,
				'status_changed',
				array(
					'from'  => $from,
					'to'    => $target,
					'by_id' => $actor_id,
				),
				'private'
			);
		}
		AuditLog::record( 'conversation', $conversation_id, $actor_type, $actor_id, 'status', $from, $target );
		return self::reload( $conversation_id );
	}

	/** @return object|\WP_Error */
	public static function set_priority( int $conversation_id, string $priority, int $actor_id ) {
		global $wpdb;
		$conversation = self::find( $conversation_id );
		if ( ! $conversation ) {
			return self::not_found();
		}
		if ( ! in_array( $priority, self::PRIORITIES, true ) ) {
			return new \WP_Error( 'invalid_priority', __( 'Choose low, normal, high or urgent.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( $conversation->priority !== $priority ) {
			$wpdb->update(
				Schema::table( 'conversations' ),
				array(
					'priority'   => $priority,
					'updated_at' => Clock::now(),
				),
				array( 'id' => $conversation_id )
			);
			AuditLog::record( 'conversation', $conversation_id, 'agent', $actor_id, 'priority', $conversation->priority, $priority );
		}
		return self::reload( $conversation_id );
	}

	/** @return object|\WP_Error */
	public static function rate( object $conversation, int $rating, string $comment ) {
		global $wpdb;
		if ( ! in_array( $conversation->status, array( 'resolved', 'closed' ), true ) ) {
			return new \WP_Error( 'not_rateable', __( 'You can rate the chat once it has been resolved.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		if ( $rating < 1 || $rating > 5 ) {
			return new \WP_Error( 'invalid_rating', __( 'Choose a rating from 1 to 5.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$now     = Clock::now();
		$updated = (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET rating = %d, rating_comment = %s, rated_at = %s, updated_at = %s WHERE id = %d AND rating IS NULL',
				Schema::table( 'conversations' ),
				$rating,
				sanitize_textarea_field( substr( $comment, 0, 2000 ) ),
				$now,
				$now,
				(int) $conversation->id
			)
		);
		if ( 1 !== $updated ) {
			return new \WP_Error( 'already_rated', __( 'This chat has already been rated.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		Messages::event( (int) $conversation->id, 'rating_submitted', array( 'rating' => $rating ), 'private' );
		return self::reload( (int) $conversation->id );
	}

	/**
	 * Permanently deletes a chat and everything attached to it.
	 */
	public static function delete( int $conversation_id ): bool {
		global $wpdb;
		if ( ! self::find( $conversation_id ) ) {
			return false;
		}
		foreach ( array( 'messages', 'conversation_participants', 'conversation_ticket_links' ) as $table ) {
			$wpdb->delete( Schema::table( $table ), array( 'conversation_id' => $conversation_id ) );
		}
		Tags::detach_all( 'conversation', $conversation_id );
		AuditLog::delete_for_object( 'conversation', $conversation_id );
		/**
		 * Fires before a conversation row is removed, so attachments can be deleted.
		 */
		do_action( 'softtara_slcs_conversation_deleting', $conversation_id );
		$wpdb->delete( Schema::table( 'conversations' ), array( 'id' => $conversation_id ) );
		return true;
	}

	/** Closes chats resolved more than N days ago (daily cron). */
	public static function autoclose(): int {
		global $wpdb;
		$days = (int) Settings::get( 'chat_autoclose_days' );
		if ( $days <= 0 ) {
			return 0;
		}
		$now = Clock::now();
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET status = 'closed', closed_at = %s, updated_at = %s, open_lock = NULL WHERE status = 'resolved' AND resolved_at < %s",
				Schema::table( 'conversations' ),
				$now,
				$now,
				Clock::ago( $days * DAY_IN_SECONDS )
			)
		);
	}

	/** Returns an agent's active chats to the queue (used when an agent is removed). */
	public static function requeue_owned_by( int $user_id ): int {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET owner_id = NULL, status = 'queued', updated_at = %s WHERE owner_id = %d AND status IN ('open','pending')",
				Schema::table( 'conversations' ),
				Clock::now(),
				$user_id
			)
		);
	}

	/** @return true|\WP_Error */
	private static function validate_assignee( object $conversation, int $user_id ) {
		$agent = AgentDirectory::get( $user_id );
		if ( ! $agent || ! (int) $agent->is_active || ! user_can( $user_id, Capabilities::CHAT_REPLY ) ) {
			return new \WP_Error( 'invalid_assignee', __( 'That person cannot answer chats.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( $conversation->team_id && ! Teams::is_member( (int) $conversation->team_id, $user_id ) && ! user_can( $user_id, Capabilities::SCOPE_ALL_TEAMS ) ) {
			return new \WP_Error( 'assignee_not_in_team', __( 'That agent is not in the team this chat belongs to.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		return true;
	}

	private static function not_found(): \WP_Error {
		return new \WP_Error( 'not_found', __( 'Chat not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
	}
}
