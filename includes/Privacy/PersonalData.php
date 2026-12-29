<?php
/**
 * WordPress personal-data tools (Tools → Export / Erase Personal Data) and
 * suggested privacy-policy text.
 *
 * Export: the contact record, consent, chats and requests with the messages
 * the person wrote or was sent. Private staff notes are excluded unless the
 * softtara_slcs_export_include_notes filter returns true.
 *
 * Erase (one pass, so no record is skipped): anonymises. The person's name, email, IP, browsing context and
 * everything they wrote or uploaded are removed; staff replies are kept so
 * the business record stays coherent, which WordPress reports as retained.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Privacy;

use SoftTara\LiveChatSupport\Auth\TicketAccessTokens;
use SoftTara\LiveChatSupport\Auth\VisitorSessions;
use SoftTara\LiveChatSupport\Database\Schema;
use SoftTara\LiveChatSupport\Services\Attachments;
use SoftTara\LiveChatSupport\Services\Contacts;
use SoftTara\LiveChatSupport\Services\Tickets;
use SoftTara\LiveChatSupport\Support\Clock;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own indexed tables; live chat and ticket state must not be served from a stale cache.

final class PersonalData {

	private const PER_PAGE = 25;
	public const REMOVED   = '[removed at the person’s request]';

	public static function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'erasers' ) );
		add_action( 'admin_init', array( self::class, 'policy_text' ) );
	}

	/** @param array<string,array<string,mixed>> $exporters */
	public static function exporters( $exporters ) {
		$exporters['softtara-live-chat'] = array(
			'exporter_friendly_name' => __( 'Softtara Live Chat & Support', 'softtara-live-chat' ),
			'callback'               => array( self::class, 'export' ),
		);
		return $exporters;
	}

	/** @param array<string,array<string,mixed>> $erasers */
	public static function erasers( $erasers ) {
		$erasers['softtara-live-chat'] = array(
			'eraser_friendly_name' => __( 'Softtara Live Chat & Support', 'softtara-live-chat' ),
			'callback'             => array( self::class, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Everything stored about one email address, as a stable ordered list.
	 *
	 * @return array<int,array{0:string,1:int}>
	 */
	private static function inventory( string $email ): array {
		global $wpdb;
		$email = Contacts::normalize_email( $email );
		if ( '' === $email ) {
			return array();
		}
		$contacts = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s ORDER BY id', Schema::table( 'contacts' ), $email ) ) );
		$items    = array();
		foreach ( $contacts as $id ) {
			$items[] = array( 'contact', $id );
		}
		if ( $contacts ) {
			$in    = implode( ',', array_fill( 0, count( $contacts ), '%d' ) );
			$convs = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE contact_id IN ({$in}) ORDER BY id", array_merge( array( Schema::table( 'conversations' ) ), $contacts ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $convs as $id ) {
				$items[] = array( 'conversation', (int) $id );
			}
		}
		if ( $contacts ) {
			$in  = implode( ',', array_fill( 0, count( $contacts ), '%d' ) );
			$sql = $wpdb->prepare( "SELECT id FROM %i WHERE requester_email = %s OR contact_id IN ({$in}) ORDER BY id", array_merge( array( Schema::table( 'tickets' ), $email ), $contacts ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only %d placeholders; values passed as one array.
		} else {
			$sql = $wpdb->prepare( 'SELECT id FROM %i WHERE requester_email = %s ORDER BY id', Schema::table( 'tickets' ), $email );
		}
		$tickets = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared just above.
		foreach ( $tickets as $id ) {
			$items[] = array( 'ticket', (int) $id );
		}
		return $items;
	}

	/**
	 * @return array{data:array<int,array<string,mixed>>,done:bool}
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$items = self::inventory( (string) $email );
		$slice = array_slice( $items, ( max( 1, (int) $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$notes = (bool) apply_filters( 'softtara_slcs_export_include_notes', false );
		$data  = array();

		foreach ( $slice as [ $kind, $id ] ) {
			if ( 'contact' === $kind ) {
				$c = Contacts::find( $id );
				if ( ! $c ) {
					continue;
				}
				$custom  = json_decode( (string) $c->custom_fields, true );
				$consent = is_array( $custom ) && isset( $custom['_consent'] ) ? $custom['_consent'] : null;
				$fields  = array(
					array(
						'name'  => __( 'Name', 'softtara-live-chat' ),
						'value' => $c->name,
					),
					array(
						'name'  => __( 'Email', 'softtara-live-chat' ),
						'value' => $c->email,
					),
					array(
						'name'  => __( 'Language', 'softtara-live-chat' ),
						'value' => $c->locale,
					),
					array(
						'name'  => __( 'Time zone', 'softtara-live-chat' ),
						'value' => $c->timezone,
					),
					array(
						'name'  => __( 'First seen', 'softtara-live-chat' ),
						'value' => $c->first_seen_at . ' UTC',
					),
					array(
						'name'  => __( 'Last seen', 'softtara-live-chat' ),
						'value' => $c->last_seen_at . ' UTC',
					),
				);
				if ( $consent ) {
					$fields[] = array(
						'name'  => __( 'Consent given', 'softtara-live-chat' ),
						'value' => $consent['at'] . ' UTC (' . $consent['where'] . '): ' . $consent['text'],
					);
				}
				$data[] = array(
					'group_id'    => 'softtara-contacts',
					'group_label' => __( 'Support contact details', 'softtara-live-chat' ),
					'item_id'     => 'contact-' . $id,
					'data'        => $fields,
				);
			} elseif ( 'conversation' === $kind ) {
				$c = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'conversations' ), $id ) );
				if ( ! $c ) {
					continue;
				}
				$fields = array(
					array(
						'name'  => __( 'Started', 'softtara-live-chat' ),
						'value' => $c->created_at . ' UTC',
					),
					array(
						'name'  => __( 'Page', 'softtara-live-chat' ),
						'value' => (string) $c->page_url,
					),
					array(
						'name'  => __( 'Device', 'softtara-live-chat' ),
						'value' => trim( $c->browser . ' ' . $c->os . ' ' . $c->device ),
					),
					array(
						'name'  => __( 'IP address', 'softtara-live-chat' ),
						'value' => $c->ip_address ? (string) inet_ntop( $c->ip_address ) : '',
					),
					array(
						'name'  => __( 'Rating', 'softtara-live-chat' ),
						'value' => null === $c->rating ? '' : $c->rating . '/5 ' . (string) $c->rating_comment,
					),
					array(
						'name'  => __( 'Messages', 'softtara-live-chat' ),
						'value' => self::transcript( 'messages', 'conversation_id', $id, $notes ),
					),
				);
				$data[] = array(
					'group_id'    => 'softtara-chats',
					'group_label' => __( 'Chats', 'softtara-live-chat' ),
					'item_id'     => 'chat-' . $id,
					'data'        => array_values( array_filter( $fields, static fn( $f ) => '' !== $f['value'] ) ),
				);
			} else {
				$t = Tickets::find( $id );
				if ( ! $t ) {
					continue;
				}
				$fields = array(
					array(
						'name'  => __( 'Request number', 'softtara-live-chat' ),
						'value' => $t->ticket_number,
					),
					array(
						'name'  => __( 'Subject', 'softtara-live-chat' ),
						'value' => $t->subject,
					),
					array(
						'name'  => __( 'Name given', 'softtara-live-chat' ),
						'value' => $t->requester_name,
					),
					array(
						'name'  => __( 'Email given', 'softtara-live-chat' ),
						'value' => $t->requester_email,
					),
					array(
						'name'  => __( 'Opened', 'softtara-live-chat' ),
						'value' => $t->created_at . ' UTC',
					),
					array(
						'name'  => __( 'Status', 'softtara-live-chat' ),
						'value' => Tickets::status_label( $t->status ),
					),
				);
				$custom = json_decode( (string) $t->custom_fields, true );
				foreach ( is_array( $custom ) ? $custom : array() as $f ) {
					$fields[] = array(
						'name'  => (string) $f['label'],
						'value' => is_array( $f['value'] ) ? implode( ', ', $f['value'] ) : (string) $f['value'],
					);
				}
				$fields[] = array(
					'name'  => __( 'Messages', 'softtara-live-chat' ),
					'value' => self::transcript( 'ticket_replies', 'ticket_id', $id, $notes ),
				);
				$data[]   = array(
					'group_id'    => 'softtara-tickets',
					'group_label' => __( 'Support requests', 'softtara-live-chat' ),
					'item_id'     => 'ticket-' . $id,
					'data'        => $fields,
				);
			}
		}
		return array(
			'data' => $data,
			'done' => ( max( 1, (int) $page ) * self::PER_PAGE ) >= count( $items ),
		);
	}

	private static function transcript( string $table, string $column, int $id, bool $notes ): string {
		global $wpdb;
		$vis  = $notes ? '' : "AND visibility = 'public'";
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT author_type, body, created_at FROM %i WHERE %i = %d AND kind <> 'event' {$vis} ORDER BY id", Schema::table( $table ), $column, $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- fragments are fixed SQL with placeholders; values are passed to prepare().
		$out  = array();
		foreach ( $rows as $r ) {
			$who   = in_array( $r->author_type, array( 'visitor', 'customer' ), true ) ? __( 'You', 'softtara-live-chat' ) : __( 'Support', 'softtara-live-chat' );
			$out[] = $r->created_at . ' UTC, ' . $who . ': ' . $r->body;
		}
		return implode( "\n\n", $out );
	}

	/**
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes a page; erasure runs in one pass so no record is skipped.
		global $wpdb;
		// Erasing changes the data used to find the person's records (their email),
		// so paging would skip records. Everything is done in one pass instead:
		// chats and requests first, the contact records (holding the email) last.
		$items = self::inventory( (string) $email );
		usort( $items, static fn( $a, $b ) => ( 'contact' === $a[0] ) <=> ( 'contact' === $b[0] ) );
		$removed = false;
		$kept    = false;

		foreach ( $items as [ $kind, $id ] ) {
			if ( 'contact' === $kind ) {
				VisitorSessions::revoke_for_contact( $id );
				TicketAccessTokens::revoke_for_contact( $id );
				$wpdb->update(
					Schema::table( 'contacts' ),
					array(
						'name'              => '',
						'email'             => '',
						'locale'            => '',
						'timezone'          => '',
						'custom_fields'     => null,
						'wp_user_id'        => null,
						'email_verified_at' => null,
						'updated_at'        => Clock::now(),
					),
					array( 'id' => $id )
				);
				$removed = true;
			} elseif ( 'conversation' === $kind ) {
				$wpdb->update(
					Schema::table( 'conversations' ),
					array(
						'ip_address'     => null,
						'page_url'       => '',
						'page_title'     => '',
						'referrer'       => '',
						'rating_comment' => null,
						'subject'        => '',
						'locale'         => '',
						'timezone'       => '',
					),
					array( 'id' => $id )
				);
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET body = %s, client_ref = NULL WHERE conversation_id = %d AND author_type = 'visitor'", Schema::table( 'messages' ), self::REMOVED, $id ) );
				self::delete_files( 'conversation', $id, 'visitor' );
				$kept    = $kept || (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE conversation_id = %d AND author_type = 'agent' LIMIT 1", Schema::table( 'messages' ), $id ) );
				$removed = true;
			} else {
				$wpdb->update(
					Schema::table( 'tickets' ),
					array(
						'requester_name'  => '',
						'requester_email' => '',
						'custom_fields'   => null,
						'wp_user_id'      => null,
						'updated_at'      => Clock::now(),
					),
					array( 'id' => $id )
				);
				// The opening description is the customer's matter even when staff typed it (phone, email).
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET body = %s, client_ref = NULL WHERE ticket_id = %d AND (author_type = 'customer' OR kind = 'description')", Schema::table( 'ticket_replies' ), self::REMOVED, $id ) );
				self::delete_files( 'ticket', $id, 'customer' );
				TicketAccessTokens::revoke_for_ticket( $id );
				$kept    = true; // The request record itself (number, dates, staff replies) is kept.
				$removed = true;
			}
		}
		$messages = $kept ? array( __( 'Softtara Support: the person’s details, messages and files were removed; staff replies and the request records were kept, without personal details.', 'softtara-live-chat' ) ) : array();
		return array(
			'items_removed'  => $removed,
			'items_retained' => $kept,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	private static function delete_files( string $object_type, int $object_id, string $uploader_type ): void {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE object_type = %s AND object_id = %d AND uploader_type = %s', Schema::table( 'attachments' ), $object_type, $object_id, $uploader_type ) );
		foreach ( $rows as $row ) {
			$path = Attachments::path( $row );
			if ( $path ) {
				wp_delete_file( $path );
			}
			$wpdb->delete( Schema::table( 'attachments' ), array( 'id' => (int) $row->id ) );
		}
	}

	public static function policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$paragraphs = array(
			__( 'When you use our live chat or send a support request, we store your name, your email address, the messages and files you send, and the page you were on. We use this to answer you and to keep a record of your request.', 'softtara-live-chat' ),
			__( 'A cookie keeps your chat connected as you move between pages, and another lets you follow your support requests after using a link we email you. These cookies contain only a random code.', 'softtara-live-chat' ),
			__( 'This information is stored on this website’s own server. You can ask us for a copy of it, or ask us to remove it.', 'softtara-live-chat' ),
		);
		wp_add_privacy_policy_content(
			__( 'Softtara Live Chat & Support', 'softtara-live-chat' ),
			wp_kses_post( '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>' )
		);
	}
}
