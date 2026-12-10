# DAVVAG Events

Version 1.10.8 adds **Choose from Asset Library** beside card image uploads and **Asset Library** in the advanced canvas. Browse/search the shared library, acquire a free image or explicitly purchase it with Davvag credits, then select it for your greeting. Covers, backgrounds, icons, thumbnails and canvas image layers are supported. The acquired original is optimized and embedded into the card, so recipients and standalone HTML downloads do not need an Asset Library login. SVG assets are rasterized for the embedded card image format; the original SVG stays in Asset Library. Image imports can be undone in the template designer.

Version 1.10.6 adds recipient card-open reports and shared Notifications email statistics, recipient search, open filters and CSV export. Personal-link opens begin recording on installation, once per recipient/browser session every 30 minutes. Reports identify the link recipient or invitation party, not a verified person. Historical and anonymous opens and email inbox opens are unavailable. Sent reflects provider acceptance; delivered requires provider confirmation. Report access remains owner-only. Deploy the new `davvag_events_card_opens` tenant schema with the app; SOSSData creates its storage on first use. Card opens do not change the event edit revision. Run `tests/reports_test.php` and `node --test tests/reports-ui.test.cjs` for targeted regression checks.

Version 1.10.0 adds [multiple greeting recipients](docs/greeting-recipients.md). Reopen a saved greeting to add people, inherit the published main message or write a custom message, preview/download their cards, and create personal sharing links or queue email.

Version 1.8.0 adds an **advanced free canvas** to the dedicated template editor. Position, resize and rotate vector layers; style text and gradients; group, lock and reorder artwork; draw freehand; and import SVG cards with their CSS. **Peace & Light example** opens the supplied Christmas/Hanukkah card as editable vector artwork. HTML and SVG downloads preserve the design. See [advanced canvas](docs/advanced-canvas.md).

Version 1.7.0 adds app-wide **System fonts** under the direct Admin settings page and **Custom template font** uploads under the card editor's **Card appearance** section. TTF, OTF, WOFF and WOFF2 files up to 256 KB are supported. Selected fonts are embedded in saved cards and HTML downloads. See [font uploads](docs/fonts.md).

Version 1.6.0 opens **Create template** and **Edit template** on a dedicated `#/app/davvag-events/template-editor` page. The visual HTML designer supports movable text, heading, image, icon, divider and spacer blocks, optional event fields, undo/redo, and invitation, greeting and blank layouts. Greeting cards can be saved and downloaded as standalone HTML without dates or a venue. See [the card designer guide](docs/template-designer.md).

Version 1.5.0 adds **Admin settings** for system administrators at `#/app/davvag-events/admin-settings`. Configure the Google Drive OAuth client and manage custom occasions. Custom occasions appear in the event editor and template designer, each with a free starter invitation. See [admin settings](docs/admin-settings.md).

Version 1.4.0 uses owner-only event workspaces and a personal template designer. The branded app header is removed. Event actions appear after opening or saving an owned event; global navigation offers My events and My templates. The designer lists only templates created, used, or purchased by the current profile. Edited copies of another creator's design are private and cannot be sold or published in the template market. Original creators can choose to publish their own designs.


Version 1.3.1 adds the [animated card Template Designer](docs/template-designer.md): visual layouts, background image and gallery thumbnail uploads, previews before purchase, replaceable images/icons, one-page guest shortcodes, and free or paid catalogue templates using Davvag credits. Open **Template Designer** in the Events navigation.


Local PHP/Webdock/Vue event management and private invitations. Release 1.1.1 implements the main host and guest flows; live provider verification and visual release QA remain outstanding. See [verification](docs/verification.md) for observed results and limits.

## This checkout

