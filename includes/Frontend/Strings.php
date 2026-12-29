<?php
/**
 * Translatable interface text for the front-end scripts.
 * Placeholders: %s (text) and %d (number), replaced in JavaScript.
 *
 * @package SoftTara\LiveChatSupport
 */

namespace SoftTara\LiveChatSupport\Frontend;

defined( 'ABSPATH' ) || exit;

final class Strings {

	/** @return array<string,mixed> */
	public static function widget(): array {
		return array(
			'open'           => __( 'Open chat', 'softtara-live-chat' ),
			'close'          => __( 'Close chat', 'softtara-live-chat' ),
			'online'         => __( 'Someone is here now', 'softtara-live-chat' ),
			'away'           => __( 'Away now. We reply by email.', 'softtara-live-chat' ),
			/* translators: %d: number of unread messages. */
			'unread'         => __( 'New messages: %d', 'softtara-live-chat' ),
			'name'           => __( 'Your name', 'softtara-live-chat' ),
			'email'          => __( 'Email', 'softtara-live-chat' ),
			'emailHelp'      => __( 'So we can reply if you leave the page.', 'softtara-live-chat' ),
			'message'        => __( 'Message', 'softtara-live-chat' ),
			'placeholder'    => __( 'Write a message', 'softtara-live-chat' ),
			'start'          => __( 'Start chat', 'softtara-live-chat' ),
			'leaveMessage'   => __( 'Send message', 'softtara-live-chat' ),
			'send'           => __( 'Send', 'softtara-live-chat' ),
			'attach'         => __( 'Attach files', 'softtara-live-chat' ),
			/* translators: %s: file name. */
			'remove'         => __( 'Remove %s', 'softtara-live-chat' ),
			'sending'        => __( 'Sending…', 'softtara-live-chat' ),
			/* translators: %d: upload progress, 0 to 100. */
			'uploading'      => __( 'Uploading %d%%', 'softtara-live-chat' ),
			'failed'         => __( 'Not sent.', 'softtara-live-chat' ),
			'retry'          => __( 'Try again', 'softtara-live-chat' ),
			'seen'           => __( 'Seen', 'softtara-live-chat' ),
			/* translators: %s: name of the person typing. */
			'typingOne'      => __( '%s is typing…', 'softtara-live-chat' ),
			'typing'         => __( 'Typing…', 'softtara-live-chat' ),
			/* translators: %s: agent's name. */
			'joined'         => __( '%s joined the chat', 'softtara-live-chat' ),
			'resolved'       => __( 'This chat was marked as resolved.', 'softtara-live-chat' ),
			'ended'          => __( 'This chat has ended.', 'softtara-live-chat' ),
			'reopened'       => __( 'This chat was reopened.', 'softtara-live-chat' ),
			/* translators: %s: support request number, such as ST-7KQ2M9. */
			'ticketCreated'  => __( 'We opened support request %s for this chat. Updates will come by email.', 'softtara-live-chat' ),
			'waiting'        => __( 'Your message is in. Someone will join shortly.', 'softtara-live-chat' ),
			/* translators: %s: the visitor's email address. */
			'offlineSaved'   => __( 'Got it. We will reply to %s by email, and here if you come back.', 'softtara-live-chat' ),
			'newChat'        => __( 'Start a new chat', 'softtara-live-chat' ),
			'history'        => __( 'Earlier chats', 'softtara-live-chat' ),
			'back'           => __( 'Back', 'softtara-live-chat' ),
			'statusOpen'     => __( 'Open', 'softtara-live-chat' ),
			'statusDone'     => __( 'Ended', 'softtara-live-chat' ),
			'rateTitle'      => __( 'How was this chat?', 'softtara-live-chat' ),
			'rateLabels'     => array(
				__( 'Very poor', 'softtara-live-chat' ),
				__( 'Poor', 'softtara-live-chat' ),
				__( 'Okay', 'softtara-live-chat' ),
				__( 'Good', 'softtara-live-chat' ),
				__( 'Excellent', 'softtara-live-chat' ),
			),
			'rateComment'    => __( 'Anything we should know? (optional)', 'softtara-live-chat' ),
			'rateSubmit'     => __( 'Send rating', 'softtara-live-chat' ),
			'rateThanks'     => __( 'Thanks. Your rating was sent.', 'softtara-live-chat' ),
			'transcript'     => __( 'Email me a copy', 'softtara-live-chat' ),
			/* translators: %s: the visitor's email address. */
			'transcriptSent' => __( 'A copy was sent to %s.', 'softtara-live-chat' ),
			'reconnecting'   => __( 'Connection lost. Retrying…', 'softtara-live-chat' ),
			'error'          => __( 'That did not work. Try again.', 'softtara-live-chat' ),
			/* translators: 1: file name. 2: size limit in megabytes. */
			'tooLarge'       => __( '%1$s is over the %2$d MB limit.', 'softtara-live-chat' ),
			/* translators: %s: file name. */
			'badType'        => __( '%s is not a file type we accept.', 'softtara-live-chat' ),
			/* translators: %d: most files allowed in one message. */
			'tooMany'        => __( 'You can attach up to %d at a time.', 'softtara-live-chat' ),
			'required'       => __( 'Fill in this field.', 'softtara-live-chat' ),
			'emailInvalid'   => __( 'Enter an email address like name@example.com.', 'softtara-live-chat' ),
			'emailNeeded'    => __( 'Add your email so we can reply.', 'softtara-live-chat' ),
			'ticketLink'     => __( 'Prefer a support request?', 'softtara-live-chat' ),
			'portalLink'     => __( 'See your support requests', 'softtara-live-chat' ),
			'you'            => __( 'You', 'softtara-live-chat' ),
			'attachment'     => __( 'Attachment', 'softtara-live-chat' ),
			'privacyPolicy'  => __( 'Privacy policy', 'softtara-live-chat' ),
			'consentAgree'   => __( 'I agree', 'softtara-live-chat' ),
			'consentNeeded'  => __( 'Please agree to continue.', 'softtara-live-chat' ),
			'previewOnly'    => __( 'This is a preview: nothing is sent.', 'softtara-live-chat' ),
		);
	}

