<?php
/**
 * Plain-text email templates with {placeholders}.
 *
 * Defaults live here; site owners' edits are stored in an option (edited on
 * the settings screen in Milestone 5) and can be filtered.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Notifications;

defined( 'ABSPATH' ) || exit;

final class EmailTemplates {

	public const OPTION = 'softtara_slcs_email_templates';

	/** @return array<string,array{subject:string,body:string,placeholders:string[]}> */
	public static function defaults(): array {
		$customer = array( 'customer_name', 'ticket_number', 'subject', 'status', 'link_line', 'site_name' );
		return array(
			'ticket_received'      => array(
				'subject'      => __( '[{ticket_number}] {subject}', 'softtara-live-chat' ),
				'body'         => __( "Hi {customer_name},\n\nThanks for contacting {site_name}. We have received your request and will reply as soon as we can.\n\nTicket: {ticket_number}\nSubject: {subject}\nStatus: {status}\n\n{link_line}", 'softtara-live-chat' ),
				'placeholders' => $customer,
			),
			'ticket_reply'         => array(
				'subject'      => __( '[{ticket_number}] {subject}', 'softtara-live-chat' ),
				'body'         => __( "Hi {customer_name},\n\n{agent_name} replied to your request:\n\n{reply}\n\n{link_line}", 'softtara-live-chat' ),
				'placeholders' => array_merge( $customer, array( 'agent_name', 'reply' ) ),
			),
			'ticket_status'        => array(
				'subject'      => __( '[{ticket_number}] Your request is now {status}', 'softtara-live-chat' ),
				'body'         => __( "Hi {customer_name},\n\nYour request \"{subject}\" is now {status}.\n\n{link_line}", 'softtara-live-chat' ),
				'placeholders' => $customer,
			),
			'portal_link'          => array(
				'subject'      => __( 'Your sign-in link for {site_name} support', 'softtara-live-chat' ),
				'body'         => __( "Use this link to see your support requests. It works once and expires in {minutes} minutes.\n\n{url}\n\nIf you did not ask for this, you can ignore this email.", 'softtara-live-chat' ),
				'placeholders' => array( 'url', 'minutes', 'site_name' ),
			),
			'chat_transcript'      => array(
				'subject'      => __( 'Your chat with {site_name}', 'softtara-live-chat' ),
				'body'         => __( "Hi {customer_name},\n\nHere is a copy of your chat with {site_name}.\n\n{transcript}", 'softtara-live-chat' ),
				'placeholders' => array( 'customer_name', 'transcript', 'site_name' ),
			),
			'agent_new_ticket'     => array(
				'subject'      => __( '[{ticket_number}] New ticket: {subject}', 'softtara-live-chat' ),
				'body'         => __( "{customer_name} <{customer_email}> opened a ticket.\n\nPriority: {priority}\nCategory: {category}\n\n{description}\n\nOpen it: {agent_link}", 'softtara-live-chat' ),
				'placeholders' => array( 'ticket_number', 'subject', 'customer_name', 'customer_email', 'priority', 'category', 'description', 'agent_link', 'site_name' ),
			),
			'agent_assigned'       => array(
				'subject'      => __( '[{ticket_number}] Assigned to you: {subject}', 'softtara-live-chat' ),
				'body'         => __( "Ticket {ticket_number} from {customer_name} is now yours.\n\nPriority: {priority}\nDue: {due}\n\nOpen it: {agent_link}", 'softtara-live-chat' ),
				'placeholders' => array( 'ticket_number', 'subject', 'customer_name', 'priority', 'due', 'agent_link', 'site_name' ),
			),
			'agent_customer_reply' => array(
				'subject'      => __( '[{ticket_number}] Customer replied: {subject}', 'softtara-live-chat' ),
				'body'         => __( "{customer_name} replied:\n\n{reply}\n\nOpen it: {agent_link}", 'softtara-live-chat' ),
				'placeholders' => array( 'ticket_number', 'subject', 'customer_name', 'reply', 'agent_link', 'site_name' ),
			),
			'agent_sla'            => array(
				'subject'      => __( '[{ticket_number}] {sla_headline}', 'softtara-live-chat' ),
				'body'         => __( "{sla_headline}\n\nTicket: {ticket_number}\nSubject: {subject}\nPriority: {priority}\nDue: {due}\n\nOpen it: {agent_link}", 'softtara-live-chat' ),
				'placeholders' => array( 'ticket_number', 'subject', 'priority', 'due', 'sla_headline', 'agent_link', 'site_name' ),
			),
		);
	}

	/**
	 * @param array<string,string|int> $vars
	 * @return array{subject:string,body:string}
	 */
	public static function render( string $key, array $vars ): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION, array() );
		$template = array(
			'subject' => $stored[ $key ]['subject'] ?? $defaults[ $key ]['subject'],
			'body'    => $stored[ $key ]['body'] ?? $defaults[ $key ]['body'],
		);
		/**
		 * Filters an email template before placeholders are replaced.
		 *
		 * @param array{subject:string,body:string} $template
		 * @param string                            $key
		 */
		$template = apply_filters( 'softtara_slcs_email_template', $template, $key );

		$vars += array( 'site_name' => Mailer::site_name() );
		$map   = array();
		foreach ( $vars as $name => $value ) {
			$map[ '{' . $name . '}' ] = (string) $value;
		}
		$subject_map = array_map( static fn( $v ) => trim( preg_replace( '/[\r\n]+/', ' ', $v ) ), $map );
		return array(
			'subject' => strtr( $template['subject'], $subject_map ),
			'body'    => strtr( $template['body'], $map ),
		);
	}
}