- Framework: `C:\xampp\htdocs\davvag-core`.
- Effective configuration: root `config.json`, no `DAVVAGCONFIG` or `LOCAL_DEV_HOST` override was present during installation.
- Tenant: `localhost`; `TENANT_RESOURCE_LOCATION` is `davvag-core/localhost`. This directory is a symbolic link to `C:\xampp\htdocs\apps.davvag.com`.
- Runtime app: `{TENANT_RESOURCE_LOCATION}/apps/davvag-events`.
- Versionable source: `packages/davvag-events/app`; schemas: `packages/davvag-events/schemas`. Git does not traverse the tenant symlink. The package is the earlier 1.0.0 snapshot. Current 1.0.1 fixes are maintained directly in the tenant apps directory per project policy; do not reinstall that older snapshot over this application.
- Default workspace: <http://localhost/davvag-core/#/app/davvag-events/dashboard>.
- Admin dock: <http://localhost/davvag-core/admin#/app/davvag-events/dashboard>.
- Public route: `http://localhost/davvag-core/#/app/davvag-events/invitation?eventId=EVENT_ID`. Private links also carry an opaque credential in the fragment. The app exchanges it by POST and removes it from the address bar.

Registered in `tenant.json`, `web_user.json`, and `sysadmin.json`. Startup remains `davvag-cms-v7` / `dock`. Public methods have explicit `usergroup_permission` rows for `anonymous`; the app is deliberately absent from the anonymous launcher registry. Service authorization remains mandatory regardless of framework permissions.

## Install and operate

For deployed `SaveEvent` PHP warnings or memory exhaustion, see [server troubleshooting](docs/server-troubleshooting.md). The app includes a SOSSData storage check and request diagnostics; required server/framework corrections are documented separately.

Run from the framework root, with the existing MySQL/Apache services available:

```powershell
& C:\xampp\php\php.exe davvag-core/localhost/apps/davvag-events/bin/install.php
& C:\xampp\php\php.exe davvag-core/localhost/apps/davvag-events/bin/worker.php 20
```

The app installer adds missing method permissions through SOSSData and installs the invitation email template without replacing an existing one. It does not create tables or run SQL migrations. `bin/migrate.php` remains an alias for this installer for existing deployment commands. Use `DAVVAG_EVENTS_FRAMEWORK_ROOT` when running CLI scripts from another directory; set `DAVVAG_EVENTS_HOST` when the request host is not `localhost`.

Deploy the four `davvag_events_*` table schema JSON files with the app and the matching SOSSData framework update. Events uses `Query`, `Insert`, `Delete`, `UpdateIf`, and `Transaction`; it has no raw-query or stored-procedure dependency. SOSSData creates missing storage from the schema files. The `phpmysql` adapter supports the required transactions and conditional updates; unsupported adapters fail explicitly. The datastore user needs normal CRUD and SOSSData schema-creation permissions. No routine privileges are needed. Existing event/settings rows remain compatible. Previously installed routines and migration-history rows are unused and can be retired separately by the database administrator.

Windows Task Scheduler: run `C:\xampp\php\php.exe` with arguments `C:\xampp\htdocs\davvag-core\davvag-core\localhost\apps\davvag-events\bin\worker.php 20`, starting in the framework root, every minute, using the same provider environment as Apache. On Linux, use a cron entry such as `* * * * * cd /srv/davvag && /usr/bin/php /srv/tenant/apps/davvag-events/bin/worker.php 20`. Multiple workers use leased atomic claims. Run the worker often enough for your upload volume; one Drive job transfers one bounded 8 MiB chunk per claim.

## Roles and privacy

Users need an accessible existing DAVVAG `profile.linkeduserid` associated with their authenticated account. Multiple linked profiles are supported: the oldest primary profile is selected consistently, with a fallback to the oldest accessible linked profile for legacy records. No account or profile records are changed during resolution. Only the event owner can list, open, edit, invite guests, manage seating, check in attendees, or use the other management operations. Tenant administrator status and legacy team memberships do not grant access to another profile?s event. Event lists filter by owner before pagination. Legacy member records remain stored but delegation is disabled.

Guests use RSVP capabilities scoped to one invitation party. Individual attendees are separate records, including plus-ones. Admission capabilities are separate from RSVP. The database stores only hashes; invitation resend and ticket redisplay deliberately rotate credentials. Private links should be shared only with the intended party. Public endpoints return projections, never the aggregate or a guest directory.

