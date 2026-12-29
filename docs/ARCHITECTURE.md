# Softtara Live Chat: architecture (1.0.0)

This document describes the plugin as built: how it is organised, how a chat
and a support request travel through it, how it is secured, and how it is
installed, upgraded and removed. The REST endpoints are listed in `API.md`.

## Principles

- **Self-hosted.** Everything lives in the site's own database and file
  system. No outside service is called.
- **Chats and tickets are separate systems** that link to each other, with their
  own tables, lifecycles, permissions and screens.
- **One source of truth for permissions.** Every endpoint checks a capability,
  then the person's team scope (`Auth/AgentScope`), on the server.
- **No build step.** The front end is plain JavaScript and CSS, so the code that
  ships is the code that was reviewed.
- **Additive changes only.** Migrations only add; uninstall deletes data only if
  the site owner asked for it.

## File tree

```
softtara-live-chat/
  softtara-live-chat.php   Plugin header, constants, requirement check, boot
  uninstall.php            Runs Core/Uninstaller (deletes only if chosen)
  readme.txt               WordPress.org readme
  CHANGELOG.md
  languages/               softtara-live-chat.pot (1,016 strings)
  assets/
    widget.js, widget.css         Visitor chat widget (Shadow DOM)
    support.js, support.css       Request form and customer portal
    workspace.js, workspace.css   Agent workspace (single-page app)
    admin.css                     System status screen
    fonts/                        Manrope (variable, Latin) and its SIL Open Font License
  includes/                PSR-4: SoftTara\LiveChatSupport\…
    Autoloader.php
    Core/          Plugin (boot), Activator, Deactivator, Uninstaller, Cron, Requirements
    Database/      Schema (22 tables), Migrator, Migration001–003, Seeder
    Auth/          Capabilities, AgentDirectory, AgentScope, VisitorSessions,
                   VisitorIdentity, TicketAccessTokens, PortalAccess
    Services/      Conversations, Messages, Participants, Inbox, Routing, Presence,
                   Typing, Tickets, TicketReplies, TicketQueue, TicketForms,
                   TicketCategories, TicketNumbers, Sla, BusinessCalendar,
                   ChatTicketLinks, Contacts, Teams, Tags, CannedReplies,
                   Attachments, AuditLog, PortalLinks, Reports
    Rest/          Routes + one controller per area (visitor, agent chat, agent
                   tickets, public tickets, attachments, admin, saved replies,
                   desk, settings, reports)
    Frontend/      Frontend (shortcodes, asset loading, display rules), Strings
    Admin/         Menu, WorkspacePage, StatusPage
    Notifications/ Mailer, EmailTemplates, ChatNotifier, TicketNotifier
    Privacy/       Consent, PersonalData (export/erase), Retention
    Storage/       PrivateStorage
    Support/       Settings, Clock, Text, Token, Cookies, ClientIp, RateLimiter,
                   FormGuard, Logger, UserAgent
  docs/            ARCHITECTURE, API, USAGE
  tests/           (development package only) integration, http, e2e,
                   multisite, upgrade, performance
```

## Layers

| Layer | Responsibility |
| --- | --- |
| `Core` | Boot order, activation per site or network, cron, uninstall |
| `Database` | Table definitions (dbDelta), versioned migrations with a lock |
| `Auth` | Who someone is (WordPress user, visitor session, emailed link, portal session) and what they may do |
| `Services` | Business rules; no HTTP knowledge. Every write goes through a service |
| `Rest` | Validation, permission callbacks, shaping responses. Thin over services |
| `Frontend`, `Admin` | Load assets only where needed; render mount points; pass configuration |
| `Notifications` | Plain-text email through `wp_mail`, editable templates, a log without addresses or bodies |
| `Privacy` | Consent records, WordPress export/erase, automatic deletion |
| `Storage` | Private attachment folder with an exposure probe |

## Data model (22 tables, prefix `{wp_prefix}softtara_slcs_`)

| Area | Tables |
| --- | --- |
| People | `contacts`, `visitor_sessions`, `agents`, `teams`, `team_members` |
| Chat | `conversations`, `conversation_participants`, `messages` |
| Tickets | `tickets`, `ticket_replies`, `ticket_access_tokens`, `ticket_followers`, `ticket_categories`, `ticket_forms` |
| Shared | `conversation_ticket_links`, `attachments`, `canned_replies`, `tags`, `tag_links`, `audit_log` |
| Operations | `rate_limits`, `mail_log` |

Events (joined, assigned, status changed) are rows in `messages` and
`ticket_replies` with `kind = 'event'`, so threads and history read in order.
One open chat per visitor is enforced by a unique `open_lock`. Claims are
race-safe conditional updates. Schema 3 adds `(status, updated_at…)` and
`resolved_at` indexes used by polled change checks and reports.

## How a chat travels

1. **Visitor opens the widget.** `GET /visitor/status` says whether anyone is
   online. The widget lives in a Shadow DOM so themes cannot restyle or break it.
2. **First message.** `POST /visitor/identify` (name, email, consent if
   required) creates or finds a contact and sets a hashed session cookie;
   `POST /visitor/conversations` starts the chat. With nobody online it becomes
   an offline message and the team is emailed.
