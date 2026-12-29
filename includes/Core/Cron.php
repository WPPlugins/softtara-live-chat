<?php
/**
 * Scheduled maintenance. Only work that genuinely needs scheduling lives here.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Core;

use SoftTara\LiveChatSupport\Auth\TicketAccessTokens;
use SoftTara\LiveChatSupport\Auth\VisitorSessions;
use SoftTara\LiveChatSupport\Services\Conversations;
use SoftTara\LiveChatSupport\Support\RateLimiter;

defined( 'ABSPATH' ) || exit;

final class Cron {

	public const DAILY_HOOK = 'softtara_slcs_daily_maintenance';
	public const SLA_HOOK   = 'softtara_slcs_sla_check';

	public static function register(): void {
		add_action( self::DAILY_HOOK, array( self::class, 'run_daily' ) );
		add_action( self::SLA_HOOK, array( \SoftTara\LiveChatSupport\Services\Sla::class, 'sweep' ) );
		add_filter( 'cron_schedules', array( self::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- five-minute SLA sweep; targets can be shorter than 15 minutes.
		// Puts the events back if they are missing (a site migration or another
		// plugin can clear WordPress's schedule).
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/**
	 * @param array<string,array<string,mixed>> $schedules
	 * @return array<string,array<string,mixed>>
	 */
	public static function schedules( $schedules ) {
		$schedules['softtara_slcs_five_minutes'] = array(
			'interval' => 5 * MINUTE_IN_SECONDS, // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- SLA targets can be shorter than 15 minutes; warnings must not arrive late.
			'display'  => __( 'Every five minutes', 'softtara-live-chat' ),
		);
		return $schedules;
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY_HOOK );
		}
		if ( ! wp_next_scheduled( self::SLA_HOOK ) ) {
			add_filter( 'cron_schedules', array( self::class, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- five-minute SLA sweep; targets can be shorter than 15 minutes.
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'softtara_slcs_five_minutes', self::SLA_HOOK ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- see schedules().
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::DAILY_HOOK );
		wp_clear_scheduled_hook( self::SLA_HOOK );
	}

	/**
	 * Removes expired security records. Each step is a single bounded DELETE.
	 *
	 * @return array<string,int> Rows removed per task.
	 */
	public static function run_daily(): array {
		return array(
			'rate_limits'   => RateLimiter::cleanup(),
			'sessions'      => VisitorSessions::purge_stale(),
			'access_tokens' => TicketAccessTokens::purge_stale(),
			'chats_closed'  => Conversations::autoclose(),
			'retention'     => array_sum( \SoftTara\LiveChatSupport\Privacy\Retention::run() ),
			'mail_log'      => \SoftTara\LiveChatSupport\Notifications\Mailer::prune(),
		);
	}
}
