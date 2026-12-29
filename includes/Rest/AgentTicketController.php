<?php
/**
 * Agent ticket API, plus chat ↔ ticket conversion and links.
 * Out-of-scope tickets answer 404.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\AuditLog;
use SoftTara\LiveChatSupport\Services\ChatTicketLinks;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Services\Tags;
use SoftTara\LiveChatSupport\Services\TicketQueue;
use SoftTara\LiveChatSupport\Services\TicketReplies;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

final class AgentTicketController extends Controller {

	public function register(): void {
		$base = '/agent/tickets';
		$one  = $base . '/(?P<id>\d+)';

		register_rest_route(
			self::NS,
			$base,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $this->needs( Caps::TICKET_VIEW ),
				'args'                => array(
					'view'        => array(
						'type'    => 'string',
						'enum'    => TicketQueue::VIEWS,
						'default' => 'all',
					),
					'team_id'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'category_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'priority'    => array(
						'type' => 'string',
						'enum' => Tickets::PRIORITIES,
					),
					'q'           => array(
						'type'      => 'string',
						'maxLength' => 100,
					),
					'sort'        => array(
						'type'    => 'string',
						'enum'    => TicketQueue::SORTS,
						'default' => 'updated',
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
			$base,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create' ),
				'permission_callback' => $this->needs( Caps::TICKET_CREATE ),
				'args'                => array(
					'name'            => array(
						'type'      => 'string',
						'maxLength' => 190,
						'required'  => true,
					),
					'email'           => array(
						'type'      => 'string',
						'maxLength' => 190,
						'required'  => true,
					),
					'subject'         => array(
						'type'      => 'string',
						'maxLength' => 255,
						'required'  => true,
					),
					'description'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'category_id'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'priority'        => array(
						'type' => 'string',
						'enum' => Tickets::PRIORITIES,
					),
					'team_id'         => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'notify_customer' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'idempotency_key' => array(
						'type'      => 'string',
						'maxLength' => 100,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			$one,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'show' ),
				'permission_callback' => $this->needs( Caps::TICKET_VIEW ),
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			$one,
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'destroy' ),
				'permission_callback' => $this->needs( Caps::TICKET_DELETE ),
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
			$one . '/replies',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'replies' ),
				'permission_callback' => $this->needs( Caps::TICKET_VIEW ),
				'args'                => $this->id_arg() + $this->cursor_args(),
			)
		);
		register_rest_route(
			self::NS,
			$one . '/replies',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reply' ),
				'permission_callback' => $this->needs( Caps::TICKET_VIEW ),
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			$one . '/history',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'history' ),
				'permission_callback' => $this->needs( Caps::TICKET_VIEW ),
				'args'                => $this->id_arg(),
			)
		);

		$actions = array(
			'claim'    => array( Caps::TICKET_ASSIGN, array() ),
			'assign'   => array(
				Caps::TICKET_ASSIGN,
				array(
					'user_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			),
			'unassign' => array( Caps::TICKET_ASSIGN, array() ),
			'transfer' => array(
				Caps::TICKET_ASSIGN,
				array(
					'team_id' => array(
						'type'    => array( 'integer', 'null' ),
						'minimum' => 1,
					),
				),
			),
			'status'   => array(
				Caps::TICKET_MANAGE,
				array(
					'status' => array(
						'type'     => 'string',
						'enum'     => Tickets::STATUSES,
						'required' => true,
					),
				),
			),
			'priority' => array(
				Caps::TICKET_MANAGE,
				array(
					'priority' => array(
						'type'     => 'string',
						'enum'     => Tickets::PRIORITIES,
						'required' => true,
					),
				),
			),
			'category' => array(
				Caps::TICKET_MANAGE,
				array(
					'category_id' => array(
						'type'    => array( 'integer', 'null' ),
						'minimum' => 1,
					),
				),
			),
			'tags'     => array(
				Caps::TICKET_MANAGE,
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
			'follow'   => array( Caps::TICKET_VIEW, array() ),
			'unfollow' => array( Caps::TICKET_VIEW, array() ),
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

		// Chat ↔ ticket.
		register_rest_route(
			self::NS,
			'/agent/conversations/(?P<id>\d+)/convert',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'convert' ),
				'permission_callback' => $this->needs( Caps::TICKET_CREATE ),
				'args'                => $this->id_arg() + array(
					'subject'         => array(
						'type'      => 'string',
						'maxLength' => 255,
						'default'   => '',
					),
					'notify_customer' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/agent/conversations/(?P<id>\d+)/links',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'link' ),
				'permission_callback' => $this->needs( Caps::CHAT_REPLY ),
				'args'                => $this->id_arg() + array(
					'ticket_id'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'ticket_number' => array(
						'type'      => 'string',
						'maxLength' => 20,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/agent/conversations/(?P<id>\d+)/links/(?P<ticket_id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'unlink' ),
				'permission_callback' => $this->needs( Caps::CHAT_REPLY ),
				'args'                => $this->id_arg() + array(
					'ticket_id' => array(
						'type'     => 'integer',
						'minimum'  => 1,
						'required' => true,
					),
				),
			)
		);
	}

	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$result = TicketQueue::query(
			get_current_user_id(),
			array(
				'view'        => $request['view'],
				'team_id'     => $request['team_id'],
				'category_id' => $request['category_id'],
				'priority'    => $request['priority'],
				'q'           => $request['q'],
				'sort'        => $request['sort'],
				'page'        => $request['page'],
				'per_page'    => $request['per_page'],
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

	public function create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = Tickets::create(
			array(
				'name'            => (string) $request['name'],
				'email'           => (string) $request['email'],
				'subject'         => (string) $request['subject'],
				'description'     => (string) $request['description'],
				'category_id'     => $request['category_id'] ? (int) $request['category_id'] : null,
				'priority'        => $request['priority'],
				'team_id'         => $request['team_id'] ? (int) $request['team_id'] : null,
				'notify_customer' => (bool) $request['notify_customer'],
				'idempotency_key' => $request['idempotency_key'] ? 'agent-' . get_current_user_id() . '-' . $request['idempotency_key'] : null,
			),
			'agent',
			get_current_user_id()
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( $this->detail( $result['ticket'] ), $result['created'] ? 201 : 200 );
	}

	public function show( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ticket = $this->visible( (int) $request['id'] );
		return is_wp_error( $ticket ) ? $ticket : new \WP_REST_Response( $this->detail( $ticket ) );
	}

	public function destroy( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( true !== $request['confirm'] ) {
			return new \WP_Error( 'confirm_required', __( 'Confirm that you want to delete this ticket permanently.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$ticket = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		Tickets::delete( (int) $ticket->id );
		return new \WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => (int) $ticket->id,
			)
		);
	}

	public function replies( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ticket = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$page        = TicketReplies::page( (int) $ticket->id, 'agent', null === $request['after_id'] ? null : (int) $request['after_id'], null === $request['before_id'] ? null : (int) $request['before_id'], (int) $request['limit'] );
		$attachments = Attachments::for_messages( 'ticket', array_map( static fn( $r ) => (int) $r->id, $page['replies'] ), 'agent' );
		return new \WP_REST_Response(
			array(
				'status'   => $ticket->status,
				'replies'  => array_map( static fn( $r ) => TicketReplies::to_array( $r, 'agent', $ticket, $attachments ), $page['replies'] ),
				'has_more' => $page['has_more'],
			)
		);
	}

	public function reply( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ticket = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$private = 'private' === $request['visibility'];
		if ( ! current_user_can( $private ? Caps::TICKET_NOTE : Caps::TICKET_REPLY ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'You do not have permission to do that.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		if ( null !== $request['visibility'] && ! in_array( $request['visibility'], array( 'public', 'private' ), true ) ) {
			return new \WP_Error( 'invalid_visibility', __( 'Choose public or private.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( ! $private && in_array( $ticket->status, array( 'closed', 'spam' ), true ) ) {
			return new \WP_Error( 'ticket_closed', __( 'Reopen the ticket before replying. You can still add private notes.', 'softtara-live-chat' ), array( 'status' => 409 ) );
		}
		$files = Attachments::validate( Attachments::from_request( $request->get_file_params() ) );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		$me = get_current_user_id();
		// Replying to an unowned ticket takes it, so two agents do not answer at once.
		if ( ! $private && ! $ticket->owner_id && current_user_can( Caps::TICKET_ASSIGN ) ) {
			Tickets::claim( (int) $ticket->id, $me );
			$ticket = Tickets::find( (int) $ticket->id );
			if ( ! $ticket ) {
				return self::not_found();
			}
		}
		$posted = TicketReplies::post( $ticket, 'agent', $me, (string) $request['body'], $private ? 'private' : 'public', is_string( $request['client_ref'] ) ? $request['client_ref'] : null, $files );
		if ( is_wp_error( $posted ) ) {
			return $posted;
		}
		$attachments = Attachments::for_messages( 'ticket', array( (int) $posted['reply']->id ), 'agent' );
		$fresh       = Tickets::find( (int) $ticket->id );
		if ( ! $fresh ) {
			return self::not_found();
		}
		return new \WP_REST_Response(
			array(
				'reply'     => TicketReplies::to_array( $posted['reply'], 'agent', $ticket, $attachments ),
				'ticket'    => $this->detail( $fresh ),
				'duplicate' => $posted['duplicate'],
			),
			$posted['duplicate'] ? 200 : 201
		);
	}

	public function history( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ticket = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$items = array_map(
			static fn( $row ) => array(
				'action'     => $row->action,
				'actor'      => array(
					'type' => $row->actor_type,
					'name' => 'agent' === $row->actor_type && $row->actor_id ? Messages::agent_name( (int) $row->actor_id ) : $row->actor_type,
				),
				'old'        => $row->old_value,
				'new'        => $row->new_value,
				'created_at' => Text::iso( $row->created_at ),
			),
			AuditLog::for_object( 'ticket', (int) $ticket->id )
		);
		return new \WP_REST_Response( array( 'items' => $items ) );
	}

	public function action_claim( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $t, $me ) => Tickets::claim( (int) $t->id, $me ) );
	}

	public function action_assign( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $t, $me ) => Tickets::assign( (int) $t->id, (int) $r['user_id'], $me ) );
	}

	public function action_unassign( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $t, $me ) => Tickets::unassign( (int) $t->id, $me ) );
	}

	public function action_transfer( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $t, $me ) => Tickets::transfer( (int) $t->id, $r['team_id'] ? (int) $r['team_id'] : null, $me ) );
	}

	public function action_status( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $t, $me ) => Tickets::set_status( (int) $t->id, (string) $r['status'], 'agent', $me ) );
	}

	public function action_priority( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $t, $me ) => Tickets::set_priority( (int) $t->id, (string) $r['priority'], $me ) );
	}

	public function action_category( \WP_REST_Request $r ) {
		return $this->act( $r, static fn( $t, $me ) => Tickets::set_category( (int) $t->id, $r['category_id'] ? (int) $r['category_id'] : null, $me ) );
	}

	public function action_tags( \WP_REST_Request $r ) {
		return $this->act(
			$r,
			static function ( $t, $me ) use ( $r ) {
				Tags::apply( 'ticket', (int) $t->id, (array) $r['add'], (array) $r['remove'] );
				AuditLog::record( 'ticket', (int) $t->id, 'agent', $me, 'tags', null, Tags::for_object( 'ticket', (int) $t->id ) );
				return Tickets::find( (int) $t->id );
			}
		);
	}

	public function action_follow( \WP_REST_Request $r ) {
		return $this->act(
			$r,
			static function ( $t, $me ) {
				Tickets::follow( (int) $t->id, $me );
				return $t;
			}
		);
	}

	public function action_unfollow( \WP_REST_Request $r ) {
		return $this->act(
			$r,
			static function ( $t, $me ) {
				Tickets::unfollow( (int) $t->id, $me );
				return $t;
			}
		);
	}

	public function convert( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$conversation = Conversations::find( (int) $request['id'] );
		if ( ! $conversation || ! AgentScope::can_view_conversation( get_current_user_id(), $conversation ) ) {
			return self::not_found();
		}
		$result = ChatTicketLinks::convert( (int) $conversation->id, get_current_user_id(), (string) $request['subject'], (bool) $request['notify_customer'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response(
			array(
				'ticket'  => $this->detail( $result['ticket'] ),
				'created' => $result['created'],
			),
			$result['created'] ? 201 : 200
		);
	}

	public function link( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$me           = get_current_user_id();
		$conversation = Conversations::find( (int) $request['id'] );
		if ( ! $conversation || ! AgentScope::can_view_conversation( $me, $conversation ) ) {
			return self::not_found();
		}
		$ticket = $request['ticket_id'] ? Tickets::find( (int) $request['ticket_id'] ) : Tickets::find_by_number( (string) $request['ticket_number'] );
		if ( ! $ticket || ! AgentScope::can_view_ticket( $me, $ticket ) ) {
			return new \WP_Error( 'ticket_not_found', __( 'Ticket not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$result = ChatTicketLinks::link( (int) $conversation->id, (int) $ticket->id, $me );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'tickets' => $this->visible_links( (int) $conversation->id ) ) );
	}

	public function unlink( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$me           = get_current_user_id();
		$conversation = Conversations::find( (int) $request['id'] );
		if ( ! $conversation || ! AgentScope::can_view_conversation( $me, $conversation ) ) {
			return self::not_found();
		}
		ChatTicketLinks::unlink( (int) $conversation->id, (int) $request['ticket_id'], $me );
		return new \WP_REST_Response( array( 'tickets' => $this->visible_links( (int) $conversation->id ) ) );
	}

	/** @return array<int,array<string,mixed>> */
	private function visible_links( int $conversation_id ): array {
		$me = get_current_user_id();
		return array_values(
			array_filter(
				ChatTicketLinks::tickets_for( $conversation_id ),
				static function ( $link ) use ( $me ) {
					$ticket = Tickets::find( (int) $link['id'] );
					return $ticket && AgentScope::can_view_ticket( $me, $ticket );
				}
			)
		);
	}

	private function act( \WP_REST_Request $request, callable $operation ): \WP_REST_Response|\WP_Error {
		$ticket = $this->visible( (int) $request['id'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$result = $operation( $ticket, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$fresh = Tickets::find( (int) $ticket->id );
		return $fresh ? new \WP_REST_Response( $this->detail( $fresh ) ) : self::not_found();
	}

	/** @return object|\WP_Error */
	private function visible( int $id ) {
		$ticket = Tickets::find( $id );
		if ( ! $ticket || ! AgentScope::can_view_ticket( get_current_user_id(), $ticket ) ) {
			return new \WP_Error( 'not_found', __( 'Ticket not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		return $ticket;
	}

	/** @return array<string,mixed> */
	private function detail( object $t ): array {
		$me     = get_current_user_id();
		$custom = json_decode( (string) $t->custom_fields, true );
		$chats  = array_values(
			array_filter(
				ChatTicketLinks::conversations_for( (int) $t->id ),
				static function ( $c ) use ( $me ) {
					$conversation = Conversations::find( (int) $c['id'] );
					return $conversation && AgentScope::can_view_conversation( $me, $conversation );
				}
			)
		);
		return TicketQueue::summary( $t ) + array(
			'source'            => $t->source,
			'contact_id'        => (int) $t->contact_id,
			'custom_fields'     => is_array( $custom ) ? array_values( $custom ) : array(),
			'tags'              => Tags::for_object( 'ticket', (int) $t->id ),
			'followers'         => array_map(
				static fn( $uid ) => array(
					'id'   => $uid,
					'name' => Messages::agent_name( $uid ),
				),
				Tickets::followers( (int) $t->id )
			),
			'following'         => in_array( $me, Tickets::followers( (int) $t->id ), true ),
			'linked_chats'      => $chats,
			'reopen_count'      => (int) $t->reopen_count,
			'first_response_at' => Text::iso( $t->first_response_at ),
			'resolved_at'       => Text::iso( $t->resolved_at ),
			'closed_at'         => Text::iso( $t->closed_at ),
			'sla_paused'        => (bool) $t->sla_paused_at,
			'sla_breached'      => array(
				'first_response' => (bool) $t->sla_first_response_breached,
				'resolution'     => (bool) $t->sla_resolution_breached,
			),
		);
	}
}
