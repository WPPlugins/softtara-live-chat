<?php
/**
 * Permission-checked file downloads.
 *
 * A request needs both a valid, unexpired signature (so URLs stop working
 * after an hour) and current access to the chat or ticket: the agent's team
 * scope, the visitor's own chat, or the customer's portal session. Files on
 * private notes are only ever served to agents.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\PortalAccess;
use SoftTara\LiveChatSupport\Auth\VisitorIdentity;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Services\Tickets;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class AttachmentController extends Controller {

	public function register(): void {
		register_rest_route(
			self::NS,
			'/attachments/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'download' ),
				'permission_callback' => array( $this, 'can_download' ),
				'args'                => $this->id_arg() + array(
					'exp' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'sig' => array(
						'type'     => 'string',
						'pattern'  => '^[a-f0-9]{64}$',
						'required' => true,
					),
				),
			)
		);
	}

	/** @return true|\WP_Error */
	public function can_download( \WP_REST_Request $request ) {
		$denied = new \WP_Error( 'not_found', __( 'File not found or link expired.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		$id     = (int) $request['id'];
		if ( ! Attachments::signature_valid( $id, (int) $request['exp'], (string) $request['sig'] ) ) {
			return $denied;
		}
		$file = Attachments::find( $id );
		if ( ! $file ) {
			return $denied;
		}
		global $wpdb;
		$replies    = 'ticket' === $file->object_type ? 'ticket_replies' : 'messages';
		$visibility = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT visibility FROM %i WHERE id = %d', Schema::table( $replies ), (int) $file->message_id ) );
		$public     = 'public' === $visibility;
		$user_id    = get_current_user_id();

		if ( 'conversation' === $file->object_type ) {
			$conversation = Conversations::find( (int) $file->object_id );
			if ( ! $conversation ) {
				return $denied;
			}
			if ( $user_id && AgentScope::can_view_conversation( $user_id, $conversation ) ) {
				return true;
			}
			$contact = VisitorIdentity::current_contact();
			return $public && $contact && (int) $contact->id === (int) $conversation->contact_id && 'spam' !== $conversation->status ? true : $denied;
		}
		if ( 'ticket' === $file->object_type ) {
			$ticket = Tickets::find( (int) $file->object_id );
			if ( ! $ticket ) {
				return $denied;
			}
			if ( $user_id && AgentScope::can_view_ticket( $user_id, $ticket ) ) {
				return true;
			}
			return $public && PortalAccess::can_access( $ticket ) ? true : $denied;
		}
		return $denied;
	}

	public function download( \WP_REST_Request $request ): void {
		$file = Attachments::find( (int) $request['id'] );
		if ( $file ) {
			Attachments::serve( $file );
		}
		status_header( 404 );
		exit;
	}
}