	/** @return array<string,mixed> */
	public static function workspace(): array {
		return array(
			'chats'             => __( 'Chats', 'softtara-live-chat' ),
			'replies'           => __( 'Saved replies', 'softtara-live-chat' ),
			'status'            => __( 'System status', 'softtara-live-chat' ),
			'viewMine'          => __( 'Mine', 'softtara-live-chat' ),
			'viewQueued'        => __( 'Waiting', 'softtara-live-chat' ),
			'viewAll'           => __( 'All open', 'softtara-live-chat' ),
			'viewUnread'        => __( 'Unread', 'softtara-live-chat' ),
			'viewClosed'        => __( 'Ended', 'softtara-live-chat' ),
			'viewSpam'          => __( 'Spam', 'softtara-live-chat' ),
			'search'            => __( 'Search chats', 'softtara-live-chat' ),
			'searchHint'        => __( 'Name, email, words or chat number', 'softtara-live-chat' ),
			'emptyList'         => array(
				'mine'   => __( 'No chats are assigned to you. Waiting chats appear under Waiting.', 'softtara-live-chat' ),
				'queued' => __( 'Nobody is waiting.', 'softtara-live-chat' ),
				'all'    => __( 'No open chats.', 'softtara-live-chat' ),
				'unread' => __( 'You are all caught up.', 'softtara-live-chat' ),
				'closed' => __( 'No ended chats yet.', 'softtara-live-chat' ),
				'spam'   => __( 'No spam.', 'softtara-live-chat' ),
				'search' => __( 'No chats match that search.', 'softtara-live-chat' ),
			),
			'loadMore'          => __( 'Show more', 'softtara-live-chat' ),
			'pickChat'          => __( 'Choose a chat from the list to read and reply.', 'softtara-live-chat' ),
			'visitor'           => __( 'Visitor', 'softtara-live-chat' ),
			/* translators: %s: how long the visitor has waited, such as 3m or 1h 5m. */
			'waitingFor'        => __( 'Waiting %s', 'softtara-live-chat' ),
			'offlineMsg'        => __( 'Left while nobody was online', 'softtara-live-chat' ),
			'unassigned'        => __( 'Unassigned', 'softtara-live-chat' ),
			'you'               => __( 'You', 'softtara-live-chat' ),
			'presence'          => __( 'Your status', 'softtara-live-chat' ),
			'presenceOnline'    => __( 'Online', 'softtara-live-chat' ),
			'presenceAway'      => __( 'Away', 'softtara-live-chat' ),
			'presenceOffline'   => __( 'Offline', 'softtara-live-chat' ),
			'notAgent'          => __( 'You can read chats but are not set up as an agent, so chats are not routed to you.', 'softtara-live-chat' ),
			'alertsOn'          => __( 'Desktop alerts on', 'softtara-live-chat' ),
			'alertsOff'         => __( 'Turn on desktop alerts', 'softtara-live-chat' ),
			'alertsBlocked'     => __( 'Desktop alerts are blocked in this browser’s site settings.', 'softtara-live-chat' ),
			/* translators: %s: visitor's name or email. */
			'alertNew'          => __( 'New chat from %s', 'softtara-live-chat' ),
			'soundOn'           => __( 'Sound on', 'softtara-live-chat' ),
			'brandName'         => __( 'Softtara Support', 'softtara-live-chat' ),
			'navManage'         => __( 'Manage', 'softtara-live-chat' ),
			'msgListLabel'      => __( 'Messages', 'softtara-live-chat' ),
			'ticketListLabel'   => __( 'Conversation', 'softtara-live-chat' ),
			'teamFilter'        => __( 'Show chats for team', 'softtara-live-chat' ),
			'allTeams'          => __( 'All teams', 'softtara-live-chat' ),
			'transcriptSend'    => __( 'Email the visitor a copy', 'softtara-live-chat' ),
			/* translators: %s: email address. */
			'transcriptSentTo'  => __( 'Sent to %s.', 'softtara-live-chat' ),
			'replyCategory'     => __( 'Category', 'softtara-live-chat' ),
			'replyCategoryHelp' => __( 'Optional, for grouping, such as Shipping or Refunds.', 'softtara-live-chat' ),
			'soundOff'          => __( 'Sound off', 'softtara-live-chat' ),
			/* translators: %s: visitor's name or email. */
			'alertReply'        => __( '%s replied', 'softtara-live-chat' ),
			'reply'             => __( 'Reply', 'softtara-live-chat' ),
			'note'              => __( 'Private note', 'softtara-live-chat' ),
			'replyPlaceholder'  => __( 'Write a reply. Type / for saved replies.', 'softtara-live-chat' ),
			'notePlaceholder'   => __( 'Write a note for your team.', 'softtara-live-chat' ),
			'noteHelp'          => __( 'Only your team can see this.', 'softtara-live-chat' ),
			'send'              => __( 'Send reply', 'softtara-live-chat' ),
			'addNote'           => __( 'Add note', 'softtara-live-chat' ),
			'attach'            => __( 'Attach files', 'softtara-live-chat' ),
			/* translators: %s: file name. */
			'remove'            => __( 'Remove %s', 'softtara-live-chat' ),
			'insertReply'       => __( 'Insert a saved reply', 'softtara-live-chat' ),
			'noSaved'           => __( 'No saved replies match.', 'softtara-live-chat' ),
			'sending'           => __( 'Sending…', 'softtara-live-chat' ),
			'failed'            => __( 'Not sent.', 'softtara-live-chat' ),
			'retry'             => __( 'Try again', 'softtara-live-chat' ),
			/* translators: %s: agent's name. */
			'privateLabel'      => __( 'Private note by %s', 'softtara-live-chat' ),
			'seenByVisitor'     => __( 'Seen', 'softtara-live-chat' ),
			/* translators: %s: visitor's name or email. */
			'visitorTyping'     => __( '%s is typing…', 'softtara-live-chat' ),
			/* translators: %s: another agent's name. */
			'agentsTyping'      => __( '%s is also writing…', 'softtara-live-chat' ),
			'olderMessages'     => __( 'Show earlier messages', 'softtara-live-chat' ),
			'ev'                => array(
				/* translators: %s: agent's name. */
				'agent_joined'          => __( '%s joined', 'softtara-live-chat' ),
				/* translators: %s: agent's name. */
				'claimed'               => __( '%s took the chat', 'softtara-live-chat' ),
				/* translators: %s: agent's name. */
				'routed'                => __( 'Assigned to %s automatically', 'softtara-live-chat' ),
				/* translators: %s: agent's name. */
				'assigned'              => __( 'Assigned to %s', 'softtara-live-chat' ),
				'unassigned'            => __( 'Returned to the waiting list', 'softtara-live-chat' ),
				'transferred'           => __( 'Moved to another team', 'softtara-live-chat' ),
				/* translators: %s: new status, such as Resolved. */
				'status_changed'        => __( 'Status changed to %s', 'softtara-live-chat' ),
				'conversation_resolved' => __( 'Marked as resolved', 'softtara-live-chat' ),
				'conversation_closed'   => __( 'Closed', 'softtara-live-chat' ),
				'conversation_reopened' => __( 'Reopened', 'softtara-live-chat' ),
				/* translators: %s: support request number, such as ST-7KQ2M9. */
				'ticket_created'        => __( 'Support request %s created from this chat', 'softtara-live-chat' ),
				'ticket_linked'         => __( 'Linked to a support request', 'softtara-live-chat' ),
				/* translators: %d: rating from 1 to 5. */
				'rating_submitted'      => __( 'Visitor rated the chat %d out of 5', 'softtara-live-chat' ),
				/* translators: %s: agent's name. */
				'transcript_sent'       => __( '%s emailed the visitor a copy of the chat', 'softtara-live-chat' ),
			),
			'st'                => array(
				'queued'   => __( 'Waiting', 'softtara-live-chat' ),
				'open'     => __( 'Open', 'softtara-live-chat' ),
				'pending'  => __( 'Waiting on visitor', 'softtara-live-chat' ),
				'resolved' => __( 'Resolved', 'softtara-live-chat' ),
				'closed'   => __( 'Closed', 'softtara-live-chat' ),
				'spam'     => __( 'Spam', 'softtara-live-chat' ),
			),
			'pr'                => array(
				'low'    => __( 'Low', 'softtara-live-chat' ),
				'normal' => __( 'Normal', 'softtara-live-chat' ),
				'high'   => __( 'High', 'softtara-live-chat' ),
				'urgent' => __( 'Urgent', 'softtara-live-chat' ),
			),
			'secVisitor'        => __( 'Visitor', 'softtara-live-chat' ),
			'secPage'           => __( 'Where they are', 'softtara-live-chat' ),
			'secHandling'       => __( 'Handling', 'softtara-live-chat' ),
			'secTags'           => __( 'Tags', 'softtara-live-chat' ),
			'secTickets'        => __( 'Support requests', 'softtara-live-chat' ),
			'secRating'         => __( 'Rating', 'softtara-live-chat' ),
			'email'             => __( 'Email', 'softtara-live-chat' ),
			'localTime'         => __( 'Local time', 'softtara-live-chat' ),
			'language'          => __( 'Language', 'softtara-live-chat' ),
			'firstSeen'         => __( 'First seen', 'softtara-live-chat' ),
			'page'              => __( 'Page', 'softtara-live-chat' ),
			'referrer'          => __( 'Came from', 'softtara-live-chat' ),
			'device'            => __( 'Device', 'softtara-live-chat' ),
			'ip'                => __( 'IP address', 'softtara-live-chat' ),
			'owner'             => __( 'Assigned to', 'softtara-live-chat' ),
			'team'              => __( 'Team', 'softtara-live-chat' ),
			'noTeam'            => __( 'No team', 'softtara-live-chat' ),
			'statusLabel'       => __( 'Status', 'softtara-live-chat' ),
			'priority'          => __( 'Priority', 'softtara-live-chat' ),
			'claim'             => __( 'Take this chat', 'softtara-live-chat' ),
			'join'              => __( 'Join', 'softtara-live-chat' ),
			'leave'             => __( 'Leave', 'softtara-live-chat' ),
			'returnQueue'       => __( 'Return to waiting list', 'softtara-live-chat' ),
			'markPending'       => __( 'Waiting on visitor', 'softtara-live-chat' ),
			'resolve'           => __( 'Resolve', 'softtara-live-chat' ),
			'close'             => __( 'Close', 'softtara-live-chat' ),
			'reopen'            => __( 'Reopen', 'softtara-live-chat' ),
			'spam'              => __( 'Mark as spam', 'softtara-live-chat' ),
			'notSpam'           => __( 'Not spam', 'softtara-live-chat' ),
			'delete'            => __( 'Delete chat', 'softtara-live-chat' ),
			'deleteConfirm'     => __( 'Delete this chat, its messages and files permanently? This cannot be undone.', 'softtara-live-chat' ),
			'addTag'            => __( 'Add a tag', 'softtara-live-chat' ),
			/* translators: %s: tag name. */
			'removeTag'         => __( 'Remove tag %s', 'softtara-live-chat' ),
			'convert'           => __( 'Create support request', 'softtara-live-chat' ),
			'convertTitle'      => __( 'Create a support request from this chat', 'softtara-live-chat' ),
			'convertHelp'       => __( 'Visitor and agent messages are copied in. Private notes are not.', 'softtara-live-chat' ),
			'subject'           => __( 'Subject', 'softtara-live-chat' ),
			'notifyCustomer'    => __( 'Email the visitor a link to follow it', 'softtara-live-chat' ),
			'create'            => __( 'Create request', 'softtara-live-chat' ),
			'cancel'            => __( 'Cancel', 'softtara-live-chat' ),
			'linkTicket'        => __( 'Link an existing request', 'softtara-live-chat' ),
			'ticketNumber'      => __( 'Request number', 'softtara-live-chat' ),
			'link'              => __( 'Link', 'softtara-live-chat' ),
			/* translators: %s: support request number. */
			'unlink'            => __( 'Unlink %s', 'softtara-live-chat' ),
			'unlinkShort'       => __( 'Unlink', 'softtara-live-chat' ),
			'noTickets'         => __( 'None linked.', 'softtara-live-chat' ),
			'noEmail'           => __( 'The visitor gave no email, so a support request cannot be created.', 'softtara-live-chat' ),
			'notRated'          => __( 'Not rated', 'softtara-live-chat' ),
			/* translators: %d: rating from 1 to 5. */
			'ratingOf'          => __( '%d out of 5', 'softtara-live-chat' ),
			'back'              => __( 'Back to list', 'softtara-live-chat' ),
			'error'             => __( 'That did not work. Try again.', 'softtara-live-chat' ),
			'offlineBanner'     => __( 'Connection lost. Retrying…', 'softtara-live-chat' ),
			'saved'             => __( 'Saved', 'softtara-live-chat' ),
			'newReply'          => __( 'New saved reply', 'softtara-live-chat' ),
			'editReply'         => __( 'Edit saved reply', 'softtara-live-chat' ),
			'title'             => __( 'Name', 'softtara-live-chat' ),
			'shortcut'          => __( 'Shortcut', 'softtara-live-chat' ),
			'shortcutHelp'      => __( 'Type / and this word in a reply to insert it, like /refund.', 'softtara-live-chat' ),
			'body'              => __( 'Text', 'softtara-live-chat' ),
			/* translators: %s: list of placeholders such as {visitor_name}. */
			'bodyHelp'          => __( 'You can use %s.', 'softtara-live-chat' ),
			'scope'             => __( 'Who can use it', 'softtara-live-chat' ),
			'scopes'            => array(
				'personal' => __( 'Only me', 'softtara-live-chat' ),
				'team'     => __( 'One team', 'softtara-live-chat' ),
				'global'   => __( 'Everyone', 'softtara-live-chat' ),
			),
			'save'              => __( 'Save reply', 'softtara-live-chat' ),
			'edit'              => __( 'Edit', 'softtara-live-chat' ),
			'deleteReply'       => __( 'Delete', 'softtara-live-chat' ),
			/* translators: %s: name of the saved reply. */
			'deleteReplyQ'      => __( 'Delete the saved reply "%s"?', 'softtara-live-chat' ),
			/* translators: %d: how many times the saved reply was used. */
			'usedTimes'         => __( 'Used: %d', 'softtara-live-chat' ),
			'noReplies'         => __( 'No saved replies yet. Save the answers you give most often, then insert them with / while chatting.', 'softtara-live-chat' ),
			'required'          => __( 'Fill in this field.', 'softtara-live-chat' ),
			/* translators: 1: file name. 2: size limit in megabytes. */
			'tooLarge'          => __( '%1$s is over the %2$d MB limit.', 'softtara-live-chat' ),
			/* translators: %s: file name. */
			'badType'           => __( '%s is not a file type we accept.', 'softtara-live-chat' ),
			/* translators: %d: most files allowed in one message. */
			'tooMany'           => __( 'You can attach up to %d at a time.', 'softtara-live-chat' ),
		);
	}