Authenticated and guest browser mutations use session CSRF tokens and same-origin checks. OAuth callback state replaces browser CSRF for that callback; signed provider webhooks use raw-body signature verification. Configure HTTPS and secure PHP session cookies (`HttpOnly`, `Secure`, `SameSite=Lax`) in production; this app does not weaken CORS or global auth to enable tests.

## Email queue

Greeting and invitation email use the shared `plugins/notifications/notifications.php` facade and DAVVAG Notifications backend. Configure **Notifications → Setup** once; new email jobs use those private keys automatically. The Notifications HTTP cron endpoint can relay source outbox jobs and perform email dispatch in one scheduled GET, without CLI email tasks. Alternatively the Events CLI worker relays and the Notifications CLI worker dispatches. Events email never submits SMTP directly and is independent of the legacy Notify rollout gate. Existing jobs encrypted with an old Events key still need that original key to be read. `DAVVAG_EVENTS_KEY_FILE` remains supported for pre-migration snapshots and existing Google Drive credentials; it is not required for new email. See the framework `docs/16-service-email-queue.md` for the reusable service contract.

## Google Drive setup

Sign in as a system administrator, open **Admin settings**, and save the Google OAuth web client ID and secret. The page displays the exact authorized redirect URI to register in Google Cloud. Saved settings take precedence over the following optional server environment defaults:

```text
DAVVAG_EVENTS_GOOGLE_CLIENT_ID=YOUR_WEB_CLIENT_ID
DAVVAG_EVENTS_GOOGLE_CLIENT_SECRET=YOUR_WEB_CLIENT_SECRET
DAVVAG_EVENTS_GOOGLE_REDIRECT_URI=https://YOUR_HOST/YOUR_BASE/components/davvag-events/oauth/service/Callback
DAVVAG_EVENTS_KEY_FILE=ABSOLUTE_PRIVATE_KEY_FILE
DAVVAG_EVENTS_STAGING_DIR=ABSOLUTE_PRIVATE_STAGING_DIRECTORY
```

The key file must contain a base64-encoded random 32 byte key. Keep it outside the web root, framework media directories, repository, and database; back it up separately. Staging must be writable and outside both the web root and `MEDIA_FOLDER`. Set filesystem ACLs for only the PHP/worker service accounts. Apache and the scheduled worker must use the same key and staging directory. Restart Apache after changing its environment.

