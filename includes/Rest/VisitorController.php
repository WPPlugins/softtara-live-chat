<?php
/**
 * Visitor-facing chat API. Every conversation route checks that the chat
 * belongs to the contact resolved from the visitor's session; other chats
 * answer 404, so ids cannot be probed.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\VisitorIdentity;
use SoftTara\LiveChatSupport\Auth\VisitorSessions;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Services\Participants;
use SoftTara\LiveChatSupport\Services\Presence;
use SoftTara\LiveChatSupport\Services\Typing;
use SoftTara\LiveChatSupport\Support\ClientIp;
use SoftTara\LiveChatSupport\Support\RateLimiter;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class VisitorController extends Controller {

	public function register(): void {
		$perm = array( $this, 'visitor_permission' );

		register_rest_route(
			self::NS,
			'/visitor/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'status' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/identify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'identify' ),
				'permission_callback' => $perm,
				'args'                => array(
					'name'     => array(
						'type'      => 'string',
						'maxLength' => 120,
					),
					'email'    => array(
						'type'      => 'string',
						'maxLength' => 190,
					),
					'locale'   => array(
						'type'      => 'string',
						'maxLength' => 20,
					),
					'timezone' => array(
						'type'      => 'string',
						'maxLength' => 64,
					),
					'consent'  => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_conversations' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'start_conversation' ),
				'permission_callback' => $perm,
				'args'                => array(
					'message'    => array(
						'type'     => 'string',
						'required' => true,
					),
					'client_ref' => array(
						'type'      => 'string',
						'maxLength' => 64,
					),
					'context'    => array( 'type' => 'object' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_conversation' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations/(?P<id>\d+)/messages',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_messages' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg() + $this->cursor_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations/(?P<id>\d+)/messages',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'send_message' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg() + array(
					'body'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'client_ref' => array(
						'type'      => 'string',
						'maxLength' => 64,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations/(?P<id>\d+)/typing',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'typing' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg() + array(
					'typing' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations/(?P<id>\d+)/read',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'read' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg() + array(
					'message_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations/(?P<id>\d+)/transcript',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'transcript' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/visitor/conversations/(?P<id>\d+)/rating',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rate' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg() + array(
					'rating'  => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'maximum'  => 5,
						'required' => true,
					),
					'comment' => array(
						'type'      => 'string',
						'maxLength' => 2000,
						'default'   => '',
					),
				),
			)
		);
	}

	public function status(): \WP_REST_Response {
		$contact = VisitorIdentity::current_contact();
		$open    = $contact ? Conversations::find_open_for_contact( (int) $contact->id ) : null;
		return new \WP_REST_Response(
			array(
				'chat_enabled'         => (bool) Settings::get( 'chat_enabled' ),
				'agents_available'     => Presence::anyone_available(),
				'identified'           => (bool) $contact,
				'visitor'              => $contact ? array(
					'name'  => $contact->name,
					'email' => $contact->email,
				) : null,
				'open_conversation_id' => $open ? (int) $open->id : null,
				'requires'             => array(
					'name'  => (bool) Settings::get( 'prechat_name_required' ),
					'email' => (bool) Settings::get( 'prechat_email_required' ),
				),
				'max_message_length'   => (int) Settings::get( 'chat_max_message_length' ),
			)
		);
	}

	public function identify( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$contact = VisitorIdentity::identify(
			array(
				'name'     => (string) $request['name'],
				'email'    => (string) $request['email'],
				'locale'   => (string) $request['locale'],
				'timezone' => (string) $request['timezone'],
				'consent'  => (bool) $request['consent'],
			)
		);
		if ( is_wp_error( $contact ) ) {
			return $contact;
		}
		return new \WP_REST_Response(
			array(
				'visitor' => array(
					'name'  => $contact->name,
					'email' => $contact->email,
				),
			)
		);
	}

	public function list_conversations(): \WP_REST_Response|\WP_Error {
		$contact = VisitorIdentity::current_contact();
		if ( ! $contact ) {
			return new \WP_REST_Response( array( 'items' => array() ) );
		}
		global $wpdb;
		$rows  = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE contact_id = %d ORDER BY last_activity_at DESC LIMIT 20', Schema::table( 'conversations' ), (int) $contact->id )
		);
		$items = array();
		foreach ( $rows as $row ) {
			if ( 'spam' === $row->status ) {
				continue;
			}
			$last    = Messages::last_public( (int) $row->id );
			$items[] = $this->shape( $row ) + array(
				'preview' => $last ? Text::excerpt( $last->body, 100 ) : '',
			);
		}
		return new \WP_REST_Response( array( 'items' => $items ) );
	}

	public function start_conversation( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$contact = VisitorIdentity::current_contact();
		if ( ! $contact ) {
			return new \WP_Error( 'not_identified', __( 'Tell us your details before starting a chat.', 'softtara-live-chat' ), array( 'status' => 401 ) );
		}
		if ( ! RateLimiter::check( 'conversation_create', 'contact:' . $contact->id ) || ! RateLimiter::check( 'conversation_ip', ClientIp::subject() ) ) {
			return $this->rate_limited();
		}
		$context               = is_array( $request['context'] ) ? $request['context'] : array();
		$context['user_agent'] = (string) $request->get_header( 'user_agent' );
		$session               = VisitorSessions::current();

		$result = Conversations::start_from_visitor( $contact, $session ? (int) $session->id : null, (string) $request['message'], $request['client_ref'], $context );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response(
			array(
				'conversation' => $this->shape( $result['conversation'] ),
				'message'      => Messages::to_array( $result['message'], 'visitor', $contact ),
				'created'      => $result['created'],
			),
			$result['created'] ? 201 : 200
		);
	}

	public function get_conversation( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->owned( (int) $request['id'] );
		return is_wp_error( $conversation ) ? $conversation : new \WP_REST_Response( $this->shape( $conversation ) + array( 'agents_online' => Presence::anyone_online() ) );
	}

	/**
	 * Polling endpoint: messages plus typing and read state.
	 */
	public function list_messages( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->owned( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$page    = Messages::page(
			(int) $conversation->id,
			'visitor',
			null === $request['after_id'] ? null : (int) $request['after_id'],
			null === $request['before_id'] ? null : (int) $request['before_id'],
			(int) $request['limit']
		);
		$contact = VisitorIdentity::current_contact();
		$files   = Attachments::for_messages( 'conversation', array_map( static fn( $m ) => (int) $m->id, $page['messages'] ), 'visitor' );
		return new \WP_REST_Response(
			array(
				'conversation'  => $this->shape( $conversation ),
				'messages'      => array_map( static fn( $m ) => Messages::to_array( $m, 'visitor', $contact, $files ), $page['messages'] ),
				'has_more'      => $page['has_more'],
				'typing'        => array_map( array( Messages::class, 'agent_name' ), Typing::agents_typing( (int) $conversation->id ) ),
				'seen_up_to'    => Participants::agents_read_up_to( (int) $conversation->id ),
				'agents_online' => Presence::anyone_online(),
			)
		);
	}

	public function send_message( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->owned( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		if ( ! RateLimiter::check( 'message_send', 'contact:' . $conversation->contact_id ) ) {
			return $this->rate_limited();
		}
		$files = Attachments::validate( Attachments::from_request( $request->get_file_params() ) );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		if ( $files && ! RateLimiter::check( 'attachment_upload', 'contact:' . $conversation->contact_id ) ) {
			return $this->rate_limited();
		}
		$posted = Messages::post( $conversation, 'visitor', (int) $conversation->contact_id, (string) $request['body'], 'public', $request['client_ref'], $files );
		if ( is_wp_error( $posted ) ) {
			return $posted;
		}
		Typing::visitor( (int) $conversation->id, false );
		$stored = Attachments::for_messages( 'conversation', array( (int) $posted['message']->id ), 'visitor' );
		return new \WP_REST_Response(
			array(
				'message'   => Messages::to_array( $posted['message'], 'visitor', VisitorIdentity::current_contact(), $stored ),
				'duplicate' => $posted['duplicate'],
			),
			$posted['duplicate'] ? 200 : 201
		);
	}

	public function typing( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->owned( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		if ( in_array( $conversation->status, Conversations::ACTIVE, true ) ) {
			Typing::visitor( (int) $conversation->id, (bool) $request['typing'] );
		}
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	public function read( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->owned( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		Participants::visitor_mark_read( $conversation, (int) $request['message_id'] );
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	public function rate( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->owned( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$rated = Conversations::rate( $conversation, (int) $request['rating'], (string) $request['comment'] );
		return is_wp_error( $rated ) ? $rated : new \WP_REST_Response( $this->shape( $rated ) );
	}

	/**
	 * Emails the public transcript to the visitor's own address only, so the
	 * endpoint cannot be used to send mail to anyone else.
	 */
	public function transcript( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( ! Settings::get( 'chat_transcripts' ) ) {
			return new \WP_Error( 'transcripts_off', __( 'Chat copies by email are turned off on this site.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$conversation = $this->owned( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$contact = VisitorIdentity::current_contact();
		if ( ! $contact || ! is_email( $contact->email ) ) {
			return new \WP_Error( 'no_email', __( 'Add your email address to receive a copy of the chat.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		if ( ! RateLimiter::check( 'transcript_email', 'contact:' . $contact->id ) ) {
			return $this->rate_limited();
		}
		$text = \SoftTara\LiveChatSupport\Services\ChatTicketLinks::public_transcript( (int) $conversation->id, $contact );
		if ( '' === $text ) {
			return new \WP_Error( 'empty_chat', __( 'There is nothing to send yet.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$mail = \SoftTara\LiveChatSupport\Notifications\EmailTemplates::render(
			'chat_transcript',
			array(
				'customer_name' => '' !== $contact->name ? $contact->name : __( 'there', 'softtara-live-chat' ),
				'transcript'    => $text,
			)
		);
		$sent = \SoftTara\LiveChatSupport\Notifications\Mailer::send( 'chat_transcript', $contact->email, $mail['subject'], $mail['body'], 'conversation', (int) $conversation->id );
		if ( ! $sent ) {
			return new \WP_Error( 'mail_failed', __( 'The email could not be sent. Please try again later.', 'softtara-live-chat' ), array( 'status' => 502 ) );
		}
		return new \WP_REST_Response( array( 'sent_to' => self::mask_email( $contact->email ) ) );
	}

	private static function mask_email( string $email ): string {
		[ $user, $domain ] = array_pad( explode( '@', $email, 2 ), 2, '' );
		return substr( $user, 0, 1 ) . str_repeat( '•', max( 1, min( 6, strlen( $user ) - 1 ) ) ) . '@' . $domain;
	}

	/** @return object|\WP_Error */
	private function owned( int $id ) {
		$contact = VisitorIdentity::current_contact();
		if ( ! $contact ) {
			return self::not_found();
		}
		$conversation = Conversations::find( $id );
		if ( ! $conversation || (int) $conversation->contact_id !== (int) $contact->id || 'spam' === $conversation->status ) {
			return self::not_found();
		}
		return $conversation;
	}

	/** @return array<string,mixed> Fields safe to show the visitor. */
	private function shape( object $conversation ): array {
		$agents = array();
		foreach ( Participants::active( (int) $conversation->id ) as $p ) {
			$agents[] = Messages::agent_name( $p['user_id'] );
		}
		$active = in_array( $conversation->status, Conversations::ACTIVE, true );
		return array(
			'id'         => (int) $conversation->id,
			'status'     => $conversation->status,
			'waiting'    => 'queued' === $conversation->status,
			'is_offline' => (bool) $conversation->is_offline,
			'agents'     => $agents,
			'can_reply'  => $active,
			'can_rate'   => ! $active && null === $conversation->rating,
			'rating'     => null === $conversation->rating ? null : (int) $conversation->rating,
			'unread'     => Messages::unread_for_visitor( $conversation ),
			'created_at' => Text::iso( $conversation->created_at ),
		);
	}

	private function rate_limited(): \WP_Error {
		return new \WP_Error( 'rate_limited', __( 'You are sending too fast. Wait a moment and try again.', 'softtara-live-chat' ), array( 'status' => 429 ) );
	}
}
