# DAVVAG Notifications

The app code is **davvag-notifcation**, including that spelling. It uses the existing DAVVAG services, SOSSData facade, tenant schemas, authentication, and Vue conventions. No separate application server or Redis service is required.

Installation leaves rollout in legacy mode, dispatch paused, and providers disabled. Configure keys, SMTP, callbacks, and worker scheduling before live use. Emails send automatically unless the sender or recipient is blocked; organizer verification and per-message approval are not required. Development and regression tests use fictional recipients and fake transports.

Open **DAVVAG Notifications → Setup** as a sysadmin to generate private key files, save the public HTTPS URL and approved SMTP hosts, rotate encryption keys, or restore a private folder after moving servers. Web and CLI processes for the same tenant discover this configuration automatically. PHP needs write access to a private folder outside the web root and to tenant `global/config`. See the operations guide for permissions and backups.

Use **Setup ? HTTP cron job for email** to generate a scheduler token and run an authenticated GET once a minute. It relays Events greetings/invitations and processes queued email without PHP CLI tasks. See [HTTP cron setup](docs/http-cron.md).

Use the **Email SMTP** tab for labeled server/port/TLS/login/sender fields, saved-password retention, approved test inboxes, queued test email, and refreshed SMTP submission results. See [SMTP setup and testing](docs/providers.md).

The console provides operational counts, masked history, attempts and event timelines, immutable template versions, sandboxed previews, masked provider configuration, suppression and consent controls, moderation, definite-failure retry, uncertainty review, verified-recipient tests, limits, and readiness notes. Events owners have an ownership-checked status panel in invitation, guest, and greeting views.

Email uses the framework's existing PHPMailer installation. SMS uses Twilio and libphonenumber country validation. WhatsApp uses approved Meta templates. Messenger uses page-scoped IDs and verified inbound interactions within a conservative 24-hour window. Non-email producers use the trusted PHP producer contract; there is no public send endpoint. Manual WhatsApp sharing remains a separate feature.

Queue state and delivery evidence are separate. SMTP acceptance does not establish recipient-server delivery, inbox placement, or human reading. Verified callbacks add evidence; complaints and bounces remain visible after earlier delivery. Opens and clicks are not implemented.

Read these guides before rollout:

- [Operations and migration](docs/operations.md)
- [Provider onboarding and sender readiness](docs/providers.md)
- [Architecture, API, permissions, and schemas](docs/architecture.md)
- [Abuse, consent, quotas, and privacy](docs/abuse-policy.md)
- [Verification and changed files](docs/verification.md)

From the framework root, using the installed PHP CLI:

```powershell
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\tests\run.php
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\tests\legacy.php
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\tests\key_setup.php
```

These tests create uniquely named test databases and temporary fixture tenants, and remove only those isolated resources. The CLI account must have permission to create and drop test databases. They do not invoke real SMTP, Twilio, or Meta delivery.

For DOM workflow tests, install the locked development dependency with `npm ci --ignore-scripts` in this app, then run `node tests/ui.test.cjs` from the framework root using its app-relative filename. Node 24 is used for the supplied jsdom lockfile. The harness listens only on `127.0.0.1:8127`, uses an isolated database, and never controls the user's browser.

Services should import `plugins/notifications/notifications.php` and call `SOSSNotifications::QueueEmail` using a trusted producer. See framework `docs/16-service-email-queue.md` for the complete contract, transaction wrapper, and Events integration. Run `tests/common_plugin.php` for the isolated common-plugin checks.


Use **Policy ? Email sending** to block or unblock an organizer/profile by ID, or use **History ? Inspect ? Manage sender / profile** to prefill the ID. See [email policy and sender blocks](docs/email-policy.md). Existing unsent Events emails in review are automatically rechecked by the next unpaused worker run, retaining their original IDs.
