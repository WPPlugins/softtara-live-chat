<?php
/**
 * Workspace support endpoints: overview, contacts and the agent's own settings.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\AgentDirectory;
use SoftTara\LiveChatSupport\Auth\AgentScope;
use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Notifications\ChatNotifier;
use SoftTara\LiveChatSupport\Services\Contacts;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Services\Inbox;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Services\Presence;
use SoftTara\LiveChatSupport\Services\TicketQueue;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Support\Clock;
use SoftTara\LiveChatSupport\Support\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class DeskController extends Controller {

	public function register(): void {
		register_rest_route(
			self::NS,
			'/agent/overview',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'overview' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
			)
		);
		register_rest_route(
			self::NS,
			'/agent/me',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'me' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
			)
		);
		register_rest_route(
			self::NS,
			'/agent/me',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'me_update' ),
				'permission_callback' => $this->needs( Caps::ACCESS ),
				'args'                => array(
					'display_name'       => array(
						'type'      => 'string',
						'maxLength' => 120,
					),
					'notification_prefs' => array( 'type' => 'object' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/services-banner',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'services_banner' ),
				'permission_callback' => $this->needs( 'manage_options' ),
				'args'                => array(
					'choice' => array(
						'type'     => 'string',
						'enum'     => array( 'later', 'never' ),
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/contacts',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'contacts' ),
				'permission_callback' => $this->needs( Caps::CONTACTS_VIEW ),
				'args'                => array(
					'q'        => array(
						'type'      => 'string',
						'maxLength' => 100,
					),
					'page'     => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 50,
						'default' => 25,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/contacts/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'contact' ),
				'permission_callback' => $this->needs( Caps::CONTACTS_VIEW ),
				'args'                => $this->id_arg(),
			)
		);
	}

	/**
	 * What needs attention now, scoped to what this person may see.
	 */
	private static function visitor_label( int $id ): string {
		/* translators: %d: chat number */
		return sprintf( __( 'Visitor #%d', 'softtara-live-chat' ), $id );
	}

	public function overview(): \WP_REST_Response {
		global $wpdb;
		$me  = get_current_user_id();
		$out = array(
			'chats'   => null,
			'tickets' => null,
			'agents'  => array(),
		);

		if ( current_user_can( Caps::CHAT_VIEW ) ) {
			$queued           = Inbox::query(
				$me,
				array(
					'view'     => 'queued',
					'sort'     => 'oldest',
					'per_page' => 5,
				)
			);
			$mine             = Inbox::query(
				$me,
				array(
					'view'     => 'mine',
					'per_page' => 1,
				)
			);
			$all              = Inbox::query(
				$me,
				array(
					'view'     => 'all',
					'per_page' => 1,
				)
			);
			[ $scope, $args ] = AgentScope::conversation_sql( $me );
			$today            = gmdate( 'Y-m-d H:i:s', (int) strtotime( 'today', current_time( 'timestamp' ) ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- midnight in site time, as UTC.
			$stats            = $wpdb->get_row( // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- fragments are fixed SQL with placeholders; values are passed to prepare().
					"SELECT SUM(c.created_at >= %s) AS started, SUM(c.resolved_at >= %s) AS resolved, AVG(CASE WHEN c.created_at >= %s AND c.first_response_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, c.created_at, c.first_response_at) END) AS first_response
					FROM %i c WHERE ( c.created_at >= %s OR c.resolved_at >= %s ) AND {$scope}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- only today's rows, found through the created_at and resolved_at indexes.
					array_merge( array( $today, $today, $today, Schema::table( 'conversations' ), $today, $today ), $args )
				)
			);
			$out['chats']     = array(
				'waiting'        => $queued['total'],
				'mine'           => $mine['total'],
				'open'           => $all['total'],
				'oldest_waiting' => array_map(
					static fn( $i ) => array(
						'id'      => $i['id'],
						// The email is only present for people allowed to see contact details.
						'name'    => '' !== $i['contact']['name'] ? $i['contact']['name'] : ( $i['contact']['email'] ?? self::visitor_label( (int) $i['id'] ) ),
						'preview' => $i['preview'],
						'since'   => $i['created_at'],
						'offline' => $i['is_offline'],
					),
					$queued['items']
				),
				'today'          => array(
					'started'                => (int) $stats->started,
					'resolved'               => (int) $stats->resolved,
					'avg_first_response_sec' => null === $stats->first_response ? null : (int) round( (float) $stats->first_response ),
				),
			);
		}

		if ( current_user_can( Caps::TICKET_VIEW ) ) {
			$urgent = TicketQueue::query(
				$me,
				array(
					'view'     => 'all',
					'sort'     => 'sla',
					'per_page' => 5,
				)
			);
			$counts = array();
			foreach ( array( 'unassigned', 'mine', 'overdue', 'all' ) as $view ) {
				$counts[ $view ] = TicketQueue::query(
					$me,
					array(
						'view'     => $view,
						'per_page' => 1,
					)
				)['total'];
			}
			$out['tickets'] = array(
				'counts' => $counts,
				'urgent' => array_values( array_filter( $urgent['items'], static fn( $t ) => in_array( $t['sla']['first_response']['state'], array( 'breached', 'due_soon' ), true ) || in_array( $t['sla']['resolution']['state'], array( 'breached', 'due_soon' ), true ) || 'urgent' === $t['priority'] ) ),
			);
		}

		foreach ( Presence::available_agents() as $agent ) {
			$out['agents'][] = array(
				'id'    => $agent->user_id,
				'name'  => Messages::agent_name( $agent->user_id ),
				'chats' => $agent->load,
				'max'   => $agent->max_chats,
			);
		}
		return new \WP_REST_Response( $out );
	}

	/** "Remind me later" or "Don't show again" on the services banner. */
	public function services_banner( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = \SoftTara\LiveChatSupport\Admin\ServicesBanner::choose( get_current_user_id(), (string) $request['choice'] );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'ok' => true ) );
	}

	public function me(): \WP_REST_Response {
		$me    = get_current_user_id();
		$agent = AgentDirectory::get( $me );
		$prefs = array();
		foreach ( array_keys( ChatNotifier::DEFAULT_PREFS ) as $key ) {
			$prefs[ $key ] = ChatNotifier::agent_pref( $me, $key );
		}
		return new \WP_REST_Response(
			array(
				'is_agent'           => (bool) $agent,
				'display_name'       => Messages::agent_name( $me ),
				'notification_prefs' => $prefs,
				'max_chats'          => $agent ? (int) $agent->max_chats : null,
				'max_tickets'        => $agent ? (int) $agent->max_tickets : null,
			)
		);
	}

	/** Agents change their own display name and email preferences; limits stay with managers. */
	public function me_update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		global $wpdb;
		$me    = get_current_user_id();
		$agent = AgentDirectory::get( $me );
		if ( ! $agent ) {
			return new \WP_Error( 'not_agent', __( 'You are not set up as an agent.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		$fields = array( 'updated_at' => Clock::now() );
		if ( null !== $request['display_name'] ) {
			$fields['display_name'] = Text::clean_line( $request['display_name'], 120 );
		}
		if ( is_array( $request['notification_prefs'] ) ) {
			$prefs = array();
			foreach ( array_keys( ChatNotifier::DEFAULT_PREFS ) as $key ) {
				$prefs[ $key ] = array_key_exists( $key, $request['notification_prefs'] ) ? (bool) $request['notification_prefs'][ $key ] : ChatNotifier::agent_pref( $me, $key );
			}
			$fields['notification_prefs'] = wp_json_encode( $prefs );
		}
		$wpdb->update( Schema::table( 'agents' ), $fields, array( 'user_id' => $me ) );
		AgentDirectory::flush( $me );
		return $this->me();
	}

	public function contacts( \WP_REST_Request $request ): \WP_REST_Response {
		$result = Contacts::search( (string) $request['q'], (int) $request['page'], (int) $request['per_page'] );
		return new \WP_REST_Response(
			array(
				'total' => $result['total'],
				'items' => array_map(
					static fn( $c ) => array(
						'id'        => (int) $c->id,
						'name'      => $c->name,
						'email'     => $c->email,
						'verified'  => (bool) $c->email_verified_at,
						'chats'     => (int) $c->chats,
						'tickets'   => (int) $c->tickets,
						'last_seen' => Text::iso( $c->last_seen_at ),
					),
					$result['items']
				),
			)
		);
	}

	/**
	 * One contact with the chats and requests this agent may see.
	 */
	public function contact( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		global $wpdb;
		$contact = Contacts::find( (int) $request['id'] );
		if ( ! $contact ) {
			return new \WP_Error( 'not_found', __( 'Contact not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$me    = get_current_user_id();
		$chats = array();
		if ( current_user_can( Caps::CHAT_VIEW ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE contact_id = %d ORDER BY id DESC LIMIT 50', Schema::table( 'conversations' ), (int) $contact->id ) );
			foreach ( $rows as $c ) {
				if ( AgentScope::can_view_conversation( $me, $c ) ) {
					$chats[] = array(
						'id'         => (int) $c->id,
						'status'     => $c->status,
						'subject'    => $c->subject,
						'created_at' => Text::iso( $c->created_at ),
						'rating'     => null === $c->rating ? null : (int) $c->rating,
					);
				}
			}
		}
		$tickets = array();
		if ( current_user_can( Caps::TICKET_VIEW ) ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE contact_id = %d OR (requester_email <> %s AND requester_email = %s) ORDER BY id DESC LIMIT 50', Schema::table( 'tickets' ), (int) $contact->id, '', $contact->email_verified_at ? $contact->email : '' ) );
			foreach ( $rows as $t ) {
				if ( AgentScope::can_view_ticket( $me, $t ) ) {
					$tickets[] = array(
						'id'           => (int) $t->id,
						'number'       => $t->ticket_number,
						'subject'      => $t->subject,
						'status'       => $t->status,
						'status_label' => Tickets::status_label( $t->status ),
						'created_at'   => Text::iso( $t->created_at ),
					);
				}
			}
		}
		$custom = json_decode( (string) $contact->custom_fields, true );
		$user   = $contact->wp_user_id ? get_userdata( (int) $contact->wp_user_id ) : null;
		return new \WP_REST_Response(
			array(
				'id'         => (int) $contact->id,
				'name'       => $contact->name,
				'email'      => $contact->email,
				'verified'   => (bool) $contact->email_verified_at,
				'locale'     => $contact->locale,
				'timezone'   => $contact->timezone,
				'first_seen' => Text::iso( $contact->first_seen_at ),
				'last_seen'  => Text::iso( $contact->last_seen_at ),
				'wp_user'    => $user ? array(
					'id'       => $user->ID,
					'login'    => $user->user_login,
					'edit_url' => current_user_can( 'edit_user', $user->ID ) ? get_edit_user_link( $user->ID ) : null,
				) : null,
				'fields'     => is_array( $custom ) ? $custom : (object) array(),
				'chats'      => $chats,
				'tickets'    => $tickets,
			)
		);
	}
}
