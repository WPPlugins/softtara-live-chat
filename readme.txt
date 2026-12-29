=== Softtara Live Chat ===
Contributors: amin4
Tags: live chat, help desk, support tickets, customer support
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Live chat, help desk and support tickets for customer support. Chats, requests and contact details stay in your own WordPress database.

== Description ==

Softtara Live Chat gives your site a chat widget, a support
request form, a customer portal and a complete agent workspace inside the
WordPress dashboard. Nothing is sent to an outside service: every chat, request,
file and contact detail is stored on your own server.

= For visitors and customers =

* A light chat widget that works with any theme, on phones too, and with keyboards and screen readers.
* When nobody is online, visitors leave a message and get the reply by email.
* A support request form with your own fields and topics, and protection against spam bots.
* A customer portal where people follow their requests and reply, opened from a link in their email or by signing in.
* An optional privacy notice or "I agree" box, recorded with the wording shown.

= For your support team =

* **Chats:** an inbox (mine, waiting, unread, ended), the conversation with the visitor's details beside it, replies and amber private notes that visitors never see, saved replies inserted with `/`, files, tags, priorities, transfers between agents and teams, and turning a chat into a support request.
* **Support requests:** a queue with response and resolution targets, business hours and holidays, an email-style thread, status, priority, topics, owners, followers and a full history.
* **Overview, contacts and reports:** what needs attention now, every contact's chats and requests, and reports with charts, comparisons with the previous period and CSV downloads.
* **Team:** roles for agents, supervisors (read-only) and managers, per-person permission adjustments, teams with their own routing, and chat limits.
* Desktop alerts and an optional sound for new chats.

= Built carefully =

* Visitor sessions, email links and sign-in links use random tokens stored only as hashes, expire, and can be revoked.
* Files are checked by their contents, stored under random names outside public access, and served only through short-lived signed links.
* Every action is checked against the person's permissions and team.
* Works with page caching, multisite and large sites; private data never appears in cached pages.
* Supports WordPress's Export and Erase Personal Data tools, automatic deletion of old data, and offers suggested privacy-policy text.
* Translation-ready, with notes for translators.

= Privacy =

Everything the plugin stores stays in your WordPress database and a private
uploads folder on your own server:

* **Contacts:** the name and email address visitors and customers give, and optionally their phone number.
* **Conversations and requests:** messages, replies, private staff notes, files people attach, ratings, and a history of changes.
* **Visit context:** the page someone was on, the page they came from, browser, operating system, device type, language and time zone. IP addresses are stored only if you switch that on (off by default).
* **Consent:** if you show a privacy notice or an "I agree" box, the date and the exact wording someone agreed to.
* **Sessions:** visitors and customers are recognised by random tokens; only a scrambled (hashed) form is stored.

You choose how long chats and requests are kept (Settings → Privacy). Chats and
requests are included in WordPress's Tools → Export Personal Data and Erase
Personal Data. The plugin suggests text for your privacy policy under
Settings → Privacy; review it for your own site.

= External services =

This plugin does not connect to any external service. It sends no data to
Softtara or anyone else, loads no scripts, fonts or images from other servers,
and contains no analytics or tracking.

Emails (notifications, request replies, sign-in links) are sent through your
site's own WordPress mail setup (`wp_mail()`), so they go wherever your site
already sends email, such as an SMTP plugin you have configured.

The System status page's storage check asks your own site for one temporary
file in the plugin's uploads folder, to confirm that files cannot be opened by
URL. The request goes to your own server only, and the file is deleted
immediately.

Administrators may see an optional note from Softtara with two links,
https://wa.me/8801720175669 (WhatsApp) and https://softtara.com. They are
ordinary links: nothing is sent unless an administrator clicks one, and they
contain no tracking. WhatsApp's terms: https://www.whatsapp.com/legal/terms-of-service
and privacy policy: https://www.whatsapp.com/legal/privacy-policy.

= Source code =

The plugin ships with its complete, readable source code. There is no build
step: the JavaScript and CSS you install are the files that were written.

== Installation ==

1. In the dashboard go to Plugins → Add New → Upload Plugin, choose `softtara-live-chat.zip`, then activate it. The chat widget appears on every page straight away.
2. Create a page called "Support" containing `[softtara_support_portal]`. Emails link to this page so customers can follow their requests; it also offers the request form.
3. Optionally create a "Contact support" page containing `[softtara_support_ticket_form]`.
4. Open **Softtara Support → System status** and confirm every required check passes. Click **Run storage check**; if it reports that files can be opened by URL (common on Nginx), add the rule below.
5. Open **Softtara Support → Settings** to set the widget's colour and wording, business hours, response targets, emails and privacy options.
6. Add your team under **Softtara Support → Team**, then set yourself online in the workspace.

