=== Contact Forms, Live Support, CRM, Video Messages ===
Contributors: videowhisper
Author: VideoWhisper.com
Author URI: https://videowhisper.com
Plugin Name: Contact Forms, Live Support, CRM
Plugin URI: https://consult.videowhisper.com/
Donate link: https://videowhisper.com/
Tags: helpdesk, support tickets, live chat, contact form, crm
License: GPLv3
License URI: https://www.gnu.org/licenses/gpl-3.0.html
Requires at least: 6.9
Requires PHP: 8.2
Tested up to: 7.1
Stable tag: 1.21.5

Streamline support with integrated CRM, live chat, and custom contact forms for enhanced user interaction.


== Description ==

Revamp your customer service with this powerful tool that combines contact forms, support tickets, chat, and a comprehensive CRM system to enhance interaction and efficiency. Manage conversations front and back end, attach multimedia files, webcam recordings and customize contact forms for specific needs. A floating icon and reporting buttons on content facilitate communication, making it ideal for any business aiming to improve responsiveness and customer satisfaction.

= Benefits = 
* Unified Communication Platform: Integrates contact forms, support, chat, CRM into a single, efficient workflow.
* Enhanced Multimedia Support: Users can send messages with webcam, screen, and microphone recordings, enhancing interactive support.
* Customizable Contact Forms: Tailor contact forms with custom fields to collect specific information needed for various departments.
* Advanced Conversation Management: Manage and monitor conversations from both frontend and backend, improving service responsiveness.
* Email Confirmation for Security: Protects against spam by requiring email confirmation from visitors before starting conversations.
* Multilanguage Support: Offers real-time translation of messages with DeepL integration, catering to a global audience.
* Monetization Options: Integrates with the MicroPayments Plugin for paid support options, allowing for flexible revenue models.
* Comprehensive Reporting Tools: Easily report and manage content directly from posts with configurable buttons, enhancing content control.

