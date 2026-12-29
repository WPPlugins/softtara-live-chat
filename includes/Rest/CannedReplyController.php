<?php
/**
 * Saved replies API.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Services\CannedReplies;
use SoftTara\LiveChatSupport\Services\Contacts;
use SoftTara\LiveChatSupport\Services\Conversations;

defined( 'ABSPATH' ) || exit;

final class CannedReplyController extends Controller {

	public function register(): void {
		$fields = array(
			'title'    => array(
				'type'      => 'string',
				'maxLength' => 190,
			),
			'shortcut' => array(
				'type'      => 'string',
				'maxLength' => 41,
			),
			'body'     => array( 'type' => 'string' ),
			'category' => array(
				'type'      => 'string',
				'maxLength' => 80,
			),
			'scope'    => array(
				'type' => 'string',
				'enum' => CannedReplies::SCOPES,
			),
			'team_id'  => array( 'type' => array( 'integer', 'null' ) ),
		);
		register_rest_route(
			self::NS,
			'/canned-replies',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
				'args'                => array(
					'q' => array(
						'type'      => 'string',
						'maxLength' => 80,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/canned-replies',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
				'args'                => $fields,
			)
		);
		register_rest_route(
			self::NS,
			'/canned-replies/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'update' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
				'args'                => $this->id_arg() + $fields,
			)
		);
		register_rest_route(
			self::NS,
			'/canned-replies/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'destroy' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/canned-replies/(?P<id>\d+)/use',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'use_reply' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
				'args'                => $this->id_arg() + array(
					'conversation_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'ticket_id'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
			)
		);
	}

	public function index( \WP_REST_Request $request ): \WP_REST_Response {
		$me = get_current_user_id();
		return new \WP_REST_Response(
			array(
				'items'        => array_map( static fn( $r ) => CannedReplies::to_array( $r, $me ), CannedReplies::visible_to( $me, (string) $request['q'] ) ),
				'placeholders' => CannedReplies::PLACEHOLDERS,
				'can_share'    => current_user_can( Caps::CANNED_MANAGE ),
			)
		);
	}

	public function create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id = CannedReplies::create( $this->input( $request ), get_current_user_id() );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		$reply = CannedReplies::find( $id );
		return $reply ? new \WP_REST_Response( CannedReplies::to_array( $reply, get_current_user_id() ), 201 ) : self::not_found();
	}

	public function update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = CannedReplies::update( (int) $request['id'], $this->input( $request ), get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$reply = CannedReplies::find( (int) $request['id'] );
		return $reply ? new \WP_REST_Response( CannedReplies::to_array( $reply, get_current_user_id() ) ) : self::not_found();
	}

	public function destroy( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = CannedReplies::delete( (int) $request['id'], get_current_user_id() );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function use_reply( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$contact = null;
		if ( $request['conversation_id'] ) {
			$conversation = Conversations::find( (int) $request['conversation_id'] );
			if ( ! $conversation || ! AgentScope::can_view_conversation( get_current_user_id(), $conversation ) ) {
				return self::not_found();
			}
			$contact = Contacts::find( (int) $conversation->contact_id );
		} elseif ( $request['ticket_id'] ) {
			$ticket = \SoftTara\LiveChatSupport\Services\Tickets::find( (int) $request['ticket_id'] );
			if ( ! $ticket || ! AgentScope::can_view_ticket( get_current_user_id(), $ticket ) ) {
				return self::not_found();
			}
			// The requester's name as given on the request.
			$contact = (object) array( 'name' => $ticket->requester_name );
		}
		$text = CannedReplies::use_for( (int) $request['id'], get_current_user_id(), $contact );
		return is_wp_error( $text ) ? $text : new \WP_REST_Response( array( 'text' => $text ) );
	}

	/** @return array<string,mixed> */
	private function input( \WP_REST_Request $request ): array {
		$data = array();
		foreach ( array( 'title', 'shortcut', 'body', 'category', 'scope', 'team_id' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$data[ $key ] = $request[ $key ];
			}
		}
		return $data;
	}
}
