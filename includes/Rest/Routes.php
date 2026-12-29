<?php
/**
 * Registers every REST controller.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Rest;

defined( 'ABSPATH' ) || exit;

final class Routes {

	public static function register(): void {
		foreach ( array( new VisitorController(), new AgentChatController(), new AgentAdminController(), new TicketPublicController(), new AgentTicketController(), new TicketAdminController(), new AttachmentController(), new CannedReplyController(), new DeskController(), new SettingsController(), new ReportsController() ) as $controller ) {
			$controller->register();
		}
	}
}