= Features =
* Support pages in website frontend for starting/accessing conversations
* Members can open a conversation directly, while visitors have to confirm their email first
* Admins can see and access open Conversations from backend
* Report Content button for any post types (configurable)
* Contact Owner button for any post types (configurable)
* Contact Creator in BuddyPress/BuddyBoss profile for configurable roles
* My Conversations page to website frontend, to access own tickets by logged in users
* Custom support departments for website / report content / contact content owner / contact user
* Floating support buttons (contact, new messages) on all pages (can be disabled)
* Message counter in backend (site support) and frontend (for creators)
* Send webcam/screen/microphone recordings and file uploads in conversations
* Store new conversation attachments outside the web root and retrieve them with conversation access proof; administrators can inventory, migrate, and remove attachments
* Protected software/resource downloads catalog with optional plan-based access control
* Secure download gateway with short-lived signed links (no direct file URL exposure in frontend)
* API endpoint for updater/client plugins to list authorized downloads by contact credentials
* Custom contact forms with custom fields (text, dropdown, toggle) and data saved per contact
* Custom form per department enables custom fields per conversation (ticket)
* Invite by email to fill a form, contact a department or join a new conversation
* Can messages, add to later messages for quick replies
* Integrates with [MicroPayments Plugin](https://wordpress.org/plugins/paid-membership/ "MicroPayments – Paid Author Subscriptions, Digital Assets, Downloads, Membership") for paid support (per conversation, message)
* Account creation: search CRM contacts by name or email and generate a token using the selected contact ID.
* Customer account and organization views with access scoped to the signed-in contact.
* Structured properties editor for accounts, account plans and organization plans, with configurable fields and download access keys from the catalog.
* Registration forms:  register accounts in an external MySQL database, for self-hosted [VideoWhisper WebRTC](https://github.com/videowhisper/videowhisper-webrtc) and [VideoWhisper Server](https://github.com/videowhisper/videowhisper-server)
* Multilanguage conversations with DeepL integration for translating messages on request
* Support Wiki pages with Markdown rendering for headings, lists, tables, images, code blocks, quotes, dividers, links, Fomantic UI-compatible classes when Fomantic is available, and a lightweight stylesheet loaded only on pages that render Support Wiki/Markdown content
* Integration hooks for VideoWhisper Site Manager / Site Manager Pro, enabling AI tools to read conversations, prepare drafts for review, retrieve CRM stats, include external account counts when configured, and identify contact lead activity from conversation/message/account counts


More features to come ...

== Screenshots ==
1. Conversation (Ticket) View with Insert Files, Webcam/MicroPhone/Screen recordings
2. Custom Form with custom fields: text, dropdown, toggle
3. Buttons on content page
4. Report content support form
5. Floating support button on all pages

== Frequently Asked Questions ==

= How does system prevent bulk submissions from "visitor" bots? =

A visitor needs to register a contact and confirm email to create a new ticket.

= How are tickets secured ? =

Each contact (email) has a code to access ticket.

= How are conversation attachments stored? =

New attachments and recordings require writable storage outside the web document root. The default is a `vw-support-attachments/site-{blog-id}` directory beside the WordPress home directory; a site administrator can configure another private local path through the `vwls_attachment_storage_directory` filter. Attachment types and size limits are in Application settings. Ticket Admin can count, migrate and remove attachments for selected tickets. Migration verifies a private backup and retains originals for review when it detects shared or unsupported references. Existing files remain public until migrated and verified public copies are removed. Backups are retained separately and are not included in attachment counts.

= How are downloads secured ? =

Downloads are served through a protected gateway endpoint. Public items are allowed when the download access key is empty; protected items require matching organization plan properties and valid contact authentication.

= Can Support Wiki pages render Markdown? =

Yes. Support Wiki pages can render agentic Markdown content automatically, and the `[videowhisper_support_markdown]` / `[vws_markdown]` shortcodes can render Markdown in regular content. The renderer supports headings, paragraphs, ordered and unordered lists, pipe tables, block images, fenced code blocks, blockquotes, dividers, inline code, bold, italic, absolute links, and relative wiki links. Rendered output includes Fomantic UI-compatible classes such as `ui table`, `ui list`, `ui header`, `ui message`, `ui image`, and `ui breadcrumb` where appropriate, plus a lightweight stylesheet for breadcrumbs, tables, lists, quotes/citations, code blocks, and figures on pages that need it.

= How does this integrate with VideoWhisper Site Manager? =

When VideoWhisper Site Manager is active, site admins can enable read-only AI access for users to retrieve their own CRM conversations. VideoWhisper Site Manager Pro can additionally enable message writes, admin CRM stats, contact retrieval, and new conversation creation. This plugin exposes integration hooks so Site Manager Pro can use the current CRM notification templates, cooldown settings, contact activity summaries, and external account database counts without exposing database passwords.

Site Manager's dynamic agent guide documents CRM tools when this plugin and the relevant Site Manager settings are active. User tools include `crm_list_my_conversations` and `crm_get_my_conversation_messages`; Pro can add `crm_send_my_conversation_message`, `crm_admin_get_stats`, `crm_admin_list_conversations`, `crm_admin_get_conversation_messages`, `crm_admin_send_conversation_message`, `crm_admin_list_contacts`, and `crm_admin_open_conversation`.

= Why must statistics users have a linked WordPress user ID? =

A signed-in WordPress user is identified by their WordPress numeric user ID. Their CRM contact must have that same value in its uid field; the streaming account's Contact ID then points to that contact. Matching an email alone does not establish this ownership. Review the CRM contact's linked WordPress user and account Contact ID before allowing statistics access; do not replace the account Contact ID with a WordPress user ID.

= Translation status =

The English translation template is maintained. No translated locale catalogs are bundled with this release. Site-specific translations must be updated for new access and consent wording before use.

== External services ==

* DeepL: when a site administrator supplies an API key and enables translations, authenticated translation requests send message text and source/target languages to https://api.deepl.com or https://api-free.deepl.com. Updating the supported-language list sends the API credential. Service: https://www.deepl.com/ ; Terms: https://www.deepl.com/en/pro-license ; Privacy: https://www.deepl.com/en/privacy .
* Email: normal notifications use WordPress wp_mail and the site's configured transport. If the administrator selects Postmark or Brevo and supplies credentials, notification/test requests send sender/recipient addresses, subject, message and configured headers to https://api.postmarkapp.com/email or https://api.brevo.com/v3/smtp/email. Postmark terms/privacy: https://postmarkapp.com/terms-of-service and https://postmarkapp.com/privacy-policy . Brevo terms/privacy: https://www.brevo.com/legal/termsofuse/ and https://www.brevo.com/legal/privacypolicy/ . No test email is sent automatically.
* Google reCAPTCHA: only when enabled with site/secret keys, covered forms load https://www.google.com/recaptcha/api.js and submit the response token (and visitor IP when supplied) to https://www.google.com/recaptcha/api/siteverify for spam checks. Service: https://cloud.google.com/security/products/recaptcha ; Terms: https://cloud.google.com/terms ; Privacy information: https://cloud.google.com/terms/cloud-privacy-notice . Site owners must configure any required visitor consent.
* Analytics: configured event names are sent to an existing window.gtag/dataLayer integration when present, including form/conversation event metadata. The plugin does not create a Google Analytics account. Site owners control analytics loading and consent. Google Analytics terms: https://marketingplatform.google.com/about/analytics/terms/us/ ; Privacy: https://policies.google.com/privacy .
* Optional streaming/account providers: only when their database/API/server settings are supplied, the plugin exchanges account, organization, plan, authentication, schedule, stream and usage information with those configured destinations. These may be self-hosted. Provider URLs, terms and privacy policies are determined by the administrator's selected provider. VideoWhisper's server project: https://github.com/videowhisper/videowhisper-webrtc . VideoWhisper service terms/privacy: https://www.videowhisper.com/view.php?p=Terms+of+Use and https://www.videowhisper.com/view.php?p=Privacy+Policy .

Geolocation now uses local server GeoIP data only. The former automatic third-party IP lookup is removed. Trusted reverse proxies can be declared with the vws_support_trusted_proxy_ips filter; otherwise rate limits use the validated connecting IP address.

== Application source ==

The corresponding source for the included Support React application is in source/support/, with its dependency lock and BUILD.txt instructions. The WordPress plugin runs the bundled compiled assets without Node.js. The source export excludes deployment settings and private credentials.

== Bundled libraries ==

Fomantic UI 2.9.4 (MIT), https://github.com/fomantic/Fomantic-UI , and Chart.js 4.4.0 (MIT), https://github.com/chartjs/Chart.js , are served locally. Their license notices are included in semantic/LICENSE.md and static/vendor/chartjs/LICENSE.md. The legacy CDN setting no longer offloads these libraries.

== License ==

This plugin is released under a GPL license.

= Organization contacts =

The Organization tab lists names and contact addresses for the current contact and other members assigned to the same organization, in pages of 25. Directory access requires a confirmed CRM contact linked to the signed-in WordPress user. Organization identity is derived on the server; URL parameters cannot select another organization. Contact PINs, metadata and account credentials are excluded.

== Trial lifecycle (opt-in) ==

Native Trial lifecycle administration prepares additive storage, previews existing accounts and configures explicit trial plans. Defaults are 60 initial days, two 30-day customer renewals, 30 inactive days and a warning five days before the next deadline. Preparing/upgrading does not activate restrictions or enroll existing accounts. Unknown activity/domain history requires review.


Domain proof uses public HTTPS with pinned public DNS, no redirects/proxies, and a fresh HMAC challenge to the configured site. The streaming server and clients must be installed/tested separately before an administrator enables enrollment. Service cache changes can take up to five minutes; WordPress cron determines notification timing. Already negotiated P2P media cannot be certified stopped by disconnecting signaling. Trial-only pages must be excluded from third-party page caches.

The current template includes the new trial UI and emails. No bundled CRM locales are provided. Existing customer data/history is retained; expired one-use access codes are cleaned in bounded batches. No automatic subscription cancellation, paid-plan suspension or cPanel change is performed.

= How are free and trial project allowances shared? =

An organization plan's `accounts` property is one shared pool across its current contacts. Active accounts on the registration default plan and other trial plans consume slots. Suspended accounts and accounts upgraded to another non-trial premium plan do not consume them. Pending verification reserves capacity. Existing projects are retained if the pool is already full; new creation, renewal and resume must fit available capacity. Organization membership is read from current native contacts, not an old account link.

An explicit organization `accounts: 0` permits no new free/trial projects; it does not restrict independent premium accounts. Where no organization pool is defined, the contact-level registration allowance applies; legacy global zero retains its existing unlimited meaning. With lifecycle policy enabled, `vws_free_accounts` can impose an additional per-contact ceiling beneath the shared pool. The global lifecycle default is three. Disabling trial clocks does not disable the existing registration capacity policy.


== Changelog ==

= 1.21.5 =
* Group CRM screens into Conversations, Contacts and Organizations, Downloads, Accounts, Wiki, and Settings according to role and enabled features.
* Fix a PHP 8.5 warning in CRM navigation and use the React libraries provided by WordPress.
* Improve department defaults, connection support, account and plan tools, and notification handling.
* Stripe billing has been discontinued in Live Support Tickets. Contact VideoWhisper if you are interested in a billing integration.
* Keep basic streaming account and plan management for self-hosted VideoWhisper WebRTC and VideoWhisper Server. Operator-only bulk updates, managed access and agent delivery use optional extensions.

= 1.21.4.5 =
* Preserve compatibility with connected plugins and existing account settings.

= 1.21.3 =
* Allow support requests with reviewed diagnostics and reuse a verified Updater connection with per-plugin consent.

= 1.21.2 =
* Group organization Pro installs by plugin with shared slot usage, account details, and owner controls.

= 1.21.1 =
* Apply customer-accepted Connect bonuses without enabling general trial registration or legacy campaigns.

= 1.21.0 =
* Link account creation notices and Connect to Downloads. Show long plan properties in expandable panels without widening the plan list.
* Add optional site connection support links and reviewed per-product trial offers for free accounts.
* Add Free and Paid account plan types, a configurable trial end action, and one-time bonus history.
* Preserve the original free trial allowance when a bonus plan returns to it.

= 1.20.1 =
* Use a numbered translation placeholder for replicated plan names.

= 1.20.0 =
* Replicate account and organization plans, identify or select their registration defaults, and browse 20 plans per page. Copies open for review without assigning customers.


= 1.19.3 =
* Include bounded numeric organization plan limits in existing signed Pro website refreshes, keeping connection summaries current without exposing arbitrary properties or changing access.

= 1.19.2 =
* Include package-declared Free-plugin prerequisites in authorized download catalogs without changing plan or website-verification permissions.

= 1.19.1 =
* Standardize streaming frameRate with compatible reads of saved framerate values and conservative conflicting plan ceilings. Keep existing app/site settings and service permissions.
* Compatibility at version-one wire boundaries mirrors the canonical value for older installed clients; no independent second frame-rate setting.

= 1.19.0 =
* Share organization project capacity across current contacts. Count active registration-default and trial plans; premium upgrades and suspension release slots.
* Apply the same authoritative, locked capacity check to registration, renewal and resume, including legacy registration while trial clocks remain disabled.
* Show shared usage in account/organization views and additive authenticated client metadata; retain ownership checks, existing projects and independent Pro allowances.
* Return expired optional organization trials to the configured non-trial Default, retaining history and later paid upgrades. Account trial expiry pauses the account.

= 1.18.1 =
* Group account and organization plan properties into expandable sections. Account-plan download inclusions use checkboxes; organization allowances retain numeric seat counts.
* Explain the private cross-site text-summary allowance separately from workspace document storage. Preserve manual JSON and unchanged values.

= 1.18.0 =
* Allow a positive account-plan download Access property to include a managed Pro plugin on that account without consuming an organization slot; otherwise use available organization slots.
* Consolidate install and quota review into Organization. Show installed plugins, plan-adjacent Upgrade and useful warnings on account cards.
* Replace account-list credentials with bounded reported-plugin/domain history and streaming callback conflict guidance. Retain standalone accounts, native permissions and existing updater connections.


= 1.17.0 =
* Consolidate My Accounts actions, domain links, search and ten-item pagination; add membership-scoped Installs with owner preferences and organization account quotas.
* Preserve existing detail workflows, pending renewal receipts, contact read rights, customer data and independently reviewed permissions.
* Expose the configured Media and Short Drama numeric access limits to authorized plan readers while keeping private properties excluded.


= 1.16.2 =
* Fix Ticket Admin pagination so page numbers and the selected issue filter remain in the URL query.
* Show contact confirmation beside each participant; confirmed representatives alone do not qualify a pending conversation for activation.


= 1.16.1 =
* Rechecks revoked account/site credentials, requires transactional one-use email-code storage, rejects invalid pause controls and removes browser SQL/debug confirmation disclosures.
* Includes corresponding Support application source and build instructions.


= 1.16.0 =
* Adds opt-in Developer trial, domain verification/quota, renewal portal and notification review; administrators control activation separately.
* Adds manually reviewed organization incentives and limited optional plugin-connection sessions.
* Prevents linking an unassigned legacy account by a domain string alone; sends account notifications only after a successful database insert.


= 1.15.0 =
* Activate all eligible Pending/Pending Answered conversations after verified contact confirmation; add native Ticket Admin diagnostics and selected repair for older mismatches.
* List the authenticated contact and other contacts from the same organization, with safe fields and pagination.


= 1.14.0 =
* Add durable private administrator conversation drafts with editing, revision checks, explicit sending and notification receipts in the native CRM and Support application.
* Show mapping amounts and intervals; search by product or CRM plan name.

= 1.13.10 =
* Separate Price to Plans, Mappings and Prices into on-demand subtabs, with searchable 10-row catalog pagination and retained selected-price save routing.

= 1.13.8 =
* Add Active Subscriptions review with existing CRM contact matches, search and ten-row pagination, ordered by the latest dated nonzero paid invoice for each subscription.

= 1.13.7 =
* Separate invoice, payment, subscription, buyer-association and manual account review into subtabs. Search synchronized names, emails, purchased items and provider IDs with 10 newest records per page.
* Synchronize minimal customer/product descriptions and exact invoice-payment relationships for useful review links and CRM contact suggestions; keep access changes manual and independently authorized.

= 1.13.6 =
* Add optional native Server sync controls, generic committed account/plan notifications and service providers selected by old/new plan properties.
* Reuse detected relay registration for targeted authenticated invalidation; queue bounded delivery with retries while retaining customer permissions and existing streaming registration behavior.

= 1.13.5 =
* Display common-currency invoice, payment and refund amounts consistently in currency units; label unfamiliar currency amounts as minor units.

= 1.13.4 =
* Show connection/read-only state, readable sync stages/counts/timestamps, cron delays and separate webhook-delivery verification.
* Keep sync errors on Health, replace unconnected-environment errors with setup guidance and make CRM write permission an advanced setting.

= 1.13.3 =
* Identify publishable/unrestricted API keys and incorrect webhook signing secrets with specific setup errors; keep rejected connections on the setup page.
* Show required credential prefixes, clarify Test Mode labels and accept surrounding copy/paste whitespace without relaxing restricted-key or environment checks.

= 1.13.1 =


= 1.13.0 =
* Add explicit buyer linking, Price-to-plan mappings, reviewed manual account/organization provisioning, delivery templates and representative drafts.
* Report payment delays, cancellations, refunds/disputes and administrator-selected paid accounts requiring evidence review. Manual account actions and hosting receipts require explicit review; no automatic suspension or WHM changes.
* Verify signed webhook receipts and current payment state, hold ambiguous partial jobs for reconciliation, and remove private account/SQL/message values from affected legacy logs.


= 1.12.14 =
* Edit common account and plan properties with configurable structured fields or the manual JSON editor. Organization plans include access keys from the Downloads catalog.
* Preserve unedited JSON values and report failed account and plan saves.

= 1.12.13 =
* Search for a CRM contact when creating an account and generate a new account token from its name and contact ID.
* Restrict account statistics to the signed-in user’s linked contact, and limit database diagnostics to administrators.

= 1.12.12 =
* Search accounts by contact name or email and avoid empty-pagination warnings.
* Require ticket-specific or representative access for existing conversations, and protect logged-in display-mode updates with a session nonce.
* Store new conversation files and recordings privately, enforce configurable upload types and sizes, and provide ticket-level inventory, migration with private backups, and removal tools. Existing public files require migration; shared or unusual references are retained for review.
* Store new restricted catalog uploads outside the web root and warn about existing files in public uploads.
* Bind additional database lookups and refresh the bundled support application.

= 1.12.11 =
* Generic capability-checked download catalog extension API with revision conflicts and atomic option preservation; no AI or paid tool registration.


= 1.12.10 =
* Resolve Plugin Check output/input findings, bind account property writes and combined account search filters, keep shortcode parameters as data, and protect provider diagnostics and client IP rate limits.
* Bundle UI/chart libraries locally, document optional services, and remove automatic external IP lookups. Local server GeoIP remains supported.
* Keep Wiki and lead-form constants compatible with PHP 7.4 by defining them on the plugin class.
* Security: authenticate translation requests with ticket/contact proof, protect language refresh with an administrator nonce, bound translation use, and disable object instantiation in legacy metadata readers. Rebuild the Support app with ticket PIN authentication.

= 1.12.9 =
* Setup: authenticated account settings include callback fingerprints so connected plugins can detect a different selection without disclosing private callback URL values.
* Security: log Remote Connect updated property names only; private callback URL values are not written to the update log. Advertise private_callback_push support so connected sites can migrate private callbacks safely.
* Security: escape login form values, discard unverified submitted usernames and never reflect passwords.

= 1.12.8 =

* Fixed external Lead Form embeds to load their REST configuration from the Support CRM origin, rather than from the plugin directory.
* Added GA4/dataLayer form-view, form-start, and recorded-lead events; first-party landing/referrer/campaign attribution; cross-domain click-ID forwarding; mobile-friendly multi-select chips; and native input validation.

= 1.12.7 =

* Added an approved Lead Form integration API for Site Manager Pro agents, including configured field validation and safe embed-shortcode retrieval.

= 1.12.6 =
* Added per-lead-form editable defaults for selected departments and custom fields, including text, textarea, select, multiselect, and toggle controls.

= 1.12.5 =
* Added centrally managed, JavaScript-embedded Lead Forms with configurable CRM fields, opaque redirect prefills, analytics, retention controls, rate limiting, and reCAPTCHA support.

= 1.12.4 =
* Moved screenshots to SVN assets and updated WordPress.org support metadata.
* Replaced direct asset file tags with WordPress enqueue APIs in app and admin loaders.

= 1.12.3 =
* Improved Support Wiki Markdown rendering for tables, images, relative links, dividers, Fomantic UI-compatible classes, page-scoped Markdown styling, and WordPress auto-paragraph normalization
* Documented Site Manager agent-guide discovery for Live Support Tickets CRM tools
* Added VideoWhisper Site Manager integration hooks for CRM message notifications, safe account DB metadata, and external account statistics
* Added Site Manager contact summary support for account ownership counts used in admin CRM contact lists

= 1.12.2 =
* Fix: DB migration bump to add missing organizationId column to vws_contacts table

= 1.10 =
* Google tracking gtag for main events: contact view/new/confirm, conversation view/new, message new, form view/submit 
* Tags

= 1.9 =
* Option to allow visitors start conversation before confirming contact (resulting in pending conversation)
* Counters for new and pending conversations in conversation list
* Support can see how many conversations a contact openeded and browse these
* Filter conversation list by status, department, contact
* Sort conversation list by status, created, updated

= 1.8 = 
* Add/Remove contacts from conversations
* Reply to messages in tickets
* Set custom conversation/message price for MicroPayments support with videowhisper_support_micropayments
* Unsupported email provider domains (disable domains with email issues or common for spammers)
* Access contact fields from backend conversation view, by clicking contact

= 1.7 = 
* Multilanguage conversations (each message can be in different language)
* DeepL integration for translating messages on request

= 1.6 = 
* Create new converation for specific contact (registered or not registered) and send notification to join
* Invite by email to fill form, open conversation with specific department
* Sort contacts by last form update
* Canned messages/responses

= 1.5 = 
* Insert audio/video recordings in conversations: webcam, screen, microphone
* Insert file uploads in conversations

= 1.4 =
* Custom fields can be added to departments and filled when starting conversations or associated to contacts with forms
* Link parsing in conversation messages & custom fields
* Forms enable contacts to fill and update contact fields

= 1.3 =
* MicroPayments integration for paid support: clients pay on request and providers when they answer
* Conversation management (close, delete)

= 1.2 =
* Custom support departments for website / report content / contact content owner / contact user
* Integrate Report Content for any post types
* Integrate Contact Owner for any post types
* Contact Creator in BuddyPress/BuddyBoss profile for configurable roles
* Floating support buttons (contact, new messages) on all pages (can be disabled)
* New message counter in backend (site support) and frontend (for creators)

= 1.1 =
* First release


= 1.12.10 =
Security update for translation access and PHP compatibility. Reload open Support application tabs.

== Upgrade Notice ==

= 1.21.5 =
Stripe billing has been discontinued in Live Support Tickets. Contact VideoWhisper if you are interested in a billing integration.
