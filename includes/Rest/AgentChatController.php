<?php
/**
 * Agent chat API. Route permissions check the capability; each handler then
 * checks team scope for the specific chat (out-of-scope chats answer 404).
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\AuditLog;
use SoftTara\LiveChatSupport\Services\ChatTicketLinks;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Services\Contacts;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Services\Inbox;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Services\Participants;
use SoftTara\LiveChatSupport\Services\Tags;
use SoftTara\LiveChatSupport\Services\Typing;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

final class AgentChatController extends Controller {

	public function register(): void {
		$base = '/agent/conversations';
		$one  = $base . '/(?P<id>\d+)';

		register_rest_route(
			self::NS,
			$base,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $this->needs( Caps::CHAT_VIEW ),
				'args'                => array(
					'view'        => array(
						'type'    => 'string',
						'enum'    => Inbox::VIEWS,
						'default' => 'all',
					),
					'team_id'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'priority'    => array(
						'type' => 'string',
						'enum' => Conversations::PRIORITIES,
					),
					'q'           => array(
						'type'      => 'string',
						'maxLength' => 100,
					),
					'sort'        => array(
						'type'    => 'string',
						'enum'    => Inbox::SORTS,
						'default' => 'activity',
					),
					'page'        => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page'    => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 25,
					),
					'fingerprint' => array(
						'type'      => 'string',
						'maxLength' => 32,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/agent/summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'summary' ),
				'permission_callback' => $this->needs( Caps::CHAT_VIEW ),
			)
		);
		register_rest_route(
			self::NS,
			$one,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'show' ),
				'permission_callback' => $this->needs( Caps::CHAT_VIEW ),
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			$one,
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'destroy' ),
				'permission_callback' => $this->needs( Caps::CHAT_DELETE ),
				'args'                => $this->id_arg() + array(
					'confirm' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			$one . '/messages',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'messages' ),
				'permission_callback' => $this->needs( Caps::CHAT_VIEW ),
				'args'                => $this->id_arg() + $this->cursor_args(),
			)
		);
		register_rest_route(
			self::NS,
			$one . '/messages',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'send' ),
				'permission_callback' => $this->needs( Caps::CHAT_VIEW ),
				'args'                => $this->id_arg() + array(
					'body'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'visibility' => array(
						'type'    => 'string',
						'enum'    => array( 'public', 'private' ),
						'default' => 'public',
					),
					'client_ref' => array(
						'type'      => 'string',
						'maxLength' => 64,
					),
				),
			)
		);

		$actions = array(
			'transcript' => array( Caps::CHAT_REPLY, array() ),
			'claim'      => array( Caps::CHAT_ASSIGN, array() ),
			'assign'     => array(
				Caps::CHAT_ASSIGN,
				array(
					'user_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			),
			'unassign'   => array( Caps::CHAT_ASSIGN, array() ),
			'transfer'   => array(
				Caps::CHAT_ASSIGN,
				array(
					'team_id' => array(
						'type'    => array( 'integer', 'null' ),
						'minimum' => 1,
					),
				),
			),
			'join'       => array( Caps::CHAT_REPLY, array() ),
			'leave'      => array( Caps::CHAT_VIEW, array() ),
			'status'     => array(
				Caps::CHAT_REPLY,
				array(
					'status' => array(
						'type'     => 'string',
						'enum'     => Conversations::STATUSES,
						'required' => true,
					),
				),
			),
			'priority'   => array(
				Caps::CHAT_REPLY,
				array(
					'priority' => array(
						'type'     => 'string',
						'enum'     => Conversations::PRIORITIES,
						'required' => true,
					),
				),
			),
			'tags'       => array(
				Caps::CHAT_REPLY,
				array(
					'add'    => array(
						'type'    => 'array',
						'items'   => array(
							'type'      => 'string',
							'maxLength' => 80,
						),
						'default' => array(),
					),
					'remove' => array(
						'type'    => 'array',
						'items'   => array(
							'type'      => 'string',
							'maxLength' => 80,
						),
						'default' => array(),
					),
				),
			),
			'typing'     => array(
				Caps::CHAT_REPLY,
				array(
					'typing' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			),
			'read'       => array(
				Caps::CHAT_VIEW,
				array(
					'message_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			),
		);
		foreach ( $actions as $action => [ $cap, $args ] ) {
			register_rest_route(
				self::NS,
				$one . '/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'action_' . $action ),
					'permission_callback' => $this->needs( $cap ),
					'args'                => $this->id_arg() + $args,
				)
			);
		}
	}

	/**
	 * Emails the visitor a copy of their chat (public messages only; the shared
	 * builder never includes private notes). Rate-limited per chat.
	 */
	public function action_transcript( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$contact = Contacts::find( (int) $conversation->contact_id );
		if ( ! $contact || ! is_email( $contact->email ) ) {
			return new \WP_Error( 'no_email', __( 'The visitor gave no email address.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		if ( ! \SoftTara\LiveChatSupport\Support\RateLimiter::check( 'transcript_email', 'conversation:' . (int) $conversation->id ) ) {
			return new \WP_Error( 'rate_limited', __( 'A copy was sent several times recently. Try again later.', 'softtara-live-chat' ), array( 'status' => 429 ) );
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
		if ( ! \SoftTara\LiveChatSupport\Notifications\Mailer::send( 'chat_transcript', $contact->email, $mail['subject'], $mail['body'], 'conversation', (int) $conversation->id ) ) {
			return new \WP_Error( 'mail_failed', __( 'The email could not be sent. Check that this site can send mail.', 'softtara-live-chat' ), array( 'status' => 502 ) );
		}
		Messages::event( (int) $conversation->id, 'transcript_sent', array( 'agent_id' => get_current_user_id() ), 'private' );
		return new \WP_REST_Response( array( 'sent_to' => $contact->email ) );
	}

	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Inbox::query(
			get_current_user_id(),
			array(
				'view'     => $request['view'],
				'team_id'  => $request['team_id'],
				'priority' => $request['priority'],
				'q'        => $request['q'],
				'sort'     => $request['sort'],
				'page'     => $request['page'],
				'per_page' => $request['per_page'],
			)
		);
		if ( $request['fingerprint'] && hash_equals( $result['fingerprint'], (string) $request['fingerprint'] ) ) {
			return new \WP_REST_Response(
				array(
					'changed'     => false,
					'fingerprint' => $result['fingerprint'],
				)
			);
		}
		return new \WP_REST_Response( array( 'changed' => true ) + $result );
	}

	/**
	 * Counts for the view tabs and the newest waiting / unread chats, in one
	 * request, so the workspace can update badges and alerts cheaply.
	 */
	public function summary(): \WP_REST_Response {
		$me     = get_current_user_id();
		$queued = Inbox::query(
			$me,
			array(
				'view'     => 'queued',
				'sort'     => 'newest',
				'per_page' => 5,
			)
		);
		$unread = Inbox::query(
			$me,
			array(
				'view'     => 'unread',
				'sort'     => 'activity',
				'per_page' => 5,
			)
		);
		$mine   = Inbox::query(
			$me,
			array(
				'view'     => 'mine',
				'per_page' => 1,
			)
		);
		// The name only: never the email address, which is a contact detail.
		$slim   = static fn( $i ) => array(
			'id'            => $i['id'],
			'name'          => '' !== $i['contact']['name'] ? $i['contact']['name'] : self::visitor_label( (int) $i['id'] ),
			'preview'       => $i['preview'],
			'owner_id'      => $i['owner'] ? $i['owner']['id'] : null,
			'last_activity' => $i['last_activity'],
		);
		return new \WP_REST_Response(
			array(
				'counts' => array(
					'queued' => $queued['total'],
					'unread' => $unread['total'],
					'mine'   => $mine['total'],
				),
				'queued' => array_map( $slim, $queued['items'] ),
				'unread' => array_map( $slim, $unread['items'] ),
			)
		);
	}

	private static function visitor_label( int $id ): string {
		/* translators: %d: chat number */
		return sprintf( __( 'Visitor #%d', 'softtara-live-chat' ), $id );
	}

	public function show( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->visible( (int) $request['id'] );
		return is_wp_error( $conversation ) ? $conversation : new \WP_REST_Response( $this->detail( $conversation ) );
	}

	public function messages( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$id      = (int) $conversation->id;
		$page    = Messages::page( $id, 'agent', null === $request['after_id'] ? null : (int) $request['after_id'], null === $request['before_id'] ? null : (int) $request['before_id'], (int) $request['limit'] );
		$contact = Contacts::find( (int) $conversation->contact_id );
		$me      = get_current_user_id();
		$files   = Attachments::for_messages( 'conversation', array_map( static fn( $m ) => (int) $m->id, $page['messages'] ), 'agent' );
		return new \WP_REST_Response(
			array(
				'status'             => $conversation->status,
				'owner_id'           => $conversation->owner_id ? (int) $conversation->owner_id : null,
				'messages'           => array_map( static fn( $m ) => Messages::to_array( $m, 'agent', $contact, $files ), $page['messages'] ),
				'has_more'           => $page['has_more'],
				'visitor_typing'     => Typing::is_visitor_typing( $id ),
				'agents_typing'      => array_map( array( Messages::class, 'agent_name' ), Typing::agents_typing( $id, $me ) ),
				'visitor_read_up_to' => (int) $conversation->visitor_last_read_id,
			)
		);
	}

	public function send( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$me      = get_current_user_id();
		$private = 'private' === $request['visibility'];
		if ( ! current_user_can( $private ? Caps::CHAT_NOTE : Caps::CHAT_REPLY ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You do not have permission to do that.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		if ( ! $private ) {
			if ( ! in_array( $conversation->status, Conversations::ACTIVE, true ) ) {
				return new \WP_Error( 'conversation_closed', __( 'Reopen the chat before replying. You can still add private notes.', 'softtara-live-chat' ), array( 'status' => 409 ) );
			}
			// Replying to an unassigned chat takes it, so two agents do not answer at once.
			if ( ! $conversation->owner_id && Settings::get( 'chat_reply_claims_unassigned' ) && current_user_can( Caps::CHAT_ASSIGN ) ) {
				Conversations::claim( (int) $conversation->id, $me );
			}
			if ( ! Participants::role( (int) $conversation->id, $me ) ) {
				Conversations::join( (int) $conversation->id, $me );
			}
			$conversation = Conversations::find( (int) $conversation->id );
			if ( ! $conversation ) {
				return self::not_found();
			}
		}
		$files = Attachments::validate( Attachments::from_request( $request->get_file_params() ) );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		$posted = Messages::post( $conversation, 'agent', $me, (string) $request['body'], $private ? 'private' : 'public', $request['client_ref'], $files );
		if ( is_wp_error( $posted ) ) {
			return $posted;
		}
		Typing::agent( (int) $conversation->id, $me, false );
		Participants::mark_read( (int) $conversation->id, $me, (int) $posted['message']->id );
		$stored = Attachments::for_messages( 'conversation', array( (int) $posted['message']->id ), 'agent' );
		return new \WP_REST_Response(
			array(
				'message'   => Messages::to_array( $posted['message'], 'agent', Contacts::find( (int) $conversation->contact_id ), $stored ),
				'duplicate' => $posted['duplicate'],
			),
			$posted['duplicate'] ? 200 : 201
		);
	}

	public function destroy( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( true !== $request['confirm'] ) {
			return new \WP_Error( 'confirm_required', __( 'Confirm that you want to delete this chat permanently.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$conversation = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		Conversations::delete( (int) $conversation->id );
		return new \WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => (int) $conversation->id,
			)
		);
	}

	public function action_claim( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::claim( (int) $c->id, $me ) );
	}

	public function action_assign( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::assign( (int) $c->id, (int) $r['user_id'], $me ) );
	}

	public function action_unassign( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::unassign( (int) $c->id, $me ) );
	}

	public function action_transfer( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::transfer( (int) $c->id, $r['team_id'] ? (int) $r['team_id'] : null, $me ) );
	}

	public function action_join( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::join( (int) $c->id, $me ) );
	}

	public function action_leave( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::leave( (int) $c->id, $me ) );
	}

	public function action_status( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::set_status( (int) $c->id, (string) $r['status'], 'agent', $me ) );
	}

	public function action_priority( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $c, $me ) => Conversations::set_priority( (int) $c->id, (string) $r['priority'], $me ) );
	}

	public function action_tags( \WP_REST_Request $r ) {
		return $this->act(
			$r,
			static function ( $c, $me ) use ( $r ) {
				Tags::apply( 'conversation', (int) $c->id, (array) $r['add'], (array) $r['remove'] );
				AuditLog::record( 'conversation', (int) $c->id, 'agent', $me, 'tags', null, Tags::for_object( 'conversation', (int) $c->id ) );
				return Conversations::find( (int) $c->id );
			}
		);
	}

	public function action_typing( \WP_REST_Request $r ) {
		$conversation = $this->visible( (int) $r['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		Typing::agent( (int) $conversation->id, get_current_user_id(), (bool) $r['typing'] );
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	public function action_read( \WP_REST_Request $r ) {
		$conversation = $this->visible( (int) $r['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		Participants::mark_read( (int) $conversation->id, get_current_user_id(), min( (int) $r['message_id'], (int) $conversation->last_message_id ) );
		return new \WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Runs a state-changing action on a chat the agent can see, then returns its detail.
	 */
	private function act( \WP_REST_Request $request, callable $operation ): \WP_REST_Response|\WP_Error {
		$conversation = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $conversation ) ) {
			return $conversation;
		}
		$result = $operation( $conversation, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$fresh = Conversations::find( (int) $conversation->id );
		if ( ! $fresh ) {
			return self::not_found();
		}
		return new \WP_REST_Response( $this->detail( $fresh ) );
	}

	/** @return object|\WP_Error */
	private function visible( int $id ) {
		$conversation = Conversations::find( $id );
		if ( ! $conversation || ! AgentScope::can_view_conversation( get_current_user_id(), $conversation ) ) {
			return self::not_found();
		}
		return $conversation;
	}

	/** @return array<string,mixed> */
	private function detail( object $c ): array {
		$contact = Contacts::find( (int) $c->contact_id );
		$out     = array(
			'id'                => (int) $c->id,
			'status'            => $c->status,
			'priority'          => $c->priority,
			'source'            => $c->source,
			'is_offline'        => (bool) $c->is_offline,
			'subject'           => $c->subject,
			'owner'             => $c->owner_id ? array(
				'id'   => (int) $c->owner_id,
				'name' => Messages::agent_name( (int) $c->owner_id ),
			) : null,
			'team_id'           => $c->team_id ? (int) $c->team_id : null,
			'participants'      => array_map(
				static fn( $p ) => $p + array( 'name' => Messages::agent_name( $p['user_id'] ) ),
				Participants::active( (int) $c->id )
			),
			'tags'              => Tags::for_object( 'conversation', (int) $c->id ),
			'linked_tickets'    => array_values(
				array_filter(
					ChatTicketLinks::tickets_for( (int) $c->id ),
					static function ( $link ) {
						$ticket = Tickets::find( (int) $link['id'] );
						return $ticket && AgentScope::can_view_ticket( get_current_user_id(), $ticket );
					}
				)
			),
			'rating'            => null === $c->rating ? null : array(
				'score'   => (int) $c->rating,
				'comment' => (string) $c->rating_comment,
				'at'      => Text::iso( $c->rated_at ),
			),
			'last_message_id'   => (int) $c->last_message_id,
			'created_at'        => Text::iso( $c->created_at ),
			'last_activity'     => Text::iso( $c->last_activity_at ),
			'first_response_at' => Text::iso( $c->first_response_at ),
			'resolved_at'       => Text::iso( $c->resolved_at ),
			'closed_at'         => Text::iso( $c->closed_at ),
		);
		// Personal details and browsing context only for people allowed to see contacts.
		if ( current_user_can( Caps::CONTACTS_VIEW ) ) {
			$out['contact'] = $contact ? array(
				'id'         => (int) $contact->id,
				'name'       => $contact->name,
				'email'      => $contact->email,
				'locale'     => $contact->locale,
				'timezone'   => $contact->timezone,
				'first_seen' => Text::iso( $contact->first_seen_at ),
				'last_seen'  => Text::iso( $contact->last_seen_at ),
			) : null;
			$out['context'] = array(
				'page_url'   => $c->page_url,
				'page_title' => $c->page_title,
				'referrer'   => $c->referrer,
				'browser'    => $c->browser,
				'os'         => $c->os,
				'device'     => $c->device,
				'locale'     => $c->locale,
				'timezone'   => $c->timezone,
				'ip_address' => $c->ip_address ? inet_ntop( $c->ip_address ) : null,
			);
		} else {
			$out['contact'] = $contact ? array(
				'id'   => (int) $contact->id,
				'name' => $contact->name,
			) : null;
		}
		return $out;
	}
}