	/** Workspace text for tickets, contacts, team, overview and personal settings. */
	public static function workspace_more(): array {
		return array(
			'navOverview'    => __( 'Overview', 'softtara-live-chat' ),
			'navTickets'     => __( 'Tickets', 'softtara-live-chat' ),
			'navContacts'    => __( 'Contacts', 'softtara-live-chat' ),
			'navTeam'        => __( 'Team', 'softtara-live-chat' ),
			'navMe'          => __( 'Your settings', 'softtara-live-chat' ),
			// Overview.
			'ovWaiting'      => __( 'Chats waiting', 'softtara-live-chat' ),
			'ovMine'         => __( 'Your open chats', 'softtara-live-chat' ),
			'ovOpen'         => __( 'Open chats', 'softtara-live-chat' ),
			'ovOldest'       => __( 'Waiting longest', 'softtara-live-chat' ),
			'ovNobody'       => __( 'Nobody is waiting.', 'softtara-live-chat' ),
			'ovToday'        => __( 'Today', 'softtara-live-chat' ),
			/* translators: %d: number of chats started today. */
			'ovStarted'      => __( 'Chats started: %d', 'softtara-live-chat' ),
			/* translators: %d: number of chats resolved today. */
			'ovResolved'     => __( 'Resolved: %d', 'softtara-live-chat' ),
			/* translators: %s: a duration, such as 2 min. */
			'ovFirstResp'    => __( 'Average first reply: %s', 'softtara-live-chat' ),
			'ovNoReplies'    => __( 'No replies yet', 'softtara-live-chat' ),
			'ovUnassigned'   => __( 'Unassigned requests', 'softtara-live-chat' ),
			'ovMyTickets'    => __( 'Your requests', 'softtara-live-chat' ),
			'ovOverdue'      => __( 'Overdue', 'softtara-live-chat' ),
			'ovAttention'    => __( 'Requests needing attention', 'softtara-live-chat' ),
			'ovAllClear'     => __( 'Nothing is overdue or due soon.', 'softtara-live-chat' ),
			'ovOnline'       => __( 'Online now', 'softtara-live-chat' ),
			'ovNoneOnline'   => __( 'Nobody is online. New chats are saved as messages and emailed.', 'softtara-live-chat' ),
			/* translators: 1: chats the agent has now. 2: most chats allowed at once. */
			'ovLoad'         => __( 'Chats: %1$d of %2$d', 'softtara-live-chat' ),
			/* translators: %d: chats the agent has now. */
			'ovLoadNoMax'    => __( 'Chats: %d', 'softtara-live-chat' ),
			'open'           => __( 'Open', 'softtara-live-chat' ),
			// Tickets.
			'tvMine'         => __( 'Mine', 'softtara-live-chat' ),
			'tvUnassigned'   => __( 'Unassigned', 'softtara-live-chat' ),
			'tvAll'          => __( 'All open', 'softtara-live-chat' ),
			'tvOverdue'      => __( 'Overdue', 'softtara-live-chat' ),
			'tvWaiting'      => __( 'Waiting on customer', 'softtara-live-chat' ),
			'tvResolved'     => __( 'Resolved', 'softtara-live-chat' ),
			'tvClosed'       => __( 'Closed', 'softtara-live-chat' ),
			'tvSpam'         => __( 'Spam', 'softtara-live-chat' ),
			'tSearch'        => __( 'Number, subject, name, email or words', 'softtara-live-chat' ),
			'tEmpty'         => __( 'No requests here.', 'softtara-live-chat' ),
			'tPick'          => __( 'Choose a request from the list.', 'softtara-live-chat' ),
			'sortBy'         => __( 'Sort', 'softtara-live-chat' ),
			'sorts'          => array(
				'updated'  => __( 'Recently updated', 'softtara-live-chat' ),
				'sla'      => __( 'Due soonest', 'softtara-live-chat' ),
				'priority' => __( 'Priority', 'softtara-live-chat' ),
				'newest'   => __( 'Newest', 'softtara-live-chat' ),
				'oldest'   => __( 'Oldest', 'softtara-live-chat' ),
			),
			'allCategories'  => __( 'All topics', 'softtara-live-chat' ),
			'allPriorities'  => __( 'Any priority', 'softtara-live-chat' ),
			'ts'             => array(
				'new'              => __( 'New', 'softtara-live-chat' ),
				'open'             => __( 'Open', 'softtara-live-chat' ),
				'in_progress'      => __( 'In progress', 'softtara-live-chat' ),
				'waiting_customer' => __( 'Waiting on customer', 'softtara-live-chat' ),
				'waiting_staff'    => __( 'On hold', 'softtara-live-chat' ),
				'resolved'         => __( 'Resolved', 'softtara-live-chat' ),
				'closed'           => __( 'Closed', 'softtara-live-chat' ),
				'spam'             => __( 'Spam', 'softtara-live-chat' ),
			),
			'sla'            => array(
				/* translators: %s: when the target is due, such as in 3 hours. */
				'on_track' => __( 'due %s', 'softtara-live-chat' ),
				/* translators: %s: when the target is due, such as in 20 minutes. */
				'due_soon' => __( 'due %s', 'softtara-live-chat' ),
				'breached' => __( 'overdue', 'softtara-live-chat' ),
				'met'      => __( 'met', 'softtara-live-chat' ),
				'missed'   => __( 'missed', 'softtara-live-chat' ),
				'paused'   => __( 'paused while waiting on customer', 'softtara-live-chat' ),
			),
			'slaFirst'       => __( 'First reply', 'softtara-live-chat' ),
			'slaResolve'     => __( 'Resolution', 'softtara-live-chat' ),
			'secRequester'   => __( 'Requester', 'softtara-live-chat' ),
			'secDetails'     => __( 'Details', 'softtara-live-chat' ),
			'secSla'         => __( 'Targets', 'softtara-live-chat' ),
			'secFields'      => __( 'Form answers', 'softtara-live-chat' ),
			'secFollowers'   => __( 'Following', 'softtara-live-chat' ),
			'secChats'       => __( 'Chats', 'softtara-live-chat' ),
			'secHistory'     => __( 'History', 'softtara-live-chat' ),
			'category'       => __( 'Topic', 'softtara-live-chat' ),
			'noCategory'     => __( 'No topic', 'softtara-live-chat' ),
			'follow'         => __( 'Follow', 'softtara-live-chat' ),
			'unfollow'       => __( 'Stop following', 'softtara-live-chat' ),
			'noFollowers'    => __( 'Nobody else is following.', 'softtara-live-chat' ),
			'noChats'        => __( 'No linked chats.', 'softtara-live-chat' ),
			/* translators: %d: chat number. */
			'openChat'       => __( 'Chat #%d', 'softtara-live-chat' ),
			'source'         => __( 'Came in by', 'softtara-live-chat' ),
			'sources'        => array(
				'form'   => __( 'support form', 'softtara-live-chat' ),
				'portal' => __( 'customer portal', 'softtara-live-chat' ),
				'chat'   => __( 'chat', 'softtara-live-chat' ),
				'agent'  => __( 'created by staff', 'softtara-live-chat' ),
			),
			/* translators: %d: how many times the request was reopened. */
			'reopened'       => __( 'Times reopened: %d', 'softtara-live-chat' ),
			'description'    => __( 'Request', 'softtara-live-chat' ),
			'tReply'         => __( 'Reply to customer', 'softtara-live-chat' ),
			'tReplyHelp'     => __( 'The customer gets this by email.', 'softtara-live-chat' ),
			'tClosedReply'   => __( 'Reopen the request to reply. You can still add notes.', 'softtara-live-chat' ),
			'deleteTicket'   => __( 'Delete request', 'softtara-live-chat' ),
			'deleteTicketQ'  => __( 'Delete this request, its replies and files permanently? This cannot be undone.', 'softtara-live-chat' ),
			'tev'            => array(
				/* translators: %s: agent's name. */
				'claimed'             => __( '%s took the request', 'softtara-live-chat' ),
				/* translators: %s: agent's name. */
				'routed'              => __( 'Assigned to %s automatically', 'softtara-live-chat' ),
				/* translators: %s: agent's name. */
				'assigned'            => __( 'Assigned to %s', 'softtara-live-chat' ),
				'unassigned'          => __( 'Unassigned', 'softtara-live-chat' ),
				'transferred'         => __( 'Moved to another team', 'softtara-live-chat' ),
				/* translators: %s: new status, such as Resolved. */
				'status_changed'      => __( 'Status changed to %s', 'softtara-live-chat' ),
				'reopened'            => __( 'Reopened', 'softtara-live-chat' ),
				/* translators: %s: new priority, such as Urgent. */
				'priority_changed'    => __( 'Priority changed to %s', 'softtara-live-chat' ),
				'category_changed'    => __( 'Topic changed', 'softtara-live-chat' ),
				'sla_breached'        => __( 'A target was missed', 'softtara-live-chat' ),
				/* translators: %s: chat number. */
				'converted_from_chat' => __( 'Created from chat #%s', 'softtara-live-chat' ),
				/* translators: %s: chat number. */
				'chat_linked'         => __( 'Chat #%s linked', 'softtara-live-chat' ),
			),
			'newTicket'      => __( 'New request', 'softtara-live-chat' ),
			'newTicketTitle' => __( 'Create a request for a customer', 'softtara-live-chat' ),
			'custName'       => __( 'Customer name', 'softtara-live-chat' ),
			'custEmail'      => __( 'Customer email', 'softtara-live-chat' ),
			'tDescription'   => __( 'What they need', 'softtara-live-chat' ),
			'notifyNew'      => __( 'Email the customer a link to follow it', 'softtara-live-chat' ),
			// Contacts.
			'cSearch'        => __( 'Search by name or email', 'softtara-live-chat' ),
			'cEmpty'         => __( 'No contacts match.', 'softtara-live-chat' ),
			'cPick'          => __( 'Choose a contact to see their chats and requests.', 'softtara-live-chat' ),
			/* translators: 1: number of chats. 2: number of support requests. */
			'cCounts'        => __( 'Chats: %1$d, requests: %2$d', 'softtara-live-chat' ),
			'verified'       => __( 'Email confirmed through a link', 'softtara-live-chat' ),
			'unverified'     => __( 'Email typed by the visitor, not confirmed', 'softtara-live-chat' ),
			'lastSeen'       => __( 'Last seen', 'softtara-live-chat' ),
			'timezone'       => __( 'Time zone', 'softtara-live-chat' ),
			'wpAccount'      => __( 'WordPress account', 'softtara-live-chat' ),
			'noneYet'        => __( 'None.', 'softtara-live-chat' ),
			'contactLink'    => __( 'Their chats and requests', 'softtara-live-chat' ),
			// Team.
			'agents'         => __( 'Agents', 'softtara-live-chat' ),
			'teams'          => __( 'Teams', 'softtara-live-chat' ),
			'addAgent'       => __( 'Add an agent', 'softtara-live-chat' ),
			'findUser'       => __( 'Find a WordPress user by name or email', 'softtara-live-chat' ),
			'alreadyAgent'   => __( 'already an agent', 'softtara-live-chat' ),
			'add'            => __( 'Add', 'softtara-live-chat' ),
			'role'           => __( 'Role', 'softtara-live-chat' ),
			'active'         => __( 'Active', 'softtara-live-chat' ),
			'inactive'       => __( 'Paused', 'softtara-live-chat' ),
			'maxChats'       => __( 'Chats at once', 'softtara-live-chat' ),
			'maxTickets'     => __( 'Open requests at most', 'softtara-live-chat' ),
			'zeroNoLimit'    => __( '0 means no limit.', 'softtara-live-chat' ),
			'removeAgent'    => __( 'Remove', 'softtara-live-chat' ),
			/* translators: %s: agent's name. */
			'removeAgentQ'   => __( 'Remove %s as an agent? Their open chats and requests go back to the waiting list. Their WordPress account is not touched.', 'softtara-live-chat' ),
			'editAgent'      => __( 'Edit', 'softtara-live-chat' ),
			/* translators: %s: agent's name. */
			'editAgentTitle' => __( 'Edit %s', 'softtara-live-chat' ),
			'displayName'    => __( 'Name shown to customers', 'softtara-live-chat' ),
			'extraPerms'     => __( 'Adjust permissions', 'softtara-live-chat' ),
			'permDefault'    => __( 'From role', 'softtara-live-chat' ),
			'permAllow'      => __( 'Allow', 'softtara-live-chat' ),
			'permDeny'       => __( 'Deny', 'softtara-live-chat' ),
			'saveAgent'      => __( 'Save changes', 'softtara-live-chat' ),
			'teamName'       => __( 'Team name', 'softtara-live-chat' ),
			'createTeam'     => __( 'Create team', 'softtara-live-chat' ),
			'routing'        => __( 'New chats and requests', 'softtara-live-chat' ),
			'routes'         => array(
				'inherit'      => __( 'Use the site setting', 'softtara-live-chat' ),
				'least_active' => __( 'Give to the least busy member', 'softtara-live-chat' ),
				'round_robin'  => __( 'Take turns', 'softtara-live-chat' ),
				'manual'       => __( 'Wait for someone to take them', 'softtara-live-chat' ),
			),
			'members'        => __( 'Members', 'softtara-live-chat' ),
			'addMember'      => __( 'Add a member', 'softtara-live-chat' ),
			'noMembers'      => __( 'No members yet.', 'softtara-live-chat' ),
			/* translators: %s: agent's name. */
			'removeMember'   => __( 'Remove %s from the team', 'softtara-live-chat' ),
			'archive'        => __( 'Archive', 'softtara-live-chat' ),
			'unarchive'      => __( 'Restore', 'softtara-live-chat' ),
			'archived'       => __( 'Archived', 'softtara-live-chat' ),
			'deleteTeam'     => __( 'Delete', 'softtara-live-chat' ),
			/* translators: %s: team name. */
			'deleteTeamQ'    => __( 'Delete the team %s? Its chats and requests stay, without a team.', 'softtara-live-chat' ),
			'noTeamsYet'     => __( 'No teams yet. Teams let you route chats and requests to the right people.', 'softtara-live-chat' ),
			// Your settings.
			'meTitle'        => __( 'Your settings', 'softtara-live-chat' ),
			'meNotAgent'     => __( 'You are not set up as an agent, so there is nothing to set here.', 'softtara-live-chat' ),
			'meEmails'       => __( 'Email me when', 'softtara-live-chat' ),
			'prefs'          => array(
				'email_assigned'       => __( 'a chat or request is assigned to me', 'softtara-live-chat' ),
				'email_visitor_reply'  => __( 'a visitor replies while I am away', 'softtara-live-chat' ),
				'email_new_ticket'     => __( 'a new request arrives for my team', 'softtara-live-chat' ),
				'email_customer_reply' => __( 'a customer replies to my request', 'softtara-live-chat' ),
				'email_sla'            => __( 'a request is close to or past its target', 'softtara-live-chat' ),
			),
			/* translators: 1: chats allowed at once, or "no limit". 2: open requests allowed, or "no limit". */
			'meLimits'       => __( 'Your limits are set by a manager. Chats at once: %1$s. Open requests: %2$s.', 'softtara-live-chat' ),
			'noLimit'        => __( 'no limit', 'softtara-live-chat' ),
			'saveSettings'   => __( 'Save settings', 'softtara-live-chat' ),
		);
	}

