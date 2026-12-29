<?php
/**
 * An optional note from the plugin's authors offering website design and
 * development, shown only to administrators on the plugin's own screens.
 *
 * Schedule, per administrator and per site:
 * - first time: the full banner;
 * - "Remind me later" or the close button: hidden for 7 days, then 20 days,
 *   then 30 days each time after that, coming back as a slim reminder;
 * - "Don't show again": hidden permanently.
 *
 * Nothing is loaded from outside the site when it shows, and its links carry
 * no tracking. Developers can turn it off entirely:
 *     add_filter( 'softtara_slcs_show_services_banner', '__return_false' );
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Admin;

use SoftTara\LiveChatSupport\Frontend\Strings;

defined( 'ABSPATH' ) || exit;

final class ServicesBanner {

	/** Per-site user option holding the schedule. */
	public const KEY = 'softtara_slcs_services_banner';

	/** Days hidden after the 1st, 2nd and every later "remind me later". */
	public const SNOOZE_DAYS = array( 7, 20, 30 );

	public const ACTION   = 'softtara_slcs_services_banner';
	public const WHATSAPP = '8801720175669';
	public const PHONE    = '+880 1720-175669';
	public const SITE     = 'https://softtara.com';

	public static function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_form' ) );
	}

	/**
	 * @return array{dismissals:int,next:int,never:bool}
	 */
	public static function state( int $user_id ): array {
		$raw = get_user_option( self::KEY, $user_id );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'dismissals' => max( 0, (int) ( $raw['dismissals'] ?? 0 ) ),
			'next'       => max( 0, (int) ( $raw['next'] ?? 0 ) ),
			'never'      => ! empty( $raw['never'] ),
		);
	}

	private static function save( int $user_id, array $state ): void {
		update_user_option( $user_id, self::KEY, $state ); // Per site on multisite.
	}

	public static function should_show( int $user_id, ?int $now = null ): bool {
		if ( ! $user_id || ! user_can( $user_id, 'manage_options' ) ) {
			return false;
		}
		/**
		 * Whether to offer Softtara's website services to this administrator.
		 *
		 * @param bool $show    Default true.
		 * @param int  $user_id The administrator.
		 */
		if ( ! apply_filters( 'softtara_slcs_show_services_banner', true, $user_id ) ) {
			return false;
		}
		$state = self::state( $user_id );
		return ! $state['never'] && ( $now ?? time() ) >= $state['next'];
	}

	/** "full" the first time, "slim" after it has been put off once. */
	public static function variant( int $user_id ): string {
		return 0 === self::state( $user_id )['dismissals'] ? 'full' : 'slim';
	}

	/** Remind me later (or close): returns when it shows again. */
	public static function snooze( int $user_id, ?int $now = null ): int {
		$state = self::state( $user_id );
		++$state['dismissals'];
		$days          = self::SNOOZE_DAYS[ min( $state['dismissals'], count( self::SNOOZE_DAYS ) ) - 1 ];
		$state['next'] = ( $now ?? time() ) + $days * DAY_IN_SECONDS;
		self::save( $user_id, $state );
		return $state['next'];
	}

	/** Don't show again: permanent, as the button says. */
	public static function never( int $user_id ): void {
		$state          = self::state( $user_id );
		$state['never'] = true;
		self::save( $user_id, $state );
	}

	/** @return true|\WP_Error */
	public static function choose( int $user_id, string $choice ) {
		if ( 'later' === $choice ) {
			self::snooze( $user_id );
			return true;
		}
		if ( 'never' === $choice ) {
			self::never( $user_id );
			return true;
		}
		return new \WP_Error( 'invalid_choice', __( 'Unknown choice.', 'softtara-live-chat' ), array( 'status' => 400 ) );
	}

	/** Plain links: no tracking parameters. */
	public static function whatsapp_url(): string {
		return 'https://wa.me/' . self::WHATSAPP . '?text=' . rawurlencode( __( 'Hi Softtara, I’d like to talk about a website.', 'softtara-live-chat' ) );
	}

	/**
	 * What the workspace needs to draw the banner, or null when it should not show.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function config( int $user_id ): ?array {
		if ( ! self::should_show( $user_id ) ) {
			return null;
		}
		return array(
			'variant'  => self::variant( $user_id ),
			'whatsapp' => self::whatsapp_url(),
			'site'     => self::SITE,
			'phone'    => self::PHONE,
			'text'     => Strings::services_banner(),
		);
	}

	/** System status screen: the same banner as plain HTML with working forms (no JavaScript needed). */
	public static function render(): void {
		$cfg = self::config( get_current_user_id() );
		if ( ! $cfg ) {
			return;
		}
		$t    = $cfg['text'];
		$slim = 'slim' === $cfg['variant'];
		$form = admin_url( 'admin-post.php' );
		?>
		<section class="stlc-promo<?php echo $slim ? ' is-slim' : ''; ?>" aria-labelledby="stlc-promo-title">
			<span class="stlc-promo-mark" aria-hidden="true">S</span>
			<div class="stlc-promo-body">
				<?php if ( ! $slim ) : ?>
					<p class="stlc-promo-from"><?php echo esc_html( $t['from'] ); ?></p>
					<h2 class="stlc-promo-title" id="stlc-promo-title"><?php echo esc_html( $t['title'] ); ?></h2>
					<p class="stlc-promo-text"><?php echo esc_html( $t['body'] ); ?></p>
				<?php else : ?>
					<p class="stlc-promo-text"><strong id="stlc-promo-title"><?php echo esc_html( $t['slimTitle'] ); ?></strong> <?php echo esc_html( $t['slimBody'] ); ?></p>
				<?php endif; ?>
				<form class="stlc-promo-actions" method="post" action="<?php echo esc_url( $form ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
					<?php wp_nonce_field( self::ACTION ); ?>
					<a class="stlc-promo-wa" href="<?php echo esc_url( $cfg['whatsapp'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $slim ? $t['whatsappShort'] : $t['whatsapp'] ); ?></a>
					<a class="stlc-promo-site" href="<?php echo esc_url( $cfg['site'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $slim ? $t['visitShort'] : $t['visit'] ); ?></a>
					<?php if ( ! $slim ) : ?>
						<span class="stlc-promo-call"><?php echo esc_html( sprintf( $t['call'], $cfg['phone'] ) ); ?></span>
					<?php endif; ?>
					<span class="stlc-promo-gap"></span>
					<span class="stlc-promo-dismiss">
						<?php if ( ! $slim ) : ?>
							<button type="submit" name="choice" value="later" class="stlc-promo-link"><?php echo esc_html( $t['later'] ); ?></button>
						<?php endif; ?>
						<button type="submit" name="choice" value="never" class="stlc-promo-link"><?php echo esc_html( $t['never'] ); ?></button>
					</span>
					<button type="submit" name="choice" value="later" class="stlc-promo-close" aria-label="<?php echo esc_attr( $t['close'] ); ?>"><span aria-hidden="true">&times;</span></button>
				</form>
			</div>
		</section>
		<?php
	}

	/** Form posts from the System status screen. */
	public static function handle_form(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'softtara-live-chat' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		$choice = isset( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		self::choose( get_current_user_id(), $choice );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . Menu::STATUS_SLUG ) );
		exit;
	}
}
