<?php
/**
 * Ticket emails. Customers receive only public replies and status; private
 * notes, internal events and SLA details never leave for customers. Every
 * customer email carries the ticket number in the subject.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Notifications;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\TicketAccessTokens;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Services\PortalLinks;
use SoftTara\LiveChatSupport\Services\TicketCategories;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Services\Teams;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\RateLimiter;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketNotifier {

	/** Link that opens the request in the agent workspace. */
	public static function workspace_link( int $ticket_id ): string {
		return admin_url( 'admin.php?page=softtara-live-chat-tickets#ticket=' . $ticket_id );
	}

	public static function ticket_created( object $ticket, bool $notify_customer = true ): void {
		if ( $notify_customer ) {
			self::to_customer( $ticket, 'ticket_received', array() );
		}
		if ( $ticket->owner_id ) {
			return; // assigned() covers the owner.
		}
		$category = $ticket->category_id ? TicketCategories::find( (int) $ticket->category_id ) : null;
		$mail     = EmailTemplates::render(
			'agent_new_ticket',
			array(
				'ticket_number'  => $ticket->ticket_number,
				'subject'        => $ticket->subject,
				'customer_name'  => $ticket->requester_name,
				'customer_email' => $ticket->requester_email,
				'priority'       => Tickets::priority_label( $ticket->priority ),
				'category'       => $category ? $category->name : '-',
				'description'    => self::description( (int) $ticket->id ),
				'agent_link'     => self::workspace_link( (int) $ticket->id ),
			)
		);
		foreach ( self::unowned_recipients( $ticket, 'email_new_ticket' ) as $to ) {
			Mailer::send( 'ticket_new', $to, $mail['subject'], $mail['body'], 'ticket', (int) $ticket->id );
		}
	}

	public static function assigned( object $ticket, int $user_id, ?int $by_user_id ): void {
		if ( $by_user_id === $user_id || ! ChatNotifier::agent_pref( $user_id, 'email_assigned' ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$mail = EmailTemplates::render(
			'agent_assigned',
			array(
				'ticket_number' => $ticket->ticket_number,
				'subject'       => $ticket->subject,
				'customer_name' => $ticket->requester_name,
				'priority'      => Tickets::priority_label( $ticket->priority ),
				'due'           => self::due_text( $ticket->first_response_at ? $ticket->resolution_due_at : $ticket->first_response_due_at ),
				'agent_link'    => self::workspace_link( (int) $ticket->id ),
			)
		);
		Mailer::send( 'ticket_assigned', $user->user_email, $mail['subject'], $mail['body'], 'ticket', (int) $ticket->id );
	}

	public static function agent_replied( object $ticket, object $reply ): void {
		self::to_customer(
			$ticket,
			'ticket_reply',
			array(
				'agent_name' => $reply->author_id ? Messages::agent_name( (int) $reply->author_id ) : Mailer::site_name(),
				'reply'      => '' !== (string) $reply->body ? (string) $reply->body : __( '(files attached; open the request to see them)', 'softtara-live-chat' ),
			)
		);
	}

	public static function customer_replied( object $ticket, object $reply ): void {
		$mail  = EmailTemplates::render(
			'agent_customer_reply',
			array(
				'ticket_number' => $ticket->ticket_number,
				'subject'       => $ticket->subject,
				'customer_name' => $ticket->requester_name,
				'reply'         => (string) $reply->body,
				'agent_link'    => self::workspace_link( (int) $ticket->id ),
			)
		);
		$users = array();
		if ( $ticket->owner_id ) {
			$users[] = (int) $ticket->owner_id;
		}
		$users = array_unique( array_merge( $users, Tickets::followers( (int) $ticket->id ) ) );
		$sent  = false;
		foreach ( $users as $uid ) {
			if ( ! ChatNotifier::agent_pref( $uid, 'email_customer_reply' ) ) {
				continue;
			}
			$user = get_userdata( $uid );
			// At most one email per ticket per agent every 10 minutes.
			if ( $user && RateLimiter::attempt( 'notify_ticket_reply', $ticket->id . ':' . $uid, 1, 10 * MINUTE_IN_SECONDS ) ) {
				Mailer::send( 'ticket_customer_reply', $user->user_email, $mail['subject'], $mail['body'], 'ticket', (int) $ticket->id );
			}
			$sent = true;
		}
		if ( ! $sent ) {
			foreach ( self::unowned_recipients( $ticket, 'email_new_ticket' ) as $to ) {
				if ( RateLimiter::attempt( 'notify_ticket_reply', $ticket->id . ':' . md5( $to ), 1, 10 * MINUTE_IN_SECONDS ) ) {
					Mailer::send( 'ticket_customer_reply', $to, $mail['subject'], $mail['body'], 'ticket', (int) $ticket->id );
				}
			}
		}
	}

	public static function status_changed( object $ticket ): void {
		if ( Settings::get( 'ticket_notify_status_change' ) ) {
			self::to_customer( $ticket, 'ticket_status', array() );
		}
	}

	/**
	 * @param string $target first_response | resolution.
	 * @param string $kind   warning | breached.
	 */
	public static function sla( object $ticket, string $target, string $kind ): void {
		$what     = 'first_response' === $target ? __( 'first response', 'softtara-live-chat' ) : __( 'resolution', 'softtara-live-chat' );
		$headline = 'breached' === $kind
			/* translators: %s: first response or resolution */
			? sprintf( __( 'SLA missed: %s target has passed', 'softtara-live-chat' ), $what )
			/* translators: %s: first response or resolution */
			: sprintf( __( 'SLA warning: %s due soon', 'softtara-live-chat' ), $what );
		$mail       = EmailTemplates::render(
			'agent_sla',
			array(
				'ticket_number' => $ticket->ticket_number,
				'subject'       => $ticket->subject,
				'priority'      => Tickets::priority_label( $ticket->priority ),
				'due'           => self::due_text( 'first_response' === $target ? $ticket->first_response_due_at : $ticket->resolution_due_at ),
				'sla_headline'  => $headline,
				'agent_link'    => self::workspace_link( (int) $ticket->id ),
			)
		);
		$recipients = array();
		if ( $ticket->owner_id && ChatNotifier::agent_pref( (int) $ticket->owner_id, 'email_sla' ) ) {
			$user = get_userdata( (int) $ticket->owner_id );
			if ( $user ) {
				$recipients[] = $user->user_email;
			}
		}
		if ( 'breached' === $kind || ! $ticket->owner_id ) {
			$recipients = array_merge( $recipients, self::unowned_recipients( $ticket, 'email_sla' ) );
		}
		foreach ( array_unique( $recipients ) as $to ) {
			Mailer::send( 'ticket_sla_' . $kind, $to, $mail['subject'], $mail['body'], 'ticket', (int) $ticket->id );
		}
	}

	/**
	 * Emails the requester with a fresh access link.
	 *
	 * @param array<string,string> $extra
	 */
	private static function to_customer( object $ticket, string $template, array $extra ): void {
		if ( ! is_email( $ticket->requester_email ) || 'spam' === $ticket->status ) {
			return;
		}
		$link  = null;
		$token = TicketAccessTokens::issue( (int) $ticket->contact_id, (int) $ticket->id, TicketAccessTokens::PURPOSE_TICKET, (int) Settings::get( 'ticket_link_days' ) * DAY_IN_SECONDS );
		if ( $token ) {
			$link = PortalLinks::access_url( $token['token'] );
		}
		$link_line = $link
			/* translators: %s: link to the request */
			? sprintf( __( "View or reply to your request:\n%s", 'softtara-live-chat' ), $link )
			: __( 'Keep this ticket number for reference when you contact us.', 'softtara-live-chat' );
		$mail = EmailTemplates::render(
			$template,
			$extra + array(
				'customer_name' => '' !== $ticket->requester_name ? $ticket->requester_name : __( 'there', 'softtara-live-chat' ),
				'ticket_number' => $ticket->ticket_number,
				'subject'       => $ticket->subject,
				'status'        => Tickets::status_label( $ticket->status ),
				'link_line'     => $link_line,
			)
		);
		Mailer::send( 'ticket_' . $template, $ticket->requester_email, $mail['subject'], $mail['body'], 'ticket', (int) $ticket->id );
	}

	/**
	 * Who hears about tickets nobody owns: active team members who want it,
	 * otherwise the configured addresses (or the site admin).
	 *
	 * @return string[]
	 */
	private static function unowned_recipients( object $ticket, string $pref ): array {
		$emails = array();
		if ( $ticket->team_id ) {
			foreach ( Teams::member_ids( (int) $ticket->team_id ) as $uid ) {
				$agent = AgentDirectory::get( $uid );
				$user  = get_userdata( $uid );
				if ( $agent && (int) $agent->is_active && $user && ChatNotifier::agent_pref( $uid, $pref ) ) {
					$emails[] = $user->user_email;
				}
			}
		}
		if ( ! $emails ) {
			$list   = array_filter( array_map( 'trim', explode( ',', (string) Settings::get( 'ticket_notify_emails' ) ) ) );
			$emails = $list ? $list : array( (string) get_option( 'admin_email' ) );
		}
		return array_values( array_unique( array_filter( $emails, 'is_email' ) ) );
	}

	private static function description( int $ticket_id ): string {
		global $wpdb;
		return (string) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT body FROM %i WHERE ticket_id = %d AND kind = 'description' LIMIT 1",
				\SoftTara\LiveChatSupport\Database\Schema::table( 'ticket_replies' ),
				$ticket_id
			)
		);
	}

	private static function due_text( ?string $utc ): string {
		$ts = Clock::to_timestamp( $utc );
		return $ts ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '-';
	}
}