	/** Settings screen: tabs, groups and the wording of every setting. */
	public static function settings(): array {
		$f = static fn( string $label, string $help = '', string $unit = '' ) => array(
			'label' => $label,
			'help'  => $help,
			'unit'  => $unit,
		);
		return array(
			'navSettings'   => __( 'Settings', 'softtara-live-chat' ),
			'setTabs'       => array(
				'widget'  => __( 'Chat widget', 'softtara-live-chat' ),
				'chat'    => __( 'Chats', 'softtara-live-chat' ),
				'tickets' => __( 'Requests', 'softtara-live-chat' ),
				'hours'   => __( 'Targets and hours', 'softtara-live-chat' ),
				'files'   => __( 'Files', 'softtara-live-chat' ),
				'emails'  => __( 'Emails', 'softtara-live-chat' ),
				'form'    => __( 'Request form', 'softtara-live-chat' ),
				'privacy' => __( 'Privacy', 'softtara-live-chat' ),
			),
			'setGroups'     => array(
				'widget'  => array( 'widget_enabled', 'chat_enabled', 'widget_display', 'widget_post_types', 'widget_exclude_ids', 'widget_position', 'widget_offset_x', 'widget_offset_y', 'widget_accent', 'widget_title', 'widget_brand', 'widget_heading', 'widget_greeting', 'widget_offline_message', 'widget_sound', 'widget_hide_mobile' ),
				'chat'    => array( 'chat_routing', 'chat_reply_claims_unassigned', 'chat_one_open_per_visitor', 'prechat_name_required', 'prechat_email_required', 'chat_logged_in_resume', 'chat_transcripts', 'offline_notify_emails', 'agent_sound', 'chat_max_message_length', 'chat_autoclose_days', 'poll_interval', 'agent_heartbeat_ttl', 'visitor_session_days' ),
				'tickets' => array( 'tickets_enabled', 'tickets_require_login', 'ticket_routing', 'ticket_status_after_reply', 'ticket_reopen_days', 'ticket_default_priority', 'ticket_notify_emails', 'ticket_notify_status_change', 'ticket_number_prefix', 'portal_page_id', 'ticket_form_page_id', 'ticket_link_days', 'portal_link_minutes', 'ticket_max_length' ),
				'hours'   => array( 'sla_enabled', 'sla_targets', 'sla_warning_minutes', 'business_hours_enabled', 'business_hours', 'business_holidays' ),
				'files'   => array( 'attachments_enabled', 'attachment_max_mb', 'attachment_types' ),
				'privacy' => array( 'privacy_consent', 'privacy_consent_text', 'store_ip_address', 'retention_chats_days', 'retention_tickets_days', 'retention_spam_days' ),
			),
			'setFields'     => array(
				'widget_enabled'               => $f( __( 'Show the chat widget', 'softtara-live-chat' ) ),
				'chat_enabled'                 => $f( __( 'Accept new chats', 'softtara-live-chat' ), __( 'Turn off to stop new chats everywhere. Agents can still answer open ones.', 'softtara-live-chat' ) ),
				'widget_display'               => $f( __( 'Where it appears', 'softtara-live-chat' ), __( 'With "only where I add it", put [softtara_live_chat] on the pages you want. The shortcode also works on any page with the other choices.', 'softtara-live-chat' ) ),
				'widget_post_types'            => $f( __( 'Show on these kinds of content', 'softtara-live-chat' ), __( 'Used with "on selected kinds of content". A static front page counts as a page.', 'softtara-live-chat' ) ),
				'widget_exclude_ids'           => $f( __( 'Never show on these pages', 'softtara-live-chat' ), __( 'For example a checkout or a page where chat would distract.', 'softtara-live-chat' ) ),
				'widget_offset_x'              => $f( __( 'Distance from the side', 'softtara-live-chat' ), __( 'Move it away from other buttons in that corner, such as a cookie notice.', 'softtara-live-chat' ), 'px' ),
				'widget_offset_y'              => $f( __( 'Distance from the bottom', 'softtara-live-chat' ), '', 'px' ),
				'widget_brand'                 => $f( __( 'Brand name', 'softtara-live-chat' ), __( 'Shown under the title, such as your company or team name. Optional.', 'softtara-live-chat' ) ),
				'widget_heading'               => $f( __( 'Welcome heading', 'softtara-live-chat' ), __( 'A short heading above the greeting, such as "Hi there". Optional.', 'softtara-live-chat' ) ),
				'widget_sound'                 => $f( __( 'Play a soft sound for visitors when a reply arrives', 'softtara-live-chat' ), __( 'Only while the chat is minimised or the visitor is on another tab. Off by default.', 'softtara-live-chat' ) ),
				'agent_sound'                  => $f( __( 'Agents hear a sound for new chats and replies', 'softtara-live-chat' ), __( 'The starting setting; each agent can switch it on or off for themselves.', 'softtara-live-chat' ) ),
				'chat_transcripts'             => $f( __( 'Visitors can email themselves a copy of their chat', 'softtara-live-chat' ), __( 'Sent only to the address they gave, never with private notes.', 'softtara-live-chat' ) ),
				'poll_interval'                => $f( __( 'Check for new messages every', 'softtara-live-chat' ), __( 'While a chat is open. Shorter feels quicker but adds load to your server. Checks slow down automatically when nothing is happening.', 'softtara-live-chat' ), __( 'seconds', 'softtara-live-chat' ) ),
				'tickets_require_login'        => $f( __( 'Only signed-in customers can send requests', 'softtara-live-chat' ), __( 'Guests see a sign-in link instead of the form. Links already emailed keep working.', 'softtara-live-chat' ) ),
				'widget_position'              => $f( __( 'Corner of the screen', 'softtara-live-chat' ) ),
				'widget_accent'                => $f( __( 'Accent colour', 'softtara-live-chat' ), __( 'Used for the button and your messages. Text colour is chosen automatically for readability.', 'softtara-live-chat' ) ),
				'widget_title'                 => $f( __( 'Button and window title', 'softtara-live-chat' ), __( 'Leave empty for "Chat with us".', 'softtara-live-chat' ) ),
				'widget_greeting'              => $f( __( 'Greeting', 'softtara-live-chat' ), __( 'Shown above the first message when someone is online. Leave empty for the default.', 'softtara-live-chat' ) ),
				'widget_offline_message'       => $f( __( 'Message when nobody is online', 'softtara-live-chat' ), __( 'Leave empty for the default.', 'softtara-live-chat' ) ),
				'widget_hide_mobile'           => $f( __( 'Hide the widget on phones', 'softtara-live-chat' ) ),
				'chat_routing'                 => $f( __( 'New chats', 'softtara-live-chat' ), __( 'Teams can choose their own way.', 'softtara-live-chat' ) ),
				'chat_reply_claims_unassigned' => $f( __( 'Replying to a waiting chat takes it', 'softtara-live-chat' ), __( 'Stops two agents answering the same visitor.', 'softtara-live-chat' ) ),
				'chat_one_open_per_visitor'    => $f( __( 'One open chat per visitor', 'softtara-live-chat' ), __( 'New messages continue the open chat instead of starting another.', 'softtara-live-chat' ) ),
				'prechat_name_required'        => $f( __( 'Ask for a name before chatting', 'softtara-live-chat' ) ),
				'prechat_email_required'       => $f( __( 'Ask for an email before chatting', 'softtara-live-chat' ), __( 'Always asked when nobody is online, so you can reply.', 'softtara-live-chat' ) ),
				'chat_logged_in_resume'        => $f( __( 'Signed-in users keep their chats on any device', 'softtara-live-chat' ) ),
				'offline_notify_emails'        => $f( __( 'Email messages left while nobody is online to', 'softtara-live-chat' ), __( 'Separate addresses with commas. Empty means the site admin email.', 'softtara-live-chat' ) ),
				'chat_max_message_length'      => $f( __( 'Longest chat message', 'softtara-live-chat' ), '', __( 'characters', 'softtara-live-chat' ) ),
				'chat_autoclose_days'          => $f( __( 'Close resolved chats after', 'softtara-live-chat' ), __( '0 keeps them resolved.', 'softtara-live-chat' ), __( 'days', 'softtara-live-chat' ) ),
				'agent_heartbeat_ttl'          => $f( __( 'Treat an agent as offline after no signal for', 'softtara-live-chat' ), __( 'Covers closed tabs and lost connections.', 'softtara-live-chat' ), __( 'seconds', 'softtara-live-chat' ) ),
				'visitor_session_days'         => $f( __( 'Remember visitors for', 'softtara-live-chat' ), __( 'How long a visitor can come back to their chat.', 'softtara-live-chat' ), __( 'days', 'softtara-live-chat' ) ),
				'tickets_enabled'              => $f( __( 'Accept support requests', 'softtara-live-chat' ) ),
				'ticket_routing'               => $f( __( 'New requests', 'softtara-live-chat' ) ),
				'ticket_status_after_reply'    => $f( __( 'After an agent replies', 'softtara-live-chat' ) ),
				'ticket_reopen_days'           => $f( __( 'Customers can reopen resolved requests for', 'softtara-live-chat' ), __( '0 means a resolved request cannot be reopened by replying.', 'softtara-live-chat' ), __( 'days', 'softtara-live-chat' ) ),
				'ticket_default_priority'      => $f( __( 'Default priority', 'softtara-live-chat' ) ),
				'ticket_notify_emails'         => $f( __( 'Email new requests nobody owns to', 'softtara-live-chat' ), __( 'Separate addresses with commas. Empty means the site admin email. Team members are emailed for their team’s requests.', 'softtara-live-chat' ) ),
				'ticket_notify_status_change'  => $f( __( 'Email customers when a request is resolved or closed', 'softtara-live-chat' ) ),
				'ticket_number_prefix'         => $f( __( 'Request number prefix', 'softtara-live-chat' ), __( 'Up to 6 letters or numbers, like ST in ST-7KQ2M9. Existing numbers do not change.', 'softtara-live-chat' ) ),
				'portal_page_id'               => $f( __( 'Customer portal page', 'softtara-live-chat' ), __( 'Emails link here. Found automatically from [softtara_support_portal] if not set.', 'softtara-live-chat' ) ),
				'ticket_form_page_id'          => $f( __( 'Request form page', 'softtara-live-chat' ), __( 'Linked from the chat widget. Found automatically if not set.', 'softtara-live-chat' ) ),
				'ticket_link_days'             => $f( __( 'Links in request emails work for', 'softtara-live-chat' ), '', __( 'days', 'softtara-live-chat' ) ),
				'portal_link_minutes'          => $f( __( 'Sign-in links work for', 'softtara-live-chat' ), __( 'Sign-in links also work only once.', 'softtara-live-chat' ), __( 'minutes', 'softtara-live-chat' ) ),
				'ticket_max_length'            => $f( __( 'Longest request or reply', 'softtara-live-chat' ), '', __( 'characters', 'softtara-live-chat' ) ),
				'sla_enabled'                  => $f( __( 'Track response and resolution targets', 'softtara-live-chat' ) ),
				'sla_targets'                  => $f( __( 'Targets by priority', 'softtara-live-chat' ), __( 'Topics can override these.', 'softtara-live-chat' ) ),
				'sla_warning_minutes'          => $f( __( 'Warn before a target is due', 'softtara-live-chat' ), '', __( 'minutes', 'softtara-live-chat' ) ),
				'business_hours_enabled'       => $f( __( 'Count targets only during business hours', 'softtara-live-chat' ), __( 'Otherwise targets run around the clock.', 'softtara-live-chat' ) ),
				/* translators: %s: the site's time zone, such as Asia/Dhaka. */
				'business_hours'               => $f( __( 'Business hours', 'softtara-live-chat' ), __( 'In your site’s time zone: %s.', 'softtara-live-chat' ) ),
				'business_holidays'            => $f( __( 'Holidays', 'softtara-live-chat' ), __( 'Days that do not count towards targets.', 'softtara-live-chat' ) ),
				'attachments_enabled'          => $f( __( 'Allow files in chats and requests', 'softtara-live-chat' ) ),
				'attachment_max_mb'            => $f( __( 'Largest file', 'softtara-live-chat' ), '', 'MB' ),
				'attachment_types'             => $f( __( 'Allowed file types', 'softtara-live-chat' ), __( 'Comma-separated extensions. Scripts, web pages, SVG, archives such as ZIP and macro-enabled Office files are never allowed, whatever you enter. Files are checked by their contents, not just their name.', 'softtara-live-chat' ) ),
				'privacy_consent'              => $f( __( 'Before chatting or sending a request', 'softtara-live-chat' ) ),
				'privacy_consent_text'         => $f( __( 'Privacy text', 'softtara-live-chat' ), __( 'Leave empty for a short default. Your privacy policy page is linked automatically when set in Settings → Privacy.', 'softtara-live-chat' ) ),
				'store_ip_address'             => $f( __( 'Store visitors’ IP addresses', 'softtara-live-chat' ), __( 'Off by default. Rate limiting works without storing them.', 'softtara-live-chat' ) ),
				'retention_chats_days'         => $f( __( 'Delete ended chats after', 'softtara-live-chat' ), __( '0 keeps them. Deleted with their messages and files, permanently.', 'softtara-live-chat' ), __( 'days', 'softtara-live-chat' ) ),
				'retention_tickets_days'       => $f( __( 'Delete closed requests after', 'softtara-live-chat' ), __( '0 keeps them.', 'softtara-live-chat' ), __( 'days', 'softtara-live-chat' ) ),
				'retention_spam_days'          => $f( __( 'Delete spam after', 'softtara-live-chat' ), __( '0 keeps it.', 'softtara-live-chat' ), __( 'days', 'softtara-live-chat' ) ),
			),
			'setChoices'    => array(
				'widget_display'            => array(
					'everywhere' => __( 'On every page', 'softtara-live-chat' ),
					'selected'   => __( 'On selected kinds of content', 'softtara-live-chat' ),
					'shortcode'  => __( 'Only where I add it', 'softtara-live-chat' ),
				),
				'widget_position'           => array(
					'right' => __( 'Bottom right', 'softtara-live-chat' ),
					'left'  => __( 'Bottom left', 'softtara-live-chat' ),
				),
				'chat_routing'              => array(
					'least_active' => __( 'Give to the least busy agent online', 'softtara-live-chat' ),
					'round_robin'  => __( 'Take turns between agents online', 'softtara-live-chat' ),
					'manual'       => __( 'Wait for an agent to take them', 'softtara-live-chat' ),
				),
				'ticket_routing'            => array(
					'least_active' => __( 'Give to the agent with the fewest open requests', 'softtara-live-chat' ),
					'round_robin'  => __( 'Take turns between agents', 'softtara-live-chat' ),
					'manual'       => __( 'Leave unassigned until someone takes them', 'softtara-live-chat' ),
				),
				'ticket_status_after_reply' => array(
					'waiting_customer' => __( 'Set "waiting on customer" (pauses the resolution target)', 'softtara-live-chat' ),
					'unchanged'        => __( 'Leave the status as it is', 'softtara-live-chat' ),
				),
				'ticket_default_priority'   => array(
					'low'    => __( 'Low', 'softtara-live-chat' ),
					'normal' => __( 'Normal', 'softtara-live-chat' ),
					'high'   => __( 'High', 'softtara-live-chat' ),
					'urgent' => __( 'Urgent', 'softtara-live-chat' ),
				),
				'privacy_consent'           => array(
					'off'      => __( 'Show nothing extra', 'softtara-live-chat' ),
					'notice'   => __( 'Show a privacy notice', 'softtara-live-chat' ),
					'checkbox' => __( 'Require ticking an "I agree" box (recorded with the date)', 'softtara-live-chat' ),
				),
			),
			'automatic'     => __( 'Automatic', 'softtara-live-chat' ),
			'priorityCol'   => __( 'Priority', 'softtara-live-chat' ),
			'firstCol'      => __( 'First reply within', 'softtara-live-chat' ),
			'resolveCol'    => __( 'Resolved within', 'softtara-live-chat' ),
			'hoursUnit'     => __( 'hours', 'softtara-live-chat' ),
			'days'          => array(
				'mon' => __( 'Monday', 'softtara-live-chat' ),
				'tue' => __( 'Tuesday', 'softtara-live-chat' ),
				'wed' => __( 'Wednesday', 'softtara-live-chat' ),
				'thu' => __( 'Thursday', 'softtara-live-chat' ),
				'fri' => __( 'Friday', 'softtara-live-chat' ),
				'sat' => __( 'Saturday', 'softtara-live-chat' ),
				'sun' => __( 'Sunday', 'softtara-live-chat' ),
			),
			'closedDay'     => __( 'Closed', 'softtara-live-chat' ),
			'openFrom'      => __( 'Opens', 'softtara-live-chat' ),
			'openUntil'     => __( 'Closes', 'softtara-live-chat' ),
			'extraRanges'   => __( 'Extra time ranges for this day are kept but only the first is shown here.', 'softtara-live-chat' ),
			'addHoliday'    => __( 'Add holiday', 'softtara-live-chat' ),
			/* translators: %s: a date. */
			'removeDate'    => __( 'Remove %s', 'softtara-live-chat' ),
			'noHolidays'    => __( 'No holidays.', 'softtara-live-chat' ),
			'saveTab'       => __( 'Save changes', 'softtara-live-chat' ),
			'savedTab'      => __( 'Saved.', 'softtara-live-chat' ),
			/* translators: %s: list of setting names. */
			'adjustedTab'   => __( 'Saved. Some values were outside their limits and were corrected: %s.', 'softtara-live-chat' ),
			'unsaved'       => __( 'You have unsaved changes.', 'softtara-live-chat' ),
			'preview'       => __( 'Preview', 'softtara-live-chat' ),
			'prevFrame'     => __( 'Preview of the chat widget on your site', 'softtara-live-chat' ),
			'prevNote'      => __( 'This is the real widget on your home page, with your unsaved changes. Nothing typed here is sent.', 'softtara-live-chat' ),
			/* translators: %s: contrast ratio, such as 2.1. */
			'contrastLow'   => __( 'This colour is hard to see against a white page (contrast %s:1; at least 3:1 is recommended). The button may not stand out.', 'softtara-live-chat' ),
			/* translators: %s: contrast ratio, such as 9.4. */
			'contrastOk'    => __( 'Contrast against a white page: %s:1. Text on the button is switched to dark or light automatically for readability.', 'softtara-live-chat' ),
			'pickPages'     => __( 'Filter pages', 'softtara-live-chat' ),
			'viewSite'      => __( 'See it on your site', 'softtara-live-chat' ),
			'tpl'           => array(
				'ticket_received'      => __( 'To customer: request received', 'softtara-live-chat' ),
				'ticket_reply'         => __( 'To customer: agent replied', 'softtara-live-chat' ),
				'ticket_status'        => __( 'To customer: resolved or closed', 'softtara-live-chat' ),
				'portal_link'          => __( 'To customer: sign-in link', 'softtara-live-chat' ),
				'chat_transcript'      => __( 'To visitor: copy of a chat', 'softtara-live-chat' ),
				'agent_new_ticket'     => __( 'To team: new request', 'softtara-live-chat' ),
				'agent_assigned'       => __( 'To agent: request assigned', 'softtara-live-chat' ),
				'agent_customer_reply' => __( 'To agent: customer replied', 'softtara-live-chat' ),
				'agent_sla'            => __( 'To agent: target warning or missed', 'softtara-live-chat' ),
			),
			'tplSubject'    => __( 'Subject', 'softtara-live-chat' ),
			'tplBody'       => __( 'Text', 'softtara-live-chat' ),
			'tplInsert'     => __( 'Insert a placeholder:', 'softtara-live-chat' ),
			'tplPlain'      => __( 'Emails are sent as plain text.', 'softtara-live-chat' ),
			'tplSave'       => __( 'Save email', 'softtara-live-chat' ),
			'tplReset'      => __( 'Restore default', 'softtara-live-chat' ),
			'tplResetQ'     => __( 'Restore the default wording for this email?', 'softtara-live-chat' ),
			'tplTest'       => __( 'Send me a test', 'softtara-live-chat' ),
			/* translators: %s: email address. */
			'tplTestSent'   => __( 'Test sent to %s.', 'softtara-live-chat' ),
			'tplCustom'     => __( 'Customised', 'softtara-live-chat' ),
			/* translators: %s: list of placeholders such as {nope}. */
			'tplUnknown'    => __( 'Saved, but these placeholders are not available in this email and will appear as typed: %s', 'softtara-live-chat' ),
			'formFields'    => __( 'Fields', 'softtara-live-chat' ),
			'formHelp'      => __( 'Name, email, subject and description are always asked. Topic and priority can be hidden.', 'softtara-live-chat' ),
			'fieldLabel'    => __( 'Label', 'softtara-live-chat' ),
			'fieldKey'      => __( 'Key', 'softtara-live-chat' ),
			'fieldType'     => __( 'Type', 'softtara-live-chat' ),
			'fieldHelp'     => __( 'Help text', 'softtara-live-chat' ),
			'fieldOpts'     => __( 'Options, one per line', 'softtara-live-chat' ),
			'fieldReq'      => __( 'Required', 'softtara-live-chat' ),
			'fieldShow'     => __( 'Show on the form', 'softtara-live-chat' ),
			/* translators: %s: field name. */
			'fieldUp'       => __( 'Move %s up', 'softtara-live-chat' ),
			/* translators: %s: field name. */
			'fieldDown'     => __( 'Move %s down', 'softtara-live-chat' ),
			/* translators: %s: field name. */
			'fieldRemove'   => __( 'Remove %s', 'softtara-live-chat' ),
			'fieldAdd'      => __( 'Add a field', 'softtara-live-chat' ),
			'fieldBuilt'    => __( 'Built in', 'softtara-live-chat' ),
			'types'         => array(
				'text'     => __( 'Short text', 'softtara-live-chat' ),
				'email'    => __( 'Email', 'softtara-live-chat' ),
				'textarea' => __( 'Long text', 'softtara-live-chat' ),
				'select'   => __( 'Drop-down', 'softtara-live-chat' ),
				'radio'    => __( 'Choose one', 'softtara-live-chat' ),
				'checkbox' => __( 'Tick boxes', 'softtara-live-chat' ),
				'category' => __( 'Topic', 'softtara-live-chat' ),
				'priority' => __( 'Priority', 'softtara-live-chat' ),
			),
			'formSave'      => __( 'Save form', 'softtara-live-chat' ),
			'newField'      => __( 'New field', 'softtara-live-chat' ),
			'topics'        => __( 'Topics', 'softtara-live-chat' ),
			'topicsHelp'    => __( 'Customers pick a topic on the form. A topic can send requests to a team and set a priority.', 'softtara-live-chat' ),
			'topicName'     => __( 'New topic', 'softtara-live-chat' ),
			'addTopic'      => __( 'Add topic', 'softtara-live-chat' ),
			'defTeam'       => __( 'Send to team', 'softtara-live-chat' ),
			'defPriority'   => __( 'Priority', 'softtara-live-chat' ),
			'siteDefault'   => __( 'Default', 'softtara-live-chat' ),
			'archiveT'      => __( 'Archive', 'softtara-live-chat' ),
			'restoreT'      => __( 'Restore', 'softtara-live-chat' ),
			'deleteT'       => __( 'Delete', 'softtara-live-chat' ),
			/* translators: %s: topic name. */
			'deleteTopicQ'  => __( 'Delete the topic %s? Its requests keep their history but lose the topic.', 'softtara-live-chat' ),
			'privacyTools'  => __( 'To export or erase one person’s data, use WordPress’s Tools → Export Personal Data and Erase Personal Data. Chats and requests are included.', 'softtara-live-chat' ),
			'openTools'     => __( 'Open the export tool', 'softtara-live-chat' ),
			'retentionWarn' => __( 'Deletion runs once a day and cannot be undone.', 'softtara-live-chat' ),
			'uninstallNote' => __( 'What happens to all data if the plugin is deleted is set on System status.', 'softtara-live-chat' ),
		);
	}

