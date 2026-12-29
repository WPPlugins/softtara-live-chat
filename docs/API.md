# REST API reference (1.0.0)

Base: `/wp-json/softtara-live-chat/v1`. All times are ISO 8601 UTC. Message
bodies are plain text; always render them with `textContent` (never `innerHTML`).

## Visitor endpoints

Every request must send `X-Softtara-Request: 1`. Identity comes from the
`softtara_slcs_vs` cookie (HttpOnly, SameSite=Lax). Logged-in WordPress users
should also send `X-WP-Nonce` so WordPress recognises them. Chats that are not
the visitor's own answer **404**.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/visitor/status` | Availability, whether identified, open chat id, pre-chat requirements |
| POST | `/visitor/identify` | `name`, `email`, `locale`, `timezone`. Creates the contact and rotates the session |
| GET | `/visitor/conversations` | The visitor's last 20 chats |
| POST | `/visitor/conversations` | `message`, `client_ref`, `context{page_url,page_title,referrer,locale,timezone}`. 201 new, 200 continued |
| GET | `/visitor/conversations/{id}` | Chat summary |
| GET | `/visitor/conversations/{id}/messages` | Poll: `after_id` (new, with 10 s overlap; de-duplicate by `id`) or `before_id` (history), `limit` ≤ 100. Also returns `typing` (agent names) and `seen_up_to` |
| POST | `/visitor/conversations/{id}/messages` | `body`, `client_ref`. Retries with the same `client_ref` return `duplicate: true` |
| POST | `/visitor/conversations/{id}/typing` | `typing: bool` |
| POST | `/visitor/conversations/{id}/read` | `message_id` |
| POST | `/visitor/conversations/{id}/rating` | `rating` 1–5, `comment`. Once, after resolution |
| POST | `/visitor/conversations/{id}/transcript` | Emails the public transcript to the visitor's own address (masked in the answer). 5/hour |

The polling responses also include `agents_online` (cached for 15 seconds).

## Agent endpoints

Cookie authentication with `X-WP-Nonce` (`wp_create_nonce( 'wp_rest' )`).
Chats outside the agent's team scope answer **404**.