Enable the Drive API and configure a confidential web application, consent screen, test users/publishing, and the exact redirect URI. The app requests `drive.file` with offline access; it creates its own `Events/{Event_Name}_{Date}/Guest_Uploads` resources and retains folder IDs. Arbitrary Drive browsing is intentionally unavailable. See [Google OAuth](https://developers.google.com/identity/protocols/oauth2/web-server), [Drive scopes](https://developers.google.com/workspace/drive/api/guides/api-specific-auth), and [resumable uploads](https://developers.google.com/workspace/drive/api/guides/manage-uploads).

Connect as the event owner under Media, enable media collection in invitation settings, save, and publish. Guests upload through their personal invitation without a Google login. The host must remain connected. The app detects JPEG, PNG, WebP, MP4, and MOV server-side; unsupported HEIC/HEVC must be converted before upload. Configure PHP `upload_max_filesize`, `post_max_size` (including multipart overhead), web-server limits, and disk space consistently with the per-event limit. `DAVVAG_EVENTS_SCAN_HOOK` may point to a protected PHP file returning a callable `(path, mime): bool`; scan failures reject ingress. The entire file is staged on disk and hashed; Drive transfer streams bounded chunks rather than buffering whole videos.

Files remain private in the host's Drive. The app never grants public folder permissions or exposes tokens, upload sessions, or other guests' uploads. Progress/cancel/retry during browser ingress is implemented; browser-to-server uploads restart a failed file, while server-to-Drive transfer resumes by range. The queue stores a reserved Drive file ID and reconciles it after ambiguous success.

## Ticketing and payments

Free tickets use the same persisted order and server issuance path. Paid actions remain disabled until these settings exist:

```text
DAVVAG_EVENTS_STRIPE_KEY=YOUR_STRIPE_SECRET_KEY
DAVVAG_EVENTS_STRIPE_WEBHOOK_SECRET=YOUR_ENDPOINT_SIGNING_SECRET
DAVVAG_EVENTS_STRIPE_ACCOUNT=YOUR_EXPECTED_MERCHANT_ACCOUNT_ID
DAVVAG_EVENTS_STRIPE_ELIGIBILITY_CONFIRMED=yes
```

Before setting the eligibility flag, verify the actual merchant's country and each enabled currency against [Stripe availability](https://stripe.com/global) and your merchant account. No country/currency is inferred from the developer's locale. Configure ticket prices as integer minor units. The app uses Stripe hosted Checkout; card details never enter DAVVAG. Razorpay is not implemented in this release.

Webhook URL: `https://YOUR_HOST/YOUR_BASE/components/davvag-events/webhook/service/Stripe`. Subscribe to `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `checkout.session.expired`, and `charge.refunded`. Preserve the raw body. Accepted event IDs and fulfillment jobs persist atomically before acknowledgement. The worker retrieves Checkout, matches tenant/event/order, amount/currency, merchant, and paid status before issuance. Browser redirects never mark an order paid. See [Stripe fulfillment](https://docs.stripe.com/checkout/fulfillment.md?ui=full-page) and [webhooks](https://docs.stripe.com/webhooks).

Holds last 35 minutes. Expired allocations release stock; late payment is fulfilled only when capacity is still available, otherwise a refund is queued. Host refunds revoke admissions immediately and leave an explicit `refund_pending` state until the worker verifies provider success. Admission display rotates previous codes; use the latest display. Opening an admission URL does not check in. Staff can scan on supported HTTPS browsers or use manual codes and reasoned overrides; no offline admission guarantee is made.

## Email and sharing

Uses existing `plugins/notify`/PHPMailer and protected tenant `global/config/emailsmtp.conf`. The installer adds `global/templetes/email/davvag-events-invitation.tmp` only when missing. Invitation email requires recorded party consent. Queue invitations/reminders through `QueueInvitation` with a stable operation key and optional UTC `runAt`. The UI sends immediately to the durable queue; scheduled reminder times are available through the API.

SMTP has no universal delivery idempotency key. A worker crash during email delivery marks the job `uncertain`; it does not automatically resend a possibly delivered message. Review and explicitly rotate/resend from Guests. No real emails were sent during verification. WhatsApp uses deliberate sharing links only; no automated WhatsApp provider is configured.

## Limits, retention, and deletion

- Up to 1,000 attendees, 500 invitation parties, 100 tables/rows, and 500 greetings per event. The event aggregate is bounded to 900,000 encoded bytes to remain within the SOSS raw-parameter firewall. Long-lived/high-volume deployments need a reviewed normalized storage migration before exceeding this limit.
- Server staging expires after 24 hours, or is removed on the next cleanup worker pass following upload success/cancellation. Expired files become cancelled and must be uploaded again. A stopped worker postpones cleanup; monitor disk usage and the queue.
- Failed provider jobs back off with a maximum of six attempts and expose sanitized reasons. Restarting a worker resumes leases and reconciles Drive IDs. Long transfers never run from page polling.
- Cancellation/archival revokes guest actions and admissions immediately. Hosts retain authorized export/audit access.
- Deletion requires an archived event and exact title confirmation; private records are removed and a minimal audit tombstone remains. Host Drive files are retained by default; remove unwanted app-created files in the host's Drive. The application does not delete unrelated Drive content.

## Application theme (1.3.2)

App controls consume the dock `--cms-*` colors and font through variables scoped to `.de-app`, with light fallback values for other docks. Cards, forms, tables, template-library controls, seating plans, dialogs, status messages, focus, disabled states, and print output use the appropriate palette. Component-only entry points ensure the versioned shared stylesheet is loaded.

Saved invitation documents retain their authored colors and font; invitation form controls use the authored foreground/background pair. Seat section and guest-group colors retain their saved values, with themed seat-label outlines for readability. QR codes keep their white backing. Theme switches update the app through CSS without writing browser preferences or saved event designs.

## Verification and release

```powershell
& C:\xampp\php\php.exe -d xdebug.mode=off packages/davvag-events/app/tests/run.php
& C:\xampp\php\php.exe -d xdebug.mode=off packages/davvag-events/app/tests/http.php
python packages/davvag-events/app/tests/validate.py
node packages/davvag-events/app/tests/vue-template.cjs
```

`tests/seed.php` creates representative five-occasion fixtures (duplicate names, plus-one, declined guest, full table, pending greeting, failed upload, issued/used/refunded admissions) in a dedicated test database. It prints a scoped cleanup command and never returns bearer links. It does not seed the normal tenant database.

`run.php` creates and removes its own narrowly named test database; it needs local test DB creation rights. `http.php` uses scoped fictional event/profile/session fixtures against the local runtime and removes them in `finally`. Provider doubles are callable only in isolated CLI tests; production cannot activate them. Tests never send email, connect an actual Drive, or charge/refund real money.

Before production: test at 360 px, tablet, and desktop widths in both docks; complete keyboard/accessibility checks; connect a test host Drive; run Stripe test-mode delayed/refund/out-of-order webhook journeys; verify scheduled-worker environment and restart behavior; verify upload ACLs and retention on the deployment host. Browser QA was blocked by the unavailable browser access host in this session.

Rollback: disable the app in the tenant/group registries, stop its worker, and remove its `usergroup_permission` entries scoped to appCode `davvag-events`. Keep backups of the event tables, encrypted connection records, private key, and staging until rollback is confirmed. Do not drop event tables, the encryption key, or host Drive files as part of a code rollback. The earlier component resource guard was reverted at the project owner's request; ongoing fixes are confined to the tenant app directory.

See [architecture and schema](docs/architecture.md), [API](docs/api.md), and [verification/progress](docs/verification.md).

The 1.1.0 editor collects event details with date/time pickers before template and colour selection. Administrators can create reusable animated HTML/CSS cards from the design step. See [invitation editor and template guide](docs/invitation-templates.md).

Service handlers are organized in their respective `services/*/service.php` files. `lib/bootstrap.php` contains only shared-helper loading; see [architecture](docs/architecture.md#service-file-organization-111).

Version 1.2.0 adds seating popups, numbered tables in four shapes, numbered rows, room sections and guest grouping. See the [seating guide](docs/seating.md). Refresh the app with Ctrl+F5 after updating.

Version 1.2.1 fixes the seating viewport with full-width content fitting, a taller map, Fit plan and Expand controls. Use Ctrl+F5 to refresh cached components.


Owner/privacy checks from the framework root:

```powershell
& C:\xampp\php\php.exe -d xdebug.mode=off davvag-core/localhost/apps/davvag-events/tests/ownership_templates_test.php
node --test davvag-core/localhost/apps/davvag-events/tests/workspace-privacy.test.cjs
```

The DOM test requires the `jsdom` dependency declared in `tests/package.json`. Run the narrow `bin/install-template-designer.php` installer after deployment so `web_user` has SaveTemplate, TemplateWallet, and UnlockTemplate method grants; the service enforces creator ownership and private-copy restrictions independently of framework grants. No event, template-library, schema, or credit records are migrated by this code update.

## Event, Greeting and host access (1.9.0)

See [occasion and feature access](docs/occasion-access.md) for the new workflows, protected host-tier source, credit recovery, endpoint mapping and compatibility policy. See [observed verification](docs/verification-1.9.md) for exact commands, passing checks and the source-download deployment blocker. New fields and entitlements are additive; no schema migration or second wallet is introduced.


Private invitation links now remain the same when opened again, emailed or resent. See [stable personal invitation links](docs/invitation-templates.md#stable-personal-invitation-links). Revoke links explicitly when access should end.


At `#/app/davvag-events/`, signed-out visitors see a welcome page describing events, greetings, invitations, guests, seating, tickets, check-in, memories and reports. **Create an account** opens the existing User App registration form directly. **Sign in** returns to the Events dashboard after authentication. Signed-in profiles see their own existing dashboard; public invitation links do not require registration. Deploy the accompanying User App login-form update and its descriptors with Events.
