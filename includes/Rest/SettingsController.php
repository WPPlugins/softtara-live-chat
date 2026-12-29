<?php
/**
 * Settings and email templates for the Settings screen.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

use SoftTara\LiveChatSupport\Auth\Capabilities as Caps;
use SoftTara\LiveChatSupport\Notifications\EmailTemplates;
use SoftTara\LiveChatSupport\Notifications\Mailer;
use SoftTara\LiveChatSupport\Services\Messages;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsController extends Controller {

	public function register(): void {
		register_rest_route(
			self::NS,
			'/settings',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get' ),
				'permission_callback' => $this->needs( Caps::SETTINGS_MANAGE ),
			)
		);
		register_rest_route(
			self::NS,
			'/settings',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'update' ),
				'permission_callback' => $this->needs( Caps::SETTINGS_MANAGE ),
				'args'                => array(
					'values' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/email-templates',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'templates' ),
				'permission_callback' => $this->needs( Caps::SETTINGS_MANAGE ),
			)
		);
		$key = '(?P<key>[a-z_]+)';
		register_rest_route(
			self::NS,
			'/email-templates/' . $key,
			array(
				'methods'             => 'PATCH',
				'callback'            => array( $this, 'template_update' ),
				'permission_callback' => $this->needs( Caps::SETTINGS_MANAGE ),
				'args'                => array(
					'subject' => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 200,
					),
					'body'    => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/email-templates/' . $key,
			array(
				'methods'             => 'DELETE',
				'callback'            => array( $this, 'template_reset' ),
				'permission_callback' => $this->needs( Caps::SETTINGS_MANAGE ),
			)
		);
		register_rest_route(
			self::NS,
			'/email-templates/' . $key . '/test',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'template_test' ),
				'permission_callback' => $this->needs( Caps::SETTINGS_MANAGE ),
			)
		);
	}

	public function get(): \WP_REST_Response {
		$schema = array();
		foreach ( Settings::schema() as $key => $def ) {
			$schema[ $key ] = array_intersect_key( $def, array_flip( array( 'type', 'min', 'max', 'choices' ) ) );
		}
		$pages = array_map(
			static fn( $p ) => array(
				'id'    => $p->ID,
				'title' => '' !== $p->post_title ? $p->post_title : '#' . $p->ID,
			),
			get_pages(
				array(
					'post_status' => 'publish',
					'sort_column' => 'post_title',
				)
			)
		);
		return new \WP_REST_Response(
			array(
				'values'     => Settings::all(),
				'defaults'   => Settings::defaults(),
				'schema'     => $schema,
				'pages'      => $pages,
				'timezone'   => wp_timezone_string(),
				'post_types' => array_values(
					array_map(
						static fn( $t ) => array(
							'name'  => $t->name,
							'label' => $t->labels->name,
						),
						array_filter( get_post_types( array( 'public' => true ), 'objects' ), static fn( $t ) => 'attachment' !== $t->name )
					)
				),
			)
		);
	}

	public function update( \WP_REST_Request $request ): \WP_REST_Response {
		$values   = (array) $request['values'];
		$adjusted = array();
		$saved    = Settings::update( $values, $adjusted );
		if ( array_intersect( array_keys( $values ), array( 'portal_page_id', 'ticket_form_page_id' ) ) ) {
			delete_option( 'softtara_slcs_portal_page_found' );
			delete_option( 'softtara_slcs_form_page_found' );
		}
		if ( array_key_exists( 'agent_heartbeat_ttl', $values ) ) {
			delete_transient( 'softtara_slcs_anyone_online' );
		}
		return new \WP_REST_Response(
			array(
				'values'   => $saved,
				'adjusted' => array_values( $adjusted ),
			)
		);
	}

	public function templates(): \WP_REST_Response {
		$stored = get_option( EmailTemplates::OPTION, array() );
		$items  = array();
		foreach ( EmailTemplates::defaults() as $key => $def ) {
			$items[] = array(
				'key'          => $key,
				'subject'      => $stored[ $key ]['subject'] ?? $def['subject'],
				'body'         => $stored[ $key ]['body'] ?? $def['body'],
				'default'      => array(
					'subject' => $def['subject'],
					'body'    => $def['body'],
				),
				'placeholders' => $def['placeholders'],
				'customized'   => isset( $stored[ $key ] ),
			);
		}
		return new \WP_REST_Response( array( 'items' => $items ) );
	}

	public function template_update( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$key      = (string) $request['key'];
		$defaults = EmailTemplates::defaults();
		if ( ! isset( $defaults[ $key ] ) ) {
			return new \WP_Error( 'not_found', __( 'Unknown email.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$subject = trim( preg_replace( '/[\r\n]+/', ' ', wp_strip_all_tags( (string) $request['subject'] ) ) );
		$body    = str_replace( array( "\r\n", "\r" ), "\n", wp_strip_all_tags( (string) $request['body'] ) );
		if ( '' === $subject || '' === trim( $body ) ) {
			return new \WP_Error( 'template_empty', __( 'An email needs a subject and some text.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		if ( strlen( $body ) > 10000 ) {
			return new \WP_Error( 'template_long', __( 'Keep the email under 10,000 characters.', 'softtara-live-chat' ), array( 'status' => 400 ) );
		}
		preg_match_all( '/\{([a-z_]+)\}/', $subject . ' ' . $body, $m );
		$unknown = array_values( array_diff( array_unique( $m[1] ), $defaults[ $key ]['placeholders'] ) );

		$stored         = get_option( EmailTemplates::OPTION, array() );
		$stored         = is_array( $stored ) ? $stored : array();
		$stored[ $key ] = array(
			'subject' => $subject,
			'body'    => $body,
		);
		update_option( EmailTemplates::OPTION, $stored, false );
		return new \WP_REST_Response(
			array(
				'saved'                => true,
				'unknown_placeholders' => $unknown,
				'subject'              => $subject,
				'body'                 => $body,
			)
		);
	}

	public function template_reset( \WP_REST_Request $request ): \WP_REST_Response {
		$stored = get_option( EmailTemplates::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		unset( $stored[ (string) $request['key'] ] );
		update_option( EmailTemplates::OPTION, $stored, false );
		return $this->templates();
	}

	/** Sends the email, filled with example values, to the person testing it. */
	public function template_test( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$key = (string) $request['key'];
		if ( ! isset( EmailTemplates::defaults()[ $key ] ) ) {
			return new \WP_Error( 'not_found', __( 'Unknown email.', 'softtara-live-chat' ), array( 'status' => 404 ) );
		}
		$user = wp_get_current_user();
		$mail = EmailTemplates::render( $key, self::sample_values() );
		$ok   = Mailer::send( 'template_test', $user->user_email, '[' . __( 'Test', 'softtara-live-chat' ) . '] ' . $mail['subject'], $mail['body'] );
		if ( ! $ok ) {
			return new \WP_Error( 'mail_failed', __( 'WordPress could not send the email. Check that this site can send mail (an SMTP plugin usually helps).', 'softtara-live-chat' ), array( 'status' => 502 ) );
		}
		return new \WP_REST_Response( array( 'sent_to' => $user->user_email ) );
	}

	/** @return array<string,string> */
	private static function sample_values(): array {
		$link = home_url( '/support/#access=example' );
		return array(
			'customer_name'  => __( 'Alex Example', 'softtara-live-chat' ),
			'customer_email' => 'alex@example.com',
			'ticket_number'  => 'ST-7KQ2M9',
			'subject'        => __( 'My order has not arrived', 'softtara-live-chat' ),
			'status'         => __( 'Open', 'softtara-live-chat' ),
			/* translators: %s: example link */
			'link_line'      => sprintf( __( "View or reply to your request:\n%s", 'softtara-live-chat' ), $link ),
			'agent_name'     => Messages::agent_name( get_current_user_id() ),
			'reply'          => __( 'Thanks for waiting. Your parcel left our warehouse this morning.', 'softtara-live-chat' ),
			'url'            => $link,
			'minutes'        => (string) Settings::get( 'portal_link_minutes' ),
			'priority'       => __( 'Normal', 'softtara-live-chat' ),
			'category'       => __( 'Orders', 'softtara-live-chat' ),
			'description'    => __( 'I ordered last week and nothing has arrived yet.', 'softtara-live-chat' ),
			'agent_link'     => admin_url( 'admin.php?page=softtara-live-chat-tickets' ),
			'due'            => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), time() + DAY_IN_SECONDS ),
			'sla_headline'   => __( 'SLA warning: first response due soon', 'softtara-live-chat' ),
			'transcript'     => __( "Alex (10:02): Hi, where is my order?\n\nSupport (10:03): Let me check that for you.", 'softtara-live-chat' ),
		);
	}
}