	/** Reports screen. */
	public static function reports(): array {
		return array(
			'navReports'    => __( 'Reports', 'softtara-live-chat' ),
			'rpPeriod'      => __( 'Period', 'softtara-live-chat' ),
			'rpPresets'     => array(
				'7'      => __( 'Last 7 days', 'softtara-live-chat' ),
				'30'     => __( 'Last 30 days', 'softtara-live-chat' ),
				'90'     => __( 'Last 90 days', 'softtara-live-chat' ),
				'month'  => __( 'This month', 'softtara-live-chat' ),
				'last'   => __( 'Last month', 'softtara-live-chat' ),
				'custom' => __( 'Custom dates', 'softtara-live-chat' ),
			),
			'rpFrom'        => __( 'From', 'softtara-live-chat' ),
			'rpTo'          => __( 'To', 'softtara-live-chat' ),
			'rpApply'       => __( 'Show', 'softtara-live-chat' ),
			'rpAllTeams'    => __( 'All teams', 'softtara-live-chat' ),
			/* translators: %s: the site's time zone, such as Asia/Dhaka. */
			'rpTz'          => __( 'Days and hours are in your site’s time zone (%s). Times are medians: half of cases were faster.', 'softtara-live-chat' ),
			'rpLoading'     => __( 'Working out the figures…', 'softtara-live-chat' ),
			'rpCapped'      => __( 'This period has more than 50,000 chats or requests; only the first 50,000 are counted. Choose a shorter period for exact figures.', 'softtara-live-chat' ),
			'rpChats'       => __( 'Chats', 'softtara-live-chat' ),
			'rpTickets'     => __( 'Requests', 'softtara-live-chat' ),
			'rpAgents'      => __( 'Agents', 'softtara-live-chat' ),
			'mChats'        => __( 'Chats started', 'softtara-live-chat' ),
			'mAnswered'     => __( 'Answered', 'softtara-live-chat' ),
			'mFirst'        => __( 'First reply', 'softtara-live-chat' ),
			/* translators: %s: a duration, such as 3 min. */
			'mFirstP90'     => __( '9 in 10 answered within %s', 'softtara-live-chat' ),
			'mSatisfied'    => __( 'Satisfied', 'softtara-live-chat' ),
			/* translators: 1: number of ratings. 2: average rating, such as 4.5. */
			'mRatingsOf'    => __( 'Ratings: %1$d, average %2$s out of 5', 'softtara-live-chat' ),
			'mNoRatings'    => __( 'No ratings yet', 'softtara-live-chat' ),
			/* translators: %d: number of messages left while nobody was online. */
			'mOffline'      => __( 'Left a message while nobody was online: %d', 'softtara-live-chat' ),
			'mCreated'      => __( 'Requests opened', 'softtara-live-chat' ),
			/* translators: 1: requests resolved in the period. 2: requests open now. */
			'mResolvedN'    => __( 'Resolved in this period: %1$d. Open now: %2$d.', 'softtara-live-chat' ),
			'mResolution'   => __( 'Time to resolve', 'softtara-live-chat' ),
			'mSlaFirst'     => __( 'First-reply target met', 'softtara-live-chat' ),
			'mSlaRes'       => __( 'Resolution target met', 'softtara-live-chat' ),
			/* translators: 1: targets met. 2: targets decided. */
			'mSlaOf'        => __( '%1$d of %2$d', 'softtara-live-chat' ),
			'mNoTargets'    => __( 'No targets decided yet', 'softtara-live-chat' ),
			/* translators: %d: number of requests reopened. */
			'mReopened'     => __( 'Reopened: %d', 'softtara-live-chat' ),
			'none'          => __( 'None', 'softtara-live-chat' ),
			/* translators: %s: a duration, such as 3 min. */
			'mAvg'          => __( 'Average: %s', 'softtara-live-chat' ),
			/* translators: %s: a percentage, such as 4%. */
			'mReopenRate'   => __( 'Reopened: %s', 'softtara-live-chat' ),
			'cByStatus'     => __( 'Where they stand now', 'softtara-live-chat' ),
			'cTopPages'     => __( 'Pages they started from', 'softtara-live-chat' ),
			'tOpenNow'      => __( 'Open right now', 'softtara-live-chat' ),
			'tOpenedPeriod' => __( 'Opened in this period', 'softtara-live-chat' ),
			'tByStatus'     => __( 'By status', 'softtara-live-chat' ),
			'tByTeam'       => __( 'By team', 'softtara-live-chat' ),
			'defsTitle'     => __( 'How these figures are worked out', 'softtara-live-chat' ),
			'defs'          => array(
				array( __( 'Period', 'softtara-live-chat' ), __( 'Whole days in your site’s time zone. Chats and requests count in the period they started; "resolved in this period" counts by the day they were resolved.', 'softtara-live-chat' ) ),
				array( __( 'Median', 'softtara-live-chat' ), __( 'Half of cases were faster than this. Unlike an average, one very slow case cannot distort it.', 'softtara-live-chat' ) ),
				array( __( '9 in 10', 'softtara-live-chat' ), __( 'The 90th percentile: nine in ten cases were at least this fast.', 'softtara-live-chat' ) ),
				array( __( 'First reply', 'softtara-live-chat' ), __( 'From the start to the first public reply by a person. Automatic emails and private notes do not count.', 'softtara-live-chat' ) ),
				array( __( 'Time to resolve', 'softtara-live-chat' ), __( 'From the start until it was marked resolved, in calendar time.', 'softtara-live-chat' ) ),
				array( __( 'Answered', 'softtara-live-chat' ), __( 'Chats that received a public reply from an agent.', 'softtara-live-chat' ) ),
				array( __( 'Satisfied', 'softtara-live-chat' ), __( 'Ratings of 4 or 5 out of 5, as a share of all ratings given.', 'softtara-live-chat' ) ),
				array( __( 'Targets met', 'softtara-live-chat' ), __( 'Requests whose first reply or resolution came by the target time, counting business hours if they are switched on and not counting time waiting on the customer. Requests whose target has not yet passed are left out.', 'softtara-live-chat' ) ),
				array( __( 'Reopened', 'softtara-live-chat' ), __( 'Share of requests opened in the period that were reopened at least once.', 'softtara-live-chat' ) ),
				array( __( 'Missing data', 'softtara-live-chat' ), __( 'A dash means there was nothing to measure. It is never shown as zero.', 'softtara-live-chat' ) ),
			),
			'dash'          => '–',
			/* translators: 1: the change, such as "up 12%" or "2 min faster". 2: the earlier dates, such as 22 Oct – 20 Nov. */
			'vsPrev'        => __( '%1$s compared with %2$s', 'softtara-live-chat' ),
			/* translators: %s: a percentage or number of points, such as 12%. */
			'up'            => __( 'up %s', 'softtara-live-chat' ),
			/* translators: %s: a percentage or number of points, such as 12%. */
			'down'          => __( 'down %s', 'softtara-live-chat' ),
			/* translators: %s: a duration, such as 2 min. */
			'faster'        => __( '%s faster', 'softtara-live-chat' ),
			/* translators: %s: a duration, such as 2 min. */
			'slower'        => __( '%s slower', 'softtara-live-chat' ),
			/* translators: %s: a number, such as 4.5. */
			'points'        => __( '%s points', 'softtara-live-chat' ),
			'noChange'      => __( 'no change', 'softtara-live-chat' ),
			/* translators: %s: the earlier dates, such as 22 Oct – 20 Nov. */
			'noPrevDays'    => __( 'Nothing to compare with in %s', 'softtara-live-chat' ),
			/* translators: %s: a number. */
			'peak'          => __( 'Most in a day: %s', 'softtara-live-chat' ),
			'units'         => array(
				/* translators: %d: seconds. */
				's' => __( '%d s', 'softtara-live-chat' ),
				/* translators: %d: minutes. */
				'm' => __( '%d min', 'softtara-live-chat' ),
				/* translators: 1: hours. 2: minutes. */
				'h' => __( '%1$d h %2$d min', 'softtara-live-chat' ),
				/* translators: 1: days. 2: hours. */
				'd' => __( '%1$d d %2$d h', 'softtara-live-chat' ),
			),
			'cPerDay'       => __( 'Chats per day', 'softtara-live-chat' ),
			'cStarted'      => __( 'Started', 'softtara-live-chat' ),
			'cAnswered'     => __( 'Answered', 'softtara-live-chat' ),
			'cBusiest'      => __( 'Busiest times', 'softtara-live-chat' ),
			'cBusiestHelp'  => __( 'When chats start, by day and hour. Darker means more.', 'softtara-live-chat' ),
			'cRatings'      => __( 'Ratings', 'softtara-live-chat' ),
			/* translators: %d: stars from 1 to 5. */
			'cStars'        => __( '%d out of 5', 'softtara-live-chat' ),
			'tPerDay'       => __( 'Requests per day', 'softtara-live-chat' ),
			'tOpened'       => __( 'Opened', 'softtara-live-chat' ),
			'tResolved'     => __( 'Resolved', 'softtara-live-chat' ),
			'tByTopic'      => __( 'By topic', 'softtara-live-chat' ),
			'tByPriority'   => __( 'By priority', 'softtara-live-chat' ),
			'tBySource'     => __( 'How they came in', 'softtara-live-chat' ),
			'noTopic'       => __( 'No topic', 'softtara-live-chat' ),
			'asTable'       => __( 'Show as table', 'softtara-live-chat' ),
			'asChart'       => __( 'Show as chart', 'softtara-live-chat' ),
			'day'           => __( 'Day', 'softtara-live-chat' ),
			'count'         => __( 'Count', 'softtara-live-chat' ),
			'weekdays'      => array( __( 'Mon', 'softtara-live-chat' ), __( 'Tue', 'softtara-live-chat' ), __( 'Wed', 'softtara-live-chat' ), __( 'Thu', 'softtara-live-chat' ), __( 'Fri', 'softtara-live-chat' ), __( 'Sat', 'softtara-live-chat' ), __( 'Sun', 'softtara-live-chat' ) ),
			/* translators: 1: weekday. 2: hour of the day. 3: number of chats. */
			'hourCell'      => __( '%1$s %2$s:00, chats: %3$d', 'softtara-live-chat' ),
			'aName'         => __( 'Agent', 'softtara-live-chat' ),
			'aChats'        => __( 'Chats', 'softtara-live-chat' ),
			'aReplies'      => __( 'Replies', 'softtara-live-chat' ),
			'aFirst'        => __( 'First reply', 'softtara-live-chat' ),
			'aRating'       => __( 'Rating', 'softtara-live-chat' ),
			'aTickets'      => __( 'Requests', 'softtara-live-chat' ),
			'aResolved'     => __( 'Resolved', 'softtara-live-chat' ),
			'aSla'          => __( 'Targets met', 'softtara-live-chat' ),
			'aEmpty'        => __( 'No agent activity in this period.', 'softtara-live-chat' ),
			'aNote'         => __( 'Use these figures to plan cover and spot who needs help, not to rank people: a few hard cases can make anyone look slow.', 'softtara-live-chat' ),
			'export'        => __( 'Download CSV', 'softtara-live-chat' ),
			'exports'       => array(
				'summary' => __( 'Summary', 'softtara-live-chat' ),
				'chats'   => __( 'Chats', 'softtara-live-chat' ),
				'tickets' => __( 'Requests', 'softtara-live-chat' ),
				'agents'  => __( 'Agents', 'softtara-live-chat' ),
			),
			'exportNote'    => __( 'Names and emails are included only for people allowed to see contacts.', 'softtara-live-chat' ),
			'empty'         => __( 'Nothing happened in this period.', 'softtara-live-chat' ),
		);
	}

