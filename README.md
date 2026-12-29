# Softtara Live Chat

Self-hosted live chat, help desk and support tickets for WordPress. Chats,
requests, files and contact details stay in your own database; nothing is sent
to an outside service.

- **Version:** 1.0.0 · **Requires:** WordPress 6.8+ and PHP 8.1+, with a database WordPress supports (tested on MariaDB 10.11) · **License:** GPLv2 or later
- **Documents:** [usage guide](docs/USAGE.md) · [architecture](docs/ARCHITECTURE.md) · [REST API](docs/API.md) · [changelog](CHANGELOG.md)

## Installation

1. **Plugins → Add New → Upload Plugin**, choose `softtara-live-chat.zip`, install and activate. On multisite, activate per site or across the network.
2. Create a page called "Support" containing `[softtara_support_portal]`. Emails link here so customers can follow their requests; it also offers the request form.
3. Optionally create a "Contact support" page containing `[softtara_support_ticket_form]`.
4. Open **Softtara Support → System status**. Every required check should pass. Click **Run storage check** to confirm attachments cannot be opened by URL (see Troubleshooting for Nginx).
5. Open **Softtara Support → Settings**: widget colour and wording, where it appears, business hours, response targets, emails, privacy.
6. Add your team under **Softtara Support → Team**, then go online from the top of the workspace.

Updating: install the new ZIP over the old one. Database changes run by
themselves on the first page load and never remove data.

## Shortcodes

| Shortcode | Shows |
| --- | --- |
| `[softtara_support_portal]` | The customer portal: sign-in by email link, the customer's requests and replies, and the request form |
| `[softtara_support_ticket_form]` | The support request form on its own |
| `[softtara_live_chat]` | The chat widget on this page, when "Where it appears" is set to "Only where I add it" (it also works with the other choices) |

Pages with these shortcodes are safe to cache: they contain no personal data.

## Roles and permissions

Give someone access under **Team → Add an agent** (any WordPress user), choose a
role, then adjust individual permissions with **Edit** if needed. Agents see
their own teams' work and anything assigned to or involving them; roles with
"See work across all teams" see everything.

| Permission | Administrator | Manager | Agent | Supervisor (read-only) |
| --- | --- | --- | --- | --- |
| Open the support workspace | ✓ | ✓ | ✓ | ✓ |
| View chats | ✓ | ✓ | ✓ | ✓ |
| Reply to chats | ✓ | ✓ | ✓ | |
| Add private notes to chats | ✓ | ✓ | ✓ | |
| Claim, assign and transfer chats | ✓ | ✓ | ✓ | |
| Delete chats permanently | ✓ | ✓ | | |
| View tickets | ✓ | ✓ | ✓ | ✓ |
| Reply to tickets | ✓ | ✓ | ✓ | |
| Add private notes to tickets | ✓ | ✓ | ✓ | |
| Change ticket status, priority, category and tags | ✓ | ✓ | ✓ | |
| Claim, assign and transfer tickets | ✓ | ✓ | ✓ | |
| Create tickets for customers | ✓ | ✓ | ✓ | |
| Delete tickets permanently | ✓ | ✓ | | |
| View contact profiles | ✓ | ✓ | ✓ | ✓ |
| Manage shared saved replies | ✓ | ✓ | | |
| Manage agents | ✓ | ✓ | | |
| Manage teams | ✓ | ✓ | | |
| Manage ticket forms and categories | ✓ | ✓ | | |
| View reports | ✓ | ✓ | | ✓ |
| Export reports | ✓ | ✓ | | |
| Manage plugin settings | ✓ | | | |
| See work across all teams | ✓ | ✓ | | ✓ |

Overrides can only add or remove these plugin permissions, never WordPress
capabilities. Pausing an agent ("Active" off) removes all their access at once.

## Privacy

- **Stored:** names and emails people give, their messages and files, the page
  they were on, browser, system, device, language and time zone. IP addresses
  only if you switch that on (off by default).
- **Not sent anywhere:** no outside services, no geolocation lookups, no
  tracking scripts.
- **Consent:** optionally show a privacy notice or require an "I agree" box;
  agreement is recorded with its date and exact wording.
- **People's rights:** Tools → Export Personal Data and Erase Personal Data
  include chats and requests. Erasing removes the person's details and what they
  wrote or uploaded; staff replies and request records stay, without personal
  details.
- **Retention:** delete ended chats, closed requests and spam automatically
  after a number of days you choose (Settings → Privacy). Email delivery
  records are kept 90 days.
- **Policy text:** suggested wording is offered under Settings → Privacy in
  WordPress.
- **Uninstall:** keeps all data unless you turn on deletion under System
  status; then everything the plugin created is removed.

## Troubleshooting

| Problem | What to do |
| --- | --- |
| "Private file storage" fails, or files are not saved | The web server user must own the storage folder: `chown -R www-data:www-data wp-content/uploads/softtara-live-chat-*`. Run WP-CLI as that user. Messages are always saved; file failures are listed under Recent errors. |
| Storage check says files can be opened by URL (Nginx) | Add `location ~* /wp-content/uploads/softtara-live-chat-[a-f0-9]+/ { deny all; }`. |
| The widget does not appear | Check Settings → Chat widget ("Show the chat widget", "Where it appears", excluded pages, "Hide on phones"). A caching plugin must not cache `/wp-json/`. |
| Visitors are signed out or emailed links stopped working | The WordPress salts in `wp-config.php` were changed. Customers can ask for a new link in the portal. |
| No emails arrive | WordPress cannot send mail from this server. Install an SMTP plugin. Settings → Emails → "Send me a test" confirms. Failures are listed on System status. |
| Everyone appears to come from one address (proxy or CDN) | Supply the real client address through the `softtara_slcs_client_ip` filter, only from a proxy you trust. |
| Agents appear offline | Presence lasts while the workspace is open; a closed tab expires after the time set in Settings → Chats. |
| Database warning on System status | Click "Repair database tables", or deactivate and activate the plugin; both only add what is missing. |

## Development

The source has no build step. The tests, a test report and a feature checklist are in the separate development package:

```bash
# Every suite (needs a disposable site, WP-CLI, MariaDB/MySQL; browser suites need Node and Chromium)
bash tests/run-tests.sh /path/to/wordpress http://localhost:8080

# Multisite and upgrade checks, on disposable installs only
bash tests/multisite/run.sh /path/to/network http://network-url
bash tests/upgrade/run.sh /path/to/site old-release.zip new-release.zip

# Static analysis (rules in phpcs.xml.dist and phpstan.neon.dist)
phpcs
phpstan analyse -c phpstan.neon.dist
```

Never run the tests on a live site: they create and delete users, pages and data.