3. **Routing.** `Routing` picks an agent (least busy, round robin, or none) per
   site or team, respecting chat limits and presence.
4. **Live updates by polling.** The widget checks every 3 seconds while a chat is
   active (configurable 2–15), slower when idle, paused in hidden tabs, with
   back-off after errors. Agents' workspaces use change fingerprints, so an
   unchanged inbox costs one indexed count.
5. **Agent replies or adds a private note.** Notes are `visibility = 'private'`
   and are filtered out of every visitor response, transcript and export.
6. **End.** Resolve, close, rate, email a transcript, or turn the chat into a
   support request (public messages copied in).

## How a support request travels

1. **Form.** `POST /tickets` with the site's configured fields, a honeypot and a
   signed timestamp (minimum 3 seconds), consent if required, and rate limits.
2. **Creation.** A number like `ST-7KQ2M9` (Crockford base 32), targets from the
   priority or topic, routing, and a confirmation email with an access link.
3. **Targets.** `Sla` computes due times in business hours (site time zone,
   holidays), pauses while waiting on the customer, warns once and records a
   breach once per target (five-minute sweep). States: on track, due soon,
   breached, paused, met, missed.
4. **Conversation.** Agents reply (customer emailed) or add notes; customers
   reply from the portal. Status follows rules (for example a customer reply
   reopens a request that was waiting on them).
5. **Portal access** has exactly three routes: the emailed link, an emailed
   sign-in link (single use, short-lived), or a WordPress login. None reveal
   whether an email address has requests.

## Security model

- **Identities.** Agents are WordPress users with plugin capabilities. Visitors
  and customers hold random 256-bit tokens; only HMAC hashes (keyed with the
  WordPress salts) are stored. Tokens expire, rotate on identification, and can
  be revoked.
- **Authorisation.** 22 capabilities with presets (agent, supervisor, manager)
  and per-person overrides that cannot grant non-plugin capabilities. Agents
  are limited to their teams, their own items and items they took part in.
  Checked in the REST layer and again in services.
- **Request forgery.** Agent requests carry the WordPress REST nonce. Visitor
  requests require a custom header (`X-Softtara-Request`) that cross-site forms
  cannot send.
- **Abuse.** Fixed-window rate limits per visitor and per IP for chats,
  messages, forms, sign-in links and downloads; spam handling; honeypot.
- **Files.** Type detected from contents; allow-list (scripts, HTML and SVG
  never); random names in a private folder; served only through signed links
  that expire, with `nosniff` and a sandboxing content policy.
- **Output.** The front end builds the page with `textContent` only, never HTML
  from strings. PHP escapes on output. SQL uses `$wpdb->prepare()` throughout;
  the test harness fails on any placeholder mismatch.
- **Privacy.** IP storage off by default; consent recorded with its wording;
  personal-data export and erase; automatic deletion; nothing personal in
  cached pages; the mail log holds no addresses or message bodies.

## Background jobs

| Hook | Schedule | Work |
| --- | --- | --- |
| `softtara_slcs_sla_check` | every 5 minutes | Target warnings and breaches |
| `softtara_slcs_daily_maintenance` | daily | Expire visitor sessions and access tokens, clear old rate-limit counters, auto-close resolved chats, automatic deletion (if set), delete email delivery records older than 90 days |

## Lifecycle

- **Activation** (one site or the whole network) creates or repairs tables,
  runs pending migrations, grants capabilities to administrators, prepares
  private storage and schedules jobs. Sites added later to a network are set up
  automatically.
- **Updates** run pending migrations on the first load (`Migrator::maybe_upgrade`),
  under a lock. A test ties `SCHEMA_VERSION` to the newest migration.
- **Deactivation** stops scheduled jobs only.
- **Uninstall** deletes nothing unless the site chose "delete all data"; then it
  removes tables, files, capabilities and every option with the plugin's
  prefix. On multisite each site's own choice is respected, and deleting a site
  removes its support tables.

## Front end

- **Widget:** loads only where the display rules allow (every page, selected
  content types, or the shortcode, minus exclusions). About 12 KB of script and
  3 KB of styles gzipped; one status request on load.
- **Workspace:** a single-page app in the dashboard (about 36 KB gzipped),
  polling the REST API, keyboard operable, responsive down to phone width.
- **Support pages:** shortcodes render an empty container; secrets arrive in the
  URL fragment and are removed from the address bar.

## Extension points

| Name | Type | Use |
| --- | --- | --- |
| `softtara_slcs_show_widget` | filter | Final say on whether the widget loads on a request |
| `softtara_slcs_client_ip` | filter | Real client IP behind a trusted proxy |
| `softtara_slcs_rate_limit` | filter | Adjust a rate limit |
| `softtara_slcs_email_template` | filter | Change an email after rendering |
| `softtara_slcs_export_include_notes` | filter | Include staff notes in personal-data exports |
| `softtara_slcs_booted` | action | After the plugin has loaded |
| `softtara_slcs_conversation_deleting`, `softtara_slcs_ticket_deleting` | actions | Before a chat or request is deleted |