	/** The services banner from the plugin's authors. */
	public static function services_banner(): array {
		return array(
			'region'        => __( 'From Softtara, the makers of this plugin', 'softtara-live-chat' ),
			'from'          => __( 'From the makers of Softtara Live Chat', 'softtara-live-chat' ),
			'title'         => __( 'Need a website, or help with this one?', 'softtara-live-chat' ),
			'body'          => __( 'Softtara designs and builds WordPress websites: new sites, redesigns, speed and security fixes, and custom features like this plugin. Tell us what you need on WhatsApp, or see our work.', 'softtara-live-chat' ),
			'whatsapp'      => __( 'Chat on WhatsApp', 'softtara-live-chat' ),
			'whatsappShort' => __( 'WhatsApp', 'softtara-live-chat' ),
			'visit'         => __( 'Visit softtara.com', 'softtara-live-chat' ),
			'visitShort'    => __( 'softtara.com', 'softtara-live-chat' ),
			/* translators: %s: phone number. */
			'call'          => __( 'or call %s', 'softtara-live-chat' ),
			'later'         => __( 'Remind me later', 'softtara-live-chat' ),
			'never'         => __( 'Don’t show again', 'softtara-live-chat' ),
			'close'         => __( 'Close, remind me later', 'softtara-live-chat' ),
			'slimTitle'     => __( 'Need a website?', 'softtara-live-chat' ),
			'slimBody'      => __( 'Softtara, the makers of this plugin, builds WordPress sites.', 'softtara-live-chat' ),
		);
	}