| Method | Path | Capability | Purpose |
| --- | --- | --- | --- |
| GET | `/agent/conversations` | chat_view | `view` (all, mine, unread, queued, pending, resolved, closed, spam), `team_id`, `priority`, `q`, `sort` (activity, newest, oldest, priority), `page`, `per_page` ≤ 50, `fingerprint` (returns `changed:false` when nothing changed) |
| GET | `/agent/conversations/{id}` | chat_view | Detail; contact and browsing context only with contacts_view |
| DELETE | `/agent/conversations/{id}?confirm=true` | chat_delete | Permanent delete |
| GET | `/agent/conversations/{id}/messages` | chat_view | Same cursors as visitors, includes notes and internal events |
| POST | `/agent/conversations/{id}/messages` | chat_reply / chat_note | `body`, `visibility` public/private, `client_ref`. A public reply to an unassigned chat claims it |
| POST | `…/{id}/claim` | chat_assign | 409 if someone else owns it |
| POST | `…/{id}/assign` | chat_assign | `user_id` (must be an active agent in the chat's team) |
| POST | `…/{id}/unassign` | chat_assign | Back to the queue |
| POST | `…/{id}/transfer` | chat_assign | `team_id` or null; re-routes |
| POST | `…/{id}/join`, `…/{id}/leave` | chat_reply / chat_view | |
| POST | `…/{id}/status` | chat_reply | `status` |
| POST | `…/{id}/priority` | chat_reply | `priority` |
| POST | `…/{id}/tags` | chat_reply | `add[]`, `remove[]` |
| POST | `…/{id}/typing`, `…/{id}/read` | chat_reply / chat_view | |
| POST | `…/{id}/transcript` | chat_reply | Emails the visitor a copy (public messages only); rate-limited per chat; recorded as a staff-only event |
| GET, POST | `/agent/presence` | access | POST `presence` (online, away, offline) also serves as the heartbeat; send at least every `heartbeat_ttl / 2` seconds |
| GET | `/agents` | access | Directory; managers also see presets and overrides |
| POST | `/agents` | agents_manage | `user_id`, `role_preset`, … |
| PATCH, DELETE | `/agents/{user_id}` | agents_manage | Nobody can grant access they lack. Removing an agent returns their chats to the queue |
| GET | `/users/search?q=` | agents_manage | Find WordPress users to add |
| GET, POST | `/teams` | access / teams_manage | |
| PATCH, DELETE | `/teams/{id}` | teams_manage | DELETE needs `confirm=true`, optional `reassign_to` |
| PUT, DELETE | `/teams/{id}/members/{user_id}` | teams_manage | |

Agent chat messages also accept `multipart/form-data` with `files[]` (see Attachments).

## Saved replies and summary (agents)

| Method | Path | Capability | Purpose |
| --- | --- | --- | --- |
| GET | `/agent/summary` | chat_view | Counts (queued, unread, mine) and the newest waiting / unread chats, for badges and alerts |
| GET, POST | `/canned-replies` | access | List (`q` searches shortcut, name, text) / create. Shared scopes (`team`, `global`) need canned_manage |
| PATCH, DELETE | `/canned-replies/{id}` | access | Own personal replies, or shared ones with canned_manage |
| POST | `/canned-replies/{id}/use` | access | `conversation_id` or `ticket_id`; returns the text with placeholders filled and counts the use |
| GET | `/agent/overview` | access | Waiting chats, today's chat figures, request counts and those needing attention, agents online |
| GET, PATCH | `/agent/me` | access | The agent's display name and `notification_prefs` (limits are managed by managers) |
| GET | `/contacts` | contacts_view | `q`, `page`, `per_page`; with chat and request counts |
| GET | `/contacts/{id}` | contacts_view | Details plus the chats and requests the viewer may see |

SLA states in ticket responses: `on_track`, `due_soon`, `breached` (overdue now),
`paused`, `met`, `missed` (completed after the target), `none`.

## Reports

| Method | Path | Capability | Purpose |
| --- | --- | --- | --- |
| GET | `/reports` | reports_view | `from`, `to` (site-time dates, inclusive, up to 366 days), optional `team_id`. Chats, requests, agents, and headline figures for the previous period of the same length |
| GET | `/reports/export` | reports_export | Same parameters plus `type` (`summary`, `chats`, `tickets`, `agents`). Streams a CSV file. Browser downloads pass `_wpnonce` |

Chats include `first_response_avg`, `resolution_avg`, `by_status`, `top_pages`;
requests include averages, `reopen_rate` and `backlog` (open now, by status,
priority and team). Averages and percentiles are `null` when there is nothing
to measure, never zero.

Times are in seconds; medians and 90th percentiles use the nearest-rank
method. Spam is excluded. Results respect the viewer's team scope.

## Settings (administrators: settings_manage)

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/settings` | Values, defaults, schema (type, limits, choices), published pages, site time zone |
| PATCH | `/settings` | `values` object; returns saved values and `adjusted` (keys corrected to fit limits) |
| GET | `/email-templates` | Every email with current and default wording and its placeholders |
| PATCH, DELETE | `/email-templates/{key}` | Save (`subject`, `body`; returns `unknown_placeholders`) or restore the default |
| POST | `/email-templates/{key}/test` | Sends the email with example values to the current user |
| GET | `/ticket-forms` | Forms, default first (forms_manage) |

When consent is set to "checkbox", `POST /visitor/identify` and `POST /tickets`
need `consent: true`; otherwise they answer 400 with field `consent`.

## Tickets: public form and customer portal

All routes require `X-Softtara-Request: 1`. Tickets the customer may not see answer **404**.
Customers get access only through: a ticket session (from an emailed ticket link,
or right after submitting), an email session (from a sign-in link), or their
WordPress login (send `X-WP-Nonce`). Portal cookie: `softtara_slcs_ps`.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/tickets/form` | Visible fields, categories, `form_token`, honeypot field name, upload limits, logged-in prefill |
| POST | `/tickets` | JSON or multipart (`files[]`). Fields by key, `form_token`, honeypot (must be empty), `idempotency_key`. Submitting faster than 3 s after loading the form is refused. Field errors: `data.fields` |
| POST | `/portal/request-link` | `email`. Always the same answer; emails a one-time link (60 min) if tickets exist |
| GET, POST, DELETE | `/portal/session` | POST `token` (from `#access=…` in the emailed link) starts a session; DELETE signs out |
| GET | `/portal/tickets` | The customer's tickets |
| GET | `/portal/tickets/{number}` | Detail (no owner, team or SLA data) |
| GET, POST | `/portal/tickets/{number}/replies` | Public replies only; POST `body`, `client_ref`, optional `files[]` |

## Tickets: agents

| Method | Path | Capability | Purpose |
| --- | --- | --- | --- |
| GET | `/agent/tickets` | ticket_view | `view` (all, mine, unassigned, new, open, in_progress, waiting_customer, waiting_staff, overdue, resolved, closed, spam), `team_id`, `category_id`, `priority`, `q` (number, subject, requester, reply text), `sort` (updated, newest, oldest, priority, sla), paging, `fingerprint` |
| POST | `/agent/tickets` | ticket_create | Create for a customer; `notify_customer` |
| GET, DELETE | `/agent/tickets/{id}` | ticket_view / ticket_delete | Detail includes SLA state, linked chats, followers |
| GET, POST | `/agent/tickets/{id}/replies` | ticket_view, then ticket_reply / ticket_note | POST `body`, `visibility`, `client_ref`, `files[]`. A public reply to an unowned ticket claims it |
| GET | `/agent/tickets/{id}/history` | ticket_view | Audit trail |
| POST | `…/{id}/claim`, `assign`, `unassign`, `transfer` | ticket_assign | |
| POST | `…/{id}/status`, `priority`, `category`, `tags` | ticket_manage | |
| POST | `…/{id}/follow`, `unfollow` | ticket_view | |
| POST | `/agent/conversations/{id}/convert` | ticket_create | Chat → ticket (public messages only); repeat calls return the same ticket |
| POST, DELETE | `/agent/conversations/{id}/links[/{ticket_id}]` | chat_reply | Link by `ticket_id` or `ticket_number` |
| GET, POST | `/ticket-categories` | ticket_view / forms_manage | |
| PATCH, DELETE | `/ticket-categories/{id}` | forms_manage | DELETE needs `confirm=true`, optional `reassign_to` |
| GET, PATCH | `/ticket-forms/{id}` | forms_manage | Built-in fields cannot be removed |

Spam tickets are visible only to people with ticket_delete.

## Attachments

Send files with the message they belong to (`multipart/form-data`, `files[]`,
up to 5). Every file is checked before anything is saved: allowed extension,
size, and the detected content type must match the extension. SVG, HTML,
scripts and executables are never accepted. Responses include
`attachments[]` with a download `url` valid for one hour.

`GET /attachments/{id}?exp=…&sig=…` serves the file only if the signature is
valid **and** the requester can currently see the chat or ticket; files on
private notes are only served to agents. Agent URLs include `_wpnonce`.

## Rate limits (per window)

new chats: 10/hour per visitor and 60/hour per address · messages: 30/minute ·
identify: 20/hour per address · new tickets: 10/hour per email and 30/hour per
address · ticket replies: 30/hour · sign-in links: 5/hour per address and 3/hour
per email (silently) · uploads: 20/hour. Exceeding a limit returns **429**.