= Nginx =

    location ~* /wp-content/uploads/softtara-live-chat-[a-f0-9]+/ { deny all; }

== Frequently Asked Questions ==

= Where are chats and requests stored? =

In your WordPress database, in tables named `…softtara_slcs_…`. Files go to a
private folder with a random name. Nothing is sent to Softtara or anyone else.

= What happens to my data if I deactivate or delete the plugin? =

Deactivating never removes anything. Deleting the plugin also keeps all data
unless you turn on "Delete all plugin data when the plugin is deleted" under
System status. With that on, every table, file, setting and permission the
plugin created is removed.

= Who can see what? =

Agents see chats and requests for their own teams plus anything assigned to
them; supervisors and managers can see all teams. Supervisors are read-only.
Only administrators change site settings. Managers adjust individual agents'
permissions under Team.

= Does it work on multisite? =

Yes. Activate it on single sites or across the network. Each site keeps its own
chats, requests, settings and team, and deleting a site deletes its support
data too. Sites added later are set up automatically when the plugin is
network-activated.

= Why were visitors signed out, or ticket links stopped working? =

Session and link hashes are keyed with your WordPress salts. Changing the salts
in `wp-config.php` signs visitors out and invalidates links sent by email.
Customers can request a new link from the portal.

= Attachments are not saved, or "Private file storage" fails on System status =

The web server user must be able to write to the storage folder and its monthly
sub-folders. If WP-CLI or a deploy script ran as another user (often root),
those folders may belong to that user. Fix the ownership (for example
`chown -R www-data:www-data wp-content/uploads/softtara-live-chat-*`) and run
WP-CLI as the web server user (`sudo -u www-data wp …`). Messages are always
saved; only the files fail, and each failure is listed under Recent errors.

= Does it work with page caching? =

Yes. Pages contain no visitor-specific data; everything personal is loaded from
the REST API, which caching plugins do not cache. Make sure your cache does not
cache `/wp-json/` responses (none of the common plugins do by default).

= Can I show the widget only on some pages? =

In Settings → Chat widget, "Where it appears" offers every page, selected kinds
of content (for example pages but not blog posts), or only where you add
`[softtara_live_chat]`. You can also exclude individual pages such as a
checkout. Developers can use the `softtara_slcs_show_widget` filter.

= How do I handle a request to export or delete someone's data? =

Use WordPress's Tools → Export Personal Data and Erase Personal Data. Chats and
requests are included. Erasing removes the person's details and everything they
wrote or uploaded; staff replies and request records are kept without personal
details. Staff-only notes are not exported unless the
`softtara_slcs_export_include_notes` filter returns true.

= How does it cope with a busy site? =

It was tested with 20,000 chats, 200,000 messages and 10,000 requests. Checks
that browsers make every few seconds take a few milliseconds, and a full year's
report takes under a second. Searching message text reads the text itself, so
it takes about half a second per 200,000 messages. Use Settings → Privacy to
delete old chats automatically if you prefer a smaller history.

= What is the "Need a website?" box? =

Administrators see an optional note from Softtara, the makers of this plugin,
offering website design and development, on the plugin's own screens only.
"Remind me later" (or ✕) hides it for 7 days, then 20, then once a month;
"Don't show again" hides it for good. It loads nothing from outside your site
and its links contain no tracking. Support staff never see it. Developers can
turn it off with `add_filter( 'softtara_slcs_show_services_banner', '__return_false' );`.

= My site is behind a proxy or CDN. =

Rate limits use `REMOTE_ADDR`. If every request appears to come from your
proxy, supply the real client address with the `softtara_slcs_client_ip`
filter, but only from a proxy you trust.

== Screenshots ==

1. The chat widget on a site: a visitor chatting with an agent.
2. The chat workspace: inbox, conversation with a private note, and the visitor's details.
3. A support request: email-style thread, response targets and request details.
4. The overview: who is waiting, overdue requests and who is online.
5. Settings, with a live preview of the real widget on your site.
6. Reports: comparisons with the previous period, charts and busiest times.

== Changelog ==

= 1.0.0 =
* Initial release.

== Credits ==

The agent workspace uses the Manrope typeface by The Manrope Project Authors, licensed under the SIL Open Font License 1.1 (included in `assets/fonts/`). It is bundled with the plugin, so no font is loaded from an outside service.
