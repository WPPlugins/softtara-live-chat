<?php
/**
 * Customer-facing ticket API: the public form and the customer portal.
 * Every route requires the widget header (CSRF / cross-origin protection).
 * Tickets the customer may not see answer 404, never 403.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\PortalAccess;
use SoftTara\LiveChatSupport\Auth\TicketAccessTokens;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Notifications\EmailTemplates;
use SoftTara\LiveChatSupport\Notifications\Mailer;
use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\Contacts;
use SoftTara\LiveChatSupport\Services\PortalLinks;
use SoftTara\LiveChatSupport\Services\TicketCategories;
use SoftTara\LiveChatSupport\Services\TicketForms;
use SoftTara\LiveChatSupport\Services\TicketReplies;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Support\ClientIp;
use SoftTara\LiveChatSupport\Support\FormGuard;
use SoftTara\LiveChatSupport\Support\Logger;
use SoftTara\LiveChatSupport\Support\RateLimiter;
use SoftTara\LiveChatSupport\Support\Settings;
use SoftTara\LiveChatSupport\Support\Text;
use SoftTara\LiveChatSupport\Support\Token;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketPublicController extends Controller {

	private const NUMBER = '(?P<number>[A-Za-z0-9]{1,6}-[A-Za-z0-9]{6})';

	public function register(): void {
		$perm = array( $this, 'visitor_permission' );

		register_rest_route(
			self::NS,
			'/tickets/form',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'form' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/tickets',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'create' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/portal/request-link',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'request_link' ),
				'permission_callback' => $perm,
				'args'                => array(
					'email' => array(
						'type'      => 'string',
						'maxLength' => 190,
						'required'  => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/portal/session',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'session_get' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/portal/session',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'session_start' ),
				'permission_callback' => $perm,
				'args'                => array(
					'token' => array(
						'type'      => 'string',
						'maxLength' => 64,
						'required'  => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/portal/session',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'session_end' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/portal/tickets',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'list_tickets' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/portal/tickets/' . self::NUMBER,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'show' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/portal/tickets/' . self::NUMBER . '/replies',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'replies' ),
				'permission_callback' => $perm,
				'args'                => $this->cursor_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/portal/tickets/' . self::NUMBER . '/replies',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'reply' ),
				'permission_callback' => $perm,
			)
		);
	}

	public function form(): \WP_REST_Response|\WP_Error {
		if ( Settings::get( 'tickets_require_login' ) && ! is_user_logged_in() ) {
			return new \WP_REST_Response(
				array(
					'login_required' => true,
					'login_url'      => wp_login_url( PortalLinks::form_url() ?? home_url( '/' ) ),
				)
			);
		}
		if ( ! Settings::get( 'tickets_enabled' ) ) {
			return new \WP_Error( 'tickets_disabled', __( 'Support tickets are turned off.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$form = TicketForms::default_form();
		if ( ! $form ) {
			return new \WP_Error( 'no_form', __( 'The support form is not set up.', 'softtara-live-chat' ), array( 'status' => 503 ) );
		}
		$user = wp_get_current_user();
		return new \WP_REST_Response(
			array(
				'form_id'    => (int) $form->id,
				'fields'     => TicketForms::public_definition( $form ),
				'form_token' => FormGuard::issue(),
				'honeypot'   => FormGuard::HONEYPOT,
				'uploads'    => array(
					'enabled'   => (bool) Settings::get( 'attachments_enabled' ),
					'max_mb'    => (int) Settings::get( 'attachment_max_mb' ),
					'types'     => explode( ',', (string) Settings::get( 'attachment_types' ) ),
					'max_files' => Attachments::MAX_PER_MESSAGE,
				),
				'prefill'    => $user->exists() ? array(
					'name'  => $user->display_name,
					'email' => $user->user_email,
				) : null,
				'consent'    => \SoftTara\LiveChatSupport\Privacy\Consent::config(),
			)
		);
	}

	/**
	 * Creates a ticket from the public form (JSON or multipart with files[]).
	 */
	public function create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		// Checked first: a guest should hear "please sign in", not about form details.
		if ( Settings::get( 'tickets_require_login' ) && ! is_user_logged_in() ) {
			return new \WP_Error( 'login_required', __( 'Please sign in to send a support request.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$guard = FormGuard::check( (string) $request['form_token'], (string) $request[ FormGuard::HONEYPOT ] );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		$form = TicketForms::default_form();
		if ( ! $form || ! Settings::get( 'tickets_enabled' ) ) {
			return new \WP_Error( 'tickets_disabled', __( 'Support tickets are turned off.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$input = (array) $request->get_params();
		$user  = wp_get_current_user();
		if ( $user->exists() ) {
			$input['email'] = $user->user_email; // A logged-in customer's tickets stay tied to their account.
			$input['name']  = '' !== trim( (string) ( $input['name'] ?? '' ) ) ? $input['name'] : $user->display_name;
		}
		$checked = TicketForms::validate( $form, $input );
		if ( 'checkbox' === Settings::get( 'privacy_consent' ) && ! in_array( $request['consent'], array( true, 1, '1', 'true', 'on' ), true ) ) {
			$checked['errors']['consent'] = __( 'Please agree before sending your request.', 'softtara-live-chat' );
		}
		if ( $checked['errors'] ) {
			return new \WP_Error(
				'invalid_fields',
				__( 'Some fields need attention.', 'softtara-live-chat' ),
				array(
					'status' => 400,
					'fields' => $checked['errors'],
				)
			);
		}
		$email_subject = 'email:' . Token::hash( $checked['values']['email'] );
		if ( ! RateLimiter::check( 'ticket_ip', ClientIp::subject() ) || ! RateLimiter::check( 'ticket_create', $email_subject ) ) {
			return new \WP_Error( 'rate_limited', __( 'Too many requests. Wait a while and try again.', 'softtara-live-chat' ), array( 'status' => 429 ) );
		}
		$files = Attachments::validate( Attachments::from_request( $request->get_file_params() ) );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		if ( $files && ! RateLimiter::check( 'attachment_upload', ClientIp::subject() ) ) {
			return new \WP_Error( 'rate_limited', __( 'Too many uploads. Wait a while and try again.', 'softtara-live-chat' ), array( 'status' => 429 ) );
		}

		$result = Tickets::create(
			$checked['values'] + array(
				'custom'          => $checked['custom'],
				'form_id'         => (int) $form->id,
				'wp_user_id'      => $user->exists() ? $user->ID : null,
				'idempotency_key' => is_string( $request['idempotency_key'] ) ? substr( $request['idempotency_key'], 0, 100 ) : null,
			),
			'form'
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$ticket = $result['ticket'];
		if ( $result['created'] && 'checkbox' === Settings::get( 'privacy_consent' ) ) {
			\SoftTara\LiveChatSupport\Privacy\Consent::record( (int) $ticket->contact_id, 'ticket_form' );
		}
		$saved = array();
		if ( $result['created'] && $files ) {
			$saved = Attachments::store( 'ticket', (int) $ticket->id, (int) $result['description_id'], 'customer', (int) $ticket->contact_id, $files );
		}
		// The person who just submitted it can see it straight away.
		if ( ! $user->exists() ) {
			PortalAccess::start( (int) $ticket->contact_id, (int) $ticket->id, '' );
		}
		return new \WP_REST_Response(
			array(
				'ticket'       => $this->shape( $ticket ),
				'created'      => $result['created'],
				'files_saved'  => count( $saved ),
				'files_failed' => $result['created'] ? count( $files ) - count( $saved ) : 0,
			),
			$result['created'] ? 201 : 200
		);
	}

	/**
	 * Emails a one-time sign-in link. The answer never reveals whether the
	 * address has tickets.
	 */
	public function request_link( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$email   = Contacts::normalize_email( (string) $request['email'] );
		$generic = new \WP_REST_Response( array( 'message' => __( 'If we have requests for that address, we have emailed a sign-in link. It expires soon, so use it promptly.', 'softtara-live-chat' ) ) );
		if ( '' === $email ) {
			return new \WP_Error( 'email_invalid', __( 'Enter a valid email address.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( ! RateLimiter::check( 'access_link_request', ClientIp::subject() ) ) {
			return new \WP_Error( 'rate_limited', __( 'Too many requests. Wait a while and try again.', 'softtara-live-chat' ), array( 'status' => 429 ) );
		}
		// Silent per-address limit: still the generic answer, so it reveals nothing.
		if ( ! RateLimiter::attempt( 'access_link_email', Token::hash( $email ), 3, HOUR_IN_SECONDS ) ) {
			return $generic;
		}
		global $wpdb;
		$contact_id = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT contact_id FROM %i WHERE requester_email = %s AND status <> 'spam' ORDER BY id DESC LIMIT 1", Schema::table( 'tickets' ), $email )
		);
		if ( $contact_id ) {
			$minutes = (int) Settings::get( 'portal_link_minutes' );
			$token   = TicketAccessTokens::issue( $contact_id, null, TicketAccessTokens::PURPOSE_PORTAL, $minutes * MINUTE_IN_SECONDS, 1, $email );
			$url     = $token ? PortalLinks::access_url( $token['token'] ) : null;
			if ( $url ) {
				$mail = EmailTemplates::render(
					'portal_link',
					array(
						'url'     => $url,
						'minutes' => $minutes,
					)
				);
				Mailer::send( 'portal_link', $email, $mail['subject'], $mail['body'] );
			} else {
				Logger::error( 'portal_page_missing', array( 'context' => 'portal_link' ) );
			}
		}
		return $generic;
	}

	public function session_get(): \WP_REST_Response {
		return new \WP_REST_Response( PortalAccess::describe() );
	}

	public function session_start( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = PortalAccess::exchange( (string) $request['token'] );
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 'rate_limited' === $result->get_error_code() ? 429 : 401 ) );
			return $result;
		}
		$out = PortalAccess::describe();
		if ( $result['ticket_id'] ) {
			$ticket               = Tickets::find( (int) $result['ticket_id'] );
			$out['ticket_number'] = $ticket ? $ticket->ticket_number : null;
		}
		return new \WP_REST_Response( $out );
	}

	public function session_end(): \WP_REST_Response {
		PortalAccess::sign_out();
		return new \WP_REST_Response( array( 'signed_in' => is_user_logged_in() ) );
	}

	public function list_tickets(): \WP_REST_Response {
		$scope = PortalAccess::ticket_sql();
		if ( ! $scope ) {
			return new \WP_REST_Response(
				array(
					'items'     => array(),
					'signed_in' => false,
				)
			);
		}
		global $wpdb;
		[ $where, $args ] = $scope;
		$rows             = $wpdb->get_results( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
			$wpdb->prepare( "SELECT * FROM %i t WHERE {$where} ORDER BY t.last_activity_at DESC LIMIT 50", array_merge( array( Schema::table( 'tickets' ) ), $args ) ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
		return new \WP_REST_Response(
			array(
				'items'     => array_map( array( $this, 'shape' ), $rows ),
				'signed_in' => true,
			)
		);
	}

	public function show( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ticket = $this->accessible( (string) $request['number'] );
		return is_wp_error( $ticket ) ? $ticket : new \WP_REST_Response( $this->shape( $ticket, true ) );
	}

	public function replies( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ticket = $this->accessible( (string) $request['number'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		$page        = TicketReplies::page( (int) $ticket->id, 'customer', null === $request['after_id'] ? null : (int) $request['after_id'], null === $request['before_id'] ? null : (int) $request['before_id'], (int) $request['limit'] );
		$attachments = Attachments::for_messages( 'ticket', array_map( static fn( $r ) => (int) $r->id, $page['replies'] ), 'customer' );
		return new \WP_REST_Response(
			array(
				'ticket'   => $this->shape( $ticket ),
				'replies'  => array_map( static fn( $r ) => TicketReplies::to_array( $r, 'customer', $ticket, $attachments ), $page['replies'] ),
				'has_more' => $page['has_more'],
			)
		);
	}

	public function reply( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$ticket = $this->accessible( (string) $request['number'] );
		if ( is_wp_error( $ticket ) ) {
			return $ticket;
		}
		if ( ! RateLimiter::check( 'ticket_reply', 'ticket:' . $ticket->id ) || ! RateLimiter::check( 'ticket_reply', ClientIp::subject() ) ) {
			return new \WP_Error( 'rate_limited', __( 'You are sending too fast. Wait a moment and try again.', 'softtara-live-chat' ), array( 'status' => 429 ) );
		}
		$files = Attachments::validate( Attachments::from_request( $request->get_file_params() ) );
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		if ( $files && ! RateLimiter::check( 'attachment_upload', ClientIp::subject() ) ) {
			return new \WP_Error( 'rate_limited', __( 'Too many uploads. Wait a while and try again.', 'softtara-live-chat' ), array( 'status' => 429 ) );
		}
		$posted = TicketReplies::post( $ticket, 'customer', (int) $ticket->contact_id, (string) $request['body'], 'public', is_string( $request['client_ref'] ) ? $request['client_ref'] : null, $files );
		if ( is_wp_error( $posted ) ) {
			return $posted;
		}
		$fresh = Tickets::find( (int) $ticket->id );
		if ( ! $fresh ) {
			return self::not_found();
		}
		$attachments = Attachments::for_messages( 'ticket', array( (int) $posted['reply']->id ), 'customer' );
		return new \WP_REST_Response(
			array(
				'reply'     => TicketReplies::to_array( $posted['reply'], 'customer', $fresh, $attachments ),
				'ticket'    => $this->shape( $fresh ),
				'duplicate' => $posted['duplicate'],
			),
			$posted['duplicate'] ? 200 : 201
		);
	}

	/** @return object|\WP_Error */
	private function accessible( string $number ) {
		$ticket = Tickets::find_by_number( $number );
		if ( ! $ticket || ! PortalAccess::can_access( $ticket ) ) {
			return new \WP_Error( 'not_found', __( 'Ticket not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		return $ticket;
	}

	/**
	 * What the customer may see about a ticket. No owner, team, SLA or notes.
	 *
	 * @return array<string,mixed>
	 */
	public function shape( object $ticket, bool $detail = false ): array {
		$category = $ticket->category_id ? TicketCategories::find( (int) $ticket->category_id ) : null;
		$active   = in_array( $ticket->status, Tickets::ACTIVE, true );
		$out      = array(
			'number'        => $ticket->ticket_number,
			'subject'       => $ticket->subject,
			'status'        => $ticket->status,
			'status_label'  => Tickets::status_label( $ticket->status ),
			'priority'      => Tickets::priority_label( $ticket->priority ),
			'category'      => $category ? $category->name : null,
			'can_reply'     => $active || Tickets::customer_can_reopen( $ticket ),
			'reply_reopens' => Tickets::customer_can_reopen( $ticket ),
			'created_at'    => Text::iso( $ticket->created_at ),
			'last_activity' => Text::iso( $ticket->last_activity_at ),
		);
		if ( $detail ) {
			$custom        = json_decode( (string) $ticket->custom_fields, true );
			$out['fields'] = is_array( $custom ) ? array_values( $custom ) : array();
			$out['name']   = $ticket->requester_name;
			$out['email']  = $ticket->requester_email;
		}
		return $out;
	}
}
