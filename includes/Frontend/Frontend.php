<?php
/**
 * Front-end: the chat widget, the ticket form and the customer portal.
 *
 * Scripts load only where they are used: the widget on pages where it is
 * shown, the support script only on pages with a support shortcode. The page
 * HTML carries no visitor-specific data, so full-page caching stays safe for
 * signed-out visitors; everything personal is fetched from the REST API.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Frontend;

use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\PortalLinks;
use SoftTara\LiveChatSupport\Support\Settings;

defined( 'ABSPATH' ) || exit;

final class Frontend {

	private static bool $widget_requested = false;

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'maybe_enqueue_widget' ) );
		add_action( 'wp_footer', array( self::class, 'late_widget' ), 5 );
		add_shortcode( 'softtara_live_chat', array( self::class, 'shortcode_chat' ) );
		add_shortcode( PortalLinks::FORM_SHORTCODE, array( self::class, 'shortcode_form' ) );
		add_shortcode( PortalLinks::SHORTCODE, array( self::class, 'shortcode_portal' ) );
		PortalLinks::register_hooks();
	}

	public static function widget_allowed(): bool {
		if ( ! Settings::get( 'widget_enabled' ) || ! Settings::get( 'chat_enabled' ) || is_admin() ) {
			return false;
		}
		if ( Settings::get( 'widget_hide_mobile' ) && wp_is_mobile() ) {
			return false;
		}
		/**
		 * Filters whether the chat widget appears on the current request.
		 *
		 * @param bool $show
		 */
		return (bool) apply_filters( 'softtara_slcs_show_widget', true );
	}

	public static function maybe_enqueue_widget(): void {
		if ( self::is_preview() ) {
			add_filter( 'show_admin_bar', '__return_false' );
			self::enqueue_widget();
			return;
		}
		if ( self::widget_allowed() && self::shown_here() ) {
			self::enqueue_widget();
		}
	}

	/**
	 * "On every page" or "on selected content types", minus excluded pages.
	 * The shortcode is an explicit placement and works on any page.
	 */
	public static function shown_here(): bool {
		$mode = (string) Settings::get( 'widget_display' );
		if ( 'shortcode' === $mode ) {
			return false;
		}
		$id = is_singular() ? (int) get_queried_object_id() : 0;
		if ( $id && in_array( $id, (array) Settings::get( 'widget_exclude_ids' ), true ) ) {
			return false;
		}
		if ( 'selected' === $mode ) {
			$types = (array) Settings::get( 'widget_post_types' );
			return $types && is_singular( $types );
		}
		return true;
	}

	/**
	 * Settings-screen preview: the real widget on the real site, for
	 * administrators only, with unsaved values validated like saved ones.
	 */
	public static function is_preview(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- verified on the next line.
		return isset( $_GET['stlc_preview'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['stlc_preview'] ) ), 'softtara_slcs_preview' )
			&& current_user_can( \SoftTara\LiveChatSupport\Auth\Capabilities::SETTINGS_MANAGE );
		// phpcs:enable
	}

	/** @return array<string,mixed> Validated unsaved values for the preview. */
	private static function preview_overrides(): array {
		$raw     = isset( $_GET['stlc_cfg'] ) ? json_decode( wp_unslash( (string) $_GET['stlc_cfg'] ), true ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only called after is_preview() verified the nonce; each value is validated by Settings::sanitize_value().
		$out     = array();
		$allowed = array( 'widget_accent', 'widget_title', 'widget_greeting', 'widget_offline_message', 'widget_position', 'widget_offset_x', 'widget_offset_y', 'widget_heading', 'widget_brand' );
		foreach ( is_array( $raw ) ? $raw : array() as $key => $value ) {
			if ( in_array( $key, $allowed, true ) ) {
				$out[ $key ] = Settings::sanitize_value( $key, $value );
			}
		}
		return $out;
	}

	/** The [softtara_live_chat] shortcode shows the widget on that page. */
	public static function shortcode_chat(): string {
		if ( self::widget_allowed() ) {
			self::$widget_requested = true;
			self::enqueue_widget();
		}
		return '';
	}

	/** Shortcodes run after wp_enqueue_scripts on block themes too; scripts enqueued then print in the footer. */
	public static function late_widget(): void {
		if ( self::$widget_requested ) {
			self::enqueue_widget();
		}
	}

	private static function enqueue_widget(): void {
		if ( wp_script_is( 'softtara-slcs-widget', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script(
			'softtara-slcs-widget',
			SOFTTARA_SLCS_URL . 'assets/widget.js',
			array(),
			\SoftTara\LiveChatSupport\Support\Asset::version( 'assets/widget.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'softtara-slcs-widget', 'window.SofttaraChat = ' . wp_json_encode( self::widget_config() ) . ';', 'before' );
	}

	public static function shortcode_form(): string {
		self::enqueue_support();
		return self::mount( 'ticket-form', __( 'Turn on JavaScript to send a support request.', 'softtara-live-chat' ) );
	}

	public static function shortcode_portal(): string {
		self::enqueue_support();
		return self::mount( 'portal', __( 'Turn on JavaScript to see your support requests.', 'softtara-live-chat' ) );
	}

	private static function mount( string $kind, string $noscript ): string {
		return '<div class="stlc-support" data-stlc="' . esc_attr( $kind ) . '" aria-live="polite"><noscript><p>' . esc_html( $noscript ) . '</p></noscript></div>';
	}

	private static function enqueue_support(): void {
		if ( wp_script_is( 'softtara-slcs-support', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_style( 'softtara-slcs-support', SOFTTARA_SLCS_URL . 'assets/support.css', array(), \SoftTara\LiveChatSupport\Support\Asset::version( 'assets/support.css' ) );
		wp_add_inline_style( 'softtara-slcs-support', '.stlc-support{--stlc-accent:' . Settings::get( 'widget_accent' ) . ';}' );
		wp_enqueue_script(
			'softtara-slcs-support',
			SOFTTARA_SLCS_URL . 'assets/support.js',
			array(),
			\SoftTara\LiveChatSupport\Support\Asset::version( 'assets/support.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'softtara-slcs-support', 'window.SofttaraSupport = ' . wp_json_encode( self::support_config() ) . ';', 'before' );
	}

	/** @return array<string,mixed> */
	private static function common_config(): array {
		return array(
			'rest'  => esc_url_raw( rest_url( 'softtara-live-chat/v1/' ) ),
			// Only signed-in users get a nonce, so cached pages for visitors stay generic.
			'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
			'lang'  => get_bloginfo( 'language' ),
			'rtl'   => is_rtl(),
		);
	}

	/** @return array<string,mixed> */
	public static function widget_config(): array {
		$over = self::is_preview() ? self::preview_overrides() : array();
		$v    = static fn( string $key ) => array_key_exists( $key, $over ) ? $over[ $key ] : Settings::get( $key );
		return self::common_config() + array(
			'css'         => SOFTTARA_SLCS_URL . 'assets/widget.css?ver=' . rawurlencode( \SoftTara\LiveChatSupport\Support\Asset::version( 'assets/widget.css' ) ),
			'position'    => $v( 'widget_position' ),
			'accent'      => $v( 'widget_accent' ),
			'offsetX'     => (int) $v( 'widget_offset_x' ),
			'offsetY'     => (int) $v( 'widget_offset_y' ),
			'heading'     => (string) $v( 'widget_heading' ),
			'brand'       => (string) $v( 'widget_brand' ),
			'sound'       => (bool) Settings::get( 'widget_sound' ),
			'transcripts' => (bool) Settings::get( 'chat_transcripts' ),
			'poll'        => (int) Settings::get( 'poll_interval' ),
			'preview'     => self::is_preview(),
			'site'        => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'title'       => '' !== $v( 'widget_title' ) ? $v( 'widget_title' ) : __( 'Chat with us', 'softtara-live-chat' ),
			'greeting'    => '' !== $v( 'widget_greeting' ) ? $v( 'widget_greeting' ) : __( 'Ask us anything. We reply here, and by email if you leave before we answer.', 'softtara-live-chat' ),
			'offline'     => '' !== $v( 'widget_offline_message' ) ? $v( 'widget_offline_message' ) : __( 'Nobody is online right now. Leave a message and we will reply by email.', 'softtara-live-chat' ),
			'uploads'     => self::uploads(),
			'portalUrl'   => PortalLinks::page_url(),
			'formUrl'     => PortalLinks::form_url(),
			'consent'     => \SoftTara\LiveChatSupport\Privacy\Consent::config(),
			'i18n'        => Strings::widget(),
		);
	}

	/** @return array<string,mixed> */
	public static function support_config(): array {
		return self::common_config() + array(
			'uploads'   => self::uploads(),
			'portalUrl' => PortalLinks::page_url(),
			'formUrl'   => PortalLinks::form_url(),
			'i18n'      => Strings::support(),
		);
	}

	/** @return array<string,mixed> */
	private static function uploads(): array {
		return array(
			'enabled'  => (bool) Settings::get( 'attachments_enabled' ),
			'maxMb'    => (int) Settings::get( 'attachment_max_mb' ),
			'types'    => explode( ',', (string) Settings::get( 'attachment_types' ) ),
			'maxFiles' => Attachments::MAX_PER_MESSAGE,
		);
	}
}