	/** @return array<string,mixed> */
	public static function support(): array {
		return array(
			'submit'         => __( 'Send request', 'softtara-live-chat' ),
			'submitting'     => __( 'Sending…', 'softtara-live-chat' ),
			/* translators: %d: upload progress, 0 to 100. */
			'uploading'      => __( 'Uploading %d%%', 'softtara-live-chat' ),
			'required'       => __( 'Fill in this field.', 'softtara-live-chat' ),
			'optional'       => __( 'optional', 'softtara-live-chat' ),
			'choose'         => __( 'Choose…', 'softtara-live-chat' ),
			'fixErrors'      => __( 'Some fields need attention. They are marked below.', 'softtara-live-chat' ),
			'attach'         => __( 'Attach files', 'softtara-live-chat' ),
			/* translators: 1: most files at a time. 2: size limit in megabytes. */
			'attachHelp'     => __( 'Up to %1$d at a time, %2$d MB each.', 'softtara-live-chat' ),
			/* translators: %s: file name. */
			'remove'         => __( 'Remove %s', 'softtara-live-chat' ),
			/* translators: 1: file name. 2: size limit in megabytes. */
			'tooLarge'       => __( '%1$s is over the %2$d MB limit.', 'softtara-live-chat' ),
			/* translators: %s: file name. */
			'badType'        => __( '%s is not a file type we accept.', 'softtara-live-chat' ),
			/* translators: %d: most files allowed in one message. */
			'tooMany'        => __( 'You can attach up to %d at a time.', 'softtara-live-chat' ),
			'doneTitle'      => __( 'Request received', 'softtara-live-chat' ),
			/* translators: %s: the customer's email address. */
			'doneBody'       => __( 'Keep this number. We emailed a confirmation to %s with a link to follow your request.', 'softtara-live-chat' ),
			'doneView'       => __( 'View your request', 'softtara-live-chat' ),
			'doneAnother'    => __( 'Send another request', 'softtara-live-chat' ),
			/* translators: %d: number of files that could not be saved. */
			'filesFailed'    => __( 'Files that could not be saved: %d. You can add them as a reply.', 'softtara-live-chat' ),
			'error'          => __( 'That did not work. Try again.', 'softtara-live-chat' ),
			'rateLimited'    => __( 'Too many attempts. Wait a few minutes and try again.', 'softtara-live-chat' ),
			'loading'        => __( 'Loading…', 'softtara-live-chat' ),
			'signInTitle'    => __( 'Your support requests', 'softtara-live-chat' ),
			'signInBody'     => __( 'Enter the email you used. We will send a link that signs you in.', 'softtara-live-chat' ),
			'email'          => __( 'Email', 'softtara-live-chat' ),
			'sendLink'       => __( 'Email me a sign-in link', 'softtara-live-chat' ),
			'linkSent'       => __( 'Check your inbox for a link from us. It works once and expires soon.', 'softtara-live-chat' ),
			'newRequest'     => __( 'New request', 'softtara-live-chat' ),
			'myRequests'     => __( 'Your requests', 'softtara-live-chat' ),
			'noRequests'     => __( 'You have no support requests yet.', 'softtara-live-chat' ),
			'signOut'        => __( 'Sign out', 'softtara-live-chat' ),
			/* translators: %s: the customer's name or email. */
			'signedInAs'     => __( 'Signed in as %s', 'softtara-live-chat' ),
			'signedInTicket' => __( 'Viewing one request from an emailed link.', 'softtara-live-chat' ),
			'allRequests'    => __( 'All requests', 'softtara-live-chat' ),
			/* translators: %s: a date. */
			'opened'         => __( 'Opened %s', 'softtara-live-chat' ),
			/* translators: %s: a date. */
			'updated'        => __( 'Updated %s', 'softtara-live-chat' ),
			'reply'          => __( 'Your reply', 'softtara-live-chat' ),
			'sendReply'      => __( 'Send reply', 'softtara-live-chat' ),
			'reopenHint'     => __( 'This request is resolved. Replying will reopen it.', 'softtara-live-chat' ),
			/* translators: %s: support request number. */
			'closedHint'     => __( 'This request is closed. Send a new request and mention %s.', 'softtara-live-chat' ),
			'you'            => __( 'You', 'softtara-live-chat' ),
			'support'        => __( 'Support', 'softtara-live-chat' ),
			/* translators: %s: new status, such as Resolved. */
			'statusChanged'  => __( 'Status changed to %s', 'softtara-live-chat' ),
			'reopened'       => __( 'Request reopened', 'softtara-live-chat' ),
			'details'        => __( 'Details you gave', 'softtara-live-chat' ),
			'linkExpired'    => __( 'That link has expired or was already used. Request a new one below.', 'softtara-live-chat' ),
			'linkInvalid'    => __( 'That link is not valid. Request a new one below.', 'softtara-live-chat' ),
			'notFound'       => __( 'This request is not available. You may need to sign in again.', 'softtara-live-chat' ),
			'emailInvalid'   => __( 'Enter an email address like name@example.com.', 'softtara-live-chat' ),
			'privacyPolicy'  => __( 'Privacy policy', 'softtara-live-chat' ),
			'consentAgree'   => __( 'I agree', 'softtara-live-chat' ),
			'consentNeeded'  => __( 'Please agree to continue.', 'softtara-live-chat' ),
			'loginRequired'  => __( 'Please sign in to send a support request.', 'softtara-live-chat' ),
			'signIn'         => __( 'Sign in', 'softtara-live-chat' ),
		);
	}
}
