<?php
/**
 * Ticket categories and forms.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Services\TicketCategories;
use SoftTara\LiveChatSupport\Services\TicketForms;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class TicketAdminController extends Controller {

	public function register(): void {
		register_rest_route(
			self::NS,
			'/ticket-categories',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'categories' ),
				'permission_callback' => $this->needs( Caps::TICKET_VIEW ),
			)
		);
		register_rest_route(
			self::NS,
			'/ticket-categories',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'category_create' ),
				'permission_callback' => $this->needs( Caps::FORMS_MANAGE ),
				'args'                => $this->category_args( true ),
			)
		);
		register_rest_route(
			self::NS,
			'/ticket-categories/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'category_update' ),
				'permission_callback' => $this->needs( Caps::FORMS_MANAGE ),
				'args'                => $this->id_arg() + $this->category_args( false ),
			)
		);
		register_rest_route(
			self::NS,
			'/ticket-categories/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'category_delete' ),
				'permission_callback' => $this->needs( Caps::FORMS_MANAGE ),
				'args'                => $this->id_arg() + array(
					'reassign_to' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'confirm'     => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/ticket-forms',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'forms' ),
				'permission_callback' => $this->needs( Caps::FORMS_MANAGE ),
			)
		);
		register_rest_route(
			self::NS,
			'/ticket-forms/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'form_get' ),
				'permission_callback' => $this->needs( Caps::FORMS_MANAGE ),
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/ticket-forms/(?P<id>\d+)',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'form_update' ),
				'permission_callback' => $this->needs( Caps::FORMS_MANAGE ),
				'args'                => $this->id_arg() + array(
					'fields' => array(
						'type'     => 'array',
						'required' => true,
					),
				),
			)
		);
	}

	public function categories(): \WP_REST_Response {
		$manage = current_user_can( Caps::FORMS_MANAGE );
		$items  = array();
		foreach ( TicketCategories::all( $manage ) as $c ) {
			$item = array(
				'id'     => (int) $c->id,
				'name'   => $c->name,
				'status' => $c->status,
			);
			if ( $manage ) {
				$overrides = json_decode( (string) $c->sla_overrides, true );
				$item     += array(
					'slug'             => $c->slug,
					'description'      => (string) $c->description,
					'default_team_id'  => $c->default_team_id ? (int) $c->default_team_id : null,
					'default_priority' => $c->default_priority,
					'sla_overrides'    => is_array( $overrides ) ? $overrides : (object) array(),
					'sort_order'       => (int) $c->sort_order,
				);
			}
			$items[] = $item;
		}
		return new \WP_REST_Response( array( 'items' => $items ) );
	}

	public function category_create( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$id = TicketCategories::create( $this->category_input( $request ) );
		return is_wp_error( $id ) ? $id : new \WP_REST_Response( array( 'id' => $id ), 201 );
	}

	public function category_update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = TicketCategories::update( (int) $request['id'], $this->category_input( $request ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'id' => (int) $request['id'] ) );
	}

	public function category_delete( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		if ( true !== $request['confirm'] ) {
			return new \WP_Error( 'confirm_required', __( 'Confirm that you want to delete this category.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		$result = TicketCategories::delete( (int) $request['id'], $request['reassign_to'] ? (int) $request['reassign_to'] : null );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function forms(): \WP_REST_Response {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, is_default FROM %i ORDER BY is_default DESC, id ASC', \SoftTara\LiveChatSupport\Database\Schema::table( 'ticket_forms' ) ) );
		return new \WP_REST_Response(
			array(
				'items' => array_map(
					static fn( $r ) => array(
						'id'         => (int) $r->id,
						'name'       => $r->name,
						'is_default' => (bool) $r->is_default,
					),
					$rows
				),
			)
		);
	}

	public function form_get( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$form = TicketForms::find( (int) $request['id'] );
		if ( ! $form ) {
			return new \WP_Error( 'not_found', __( 'That form no longer exists.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		return new \WP_REST_Response(
			array(
				'id'         => (int) $form->id,
				'name'       => $form->name,
				'is_default' => (bool) $form->is_default,
				'fields'     => TicketForms::fields( $form ),
				'types'      => TicketForms::TYPES,
			)
		);
	}

	public function form_update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$result = TicketForms::update_fields( (int) $request['id'], (array) $request['fields'] );
		return is_wp_error( $result ) ? $result : $this->form_get( $request );
	}

	/** @return array<string,mixed> */
	private function category_input( \WP_REST_Request $request ): array {
		$data = array();
		foreach ( array( 'name', 'description', 'default_team_id', 'default_priority', 'sla_overrides', 'sort_order', 'status' ) as $key ) {
			if ( $request->has_param( $key ) ) {
				$data[ $key ] = $request[ $key ];
			}
		}
		return $data;
	}

	/** @return array<string,array<string,mixed>> */
	private function category_args( bool $creating ): array {
		return array(
			'name'             => array(
				'type'      => 'string',
				'maxLength' => 120,
				'required'  => $creating,
			),
			'description'      => array(
				'type'      => 'string',
				'maxLength' => 2000,
			),
			'default_team_id'  => array(
				'type'    => array( 'integer', 'null' ),
				'minimum' => 1,
			),
			'default_priority' => array(
				'type' => 'string',
				'enum' => array( '', 'low', 'normal', 'high', 'urgent' ),
			),
			'sla_overrides'    => array( 'type' => 'object' ),
			'sort_order'       => array( 'type' => 'integer' ),
			'status'           => array(
				'type' => 'string',
				'enum' => array( 'active', 'archived' ),
			),
		);
	}
}
