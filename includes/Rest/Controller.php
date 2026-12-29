<?php
/**
 * Shared REST helpers.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

defined( 'ABSPATH' ) || exit;

abstract class Controller {

	public const NS = 'softtara-live-chat/v1';

	/**
	 * Visitor routes must carry this header. Browsers cannot add a custom
	 * header to a cross-site form post, and cross-origin scripts need a CORS
	 * preflight that WordPress does not allow for it, so this blocks CSRF and
	 * cross-origin reads on top of the SameSite=Lax session cookie.
	 */
	public const VISITOR_HEADER = 'X-Softtara-Request';

	abstract public function register(): void;

	/** @return true|\WP_Error */
	public function visitor_permission( \WP_REST_Request $request ) {
		if ( '1' !== (string) $request->get_header( 'x_softtara_request' ) ) {
			return new \WP_Error( 'missing_request_header', __( 'This request must come from the support widget.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * @return callable Permission callback requiring a logged-in user with $cap.
	 */
	protected function needs( string $cap ): callable {
		return static function () use ( $cap ) {
			if ( ! is_user_logged_in() ) {
				return new \WP_Error( 'rest_not_logged_in', __( 'Sign in to continue.', 'softtara-live-chat' ), array( 'status' => 401 ) );
			}
			return current_user_can( $cap )
				? true
				: new \WP_Error( 'rest_forbidden', __( 'You do not have permission to do that.', 'softtara-live-chat' ), array( 'status' => 403 ) );
		};
	}

	/**
	 * @param mixed $result Value or WP_Error.
	 */
	protected function respond( mixed $result, int $status = 200 ): \WP_REST_Response|\WP_Error {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( $result, $status );
	}

	/** @return array<string,array<string,mixed>> */
	protected function id_arg(): array {
		return array(
			'id' => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/** @return array<string,array<string,mixed>> */
	protected function cursor_args(): array {
		return array(
			'after_id'  => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'before_id' => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'limit'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 100,
				'default' => 50,
			),
		);
	}

	protected static function not_found(): \WP_Error {
		return new \WP_Error( 'not_found', __( 'Chat not found.', 'softtara-live-chat' ), array( 'status' => 404 ) );
	}
}
