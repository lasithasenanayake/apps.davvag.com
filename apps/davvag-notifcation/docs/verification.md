# Verification and change summary

Prepared 2026-12-05. Development uses the exact app code `davvag-notifcation`.

## Verified with isolated fixtures

The PHP integration suite uses the actual SOSSData/MySQL/InnoDB adapter and randomly named test databases. It creates temporary fixture tenants/keys and checks physical secondary indexes. Fake adapters and a fake PHPMailer subclass replace provider submission. No real notifications are sent.

The latest PHP integration run verifies **103 checks** covering deterministic reservation and changed-payload rejection, simultaneous enqueue, two worker processes racing, stale revisions, lease recovery before/after submission, one send per attempt, transient/permanent/ambiguous outcomes, Retry-After, capped backoff, finite attempts, expiry, late suppression, source outbox quota rollback, durable Events relay retry, no source-worker transport I/O, invitation/greeting token and contact revocation, event cancellation, owner-only projections, historical import without delivery claims, explicit resend acknowledgement/linking, template injection/CRLF/URL/path/placeholder cases, actual phone parsing and SMS segmentation, adapter request contracts, SDK/HMAC/RSA callback fixtures, replay/early correlation, late complaints, masked settings, serviceOnly access, CSRF/Origin, worker flags, database aggregates, bounded request reads, retention, SNS subscription validation, and encryption-key rotation preserving identity hashes.

The separate fake-PHPMailer compatibility suite verifies **6 checks**: one legacy send call, tenant shim without duplicate sends, preserved boolean acceptance in queue mode, no SMTP fallback on enqueue failure, restricted security producer use, and malformed rollout fail-closed behavior.

The actual Vue console/PHP admin services pass **38 isolated DOM/UI workflows** using jsdom and a loopback-only fixture server: dashboard/session, masked server-filtered history, detail timeline, moderation, cancellation, safe sandbox preview, immutable template save/publication, masked secret saves/blank retention, suppression, verified-recipient queued test, operations readiness notes, CSRF rejection, uncertainty review without replay, and absence of DOM runtime errors. The additional Setup workflows adopt existing keys, save hosting settings, rotate encryption with stable identity, and migrate stored records. This test does not control a user browser.

The separate web key setup suite passes **35 checks**, including generation without environment variables, authorization/CSRF/HTTPS enforcement, private-path validation, operation idempotency, stale and concurrent edits, retained-key capacity, stable suppression/token identities, bounded re-encryption excluding active claims, CLI auto-discovery, copied-folder restore, lost locator recovery, and Setup accessibility after hosting paths change. All keys and databases are isolated fixtures.

Commands from the framework root:

```powershell
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\tests\run.php
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\tests\legacy.php
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\tests\key_setup.php
node davvag-core\localhost\apps\davvag-notifcation\tests\ui.test.cjs
```

Install app Composer dependencies and the locked npm development dependency first on a fresh checkout. Test database names and cleanup paths are validated before removal. No production tenant records or secrets are used as fixtures. Provider SDK dependencies are app-local; framework PHPMailer remains pinned by its existing lockfile.

## Changed areas

| Area | Change |
| --- | --- |
| New app | App descriptors, console, admin/public/webhook services, queue, policy, encrypted settings, templates, adapters, worker, event normalization, maintenance, tests, masked configuration, and docs. |
| Tenant schemas | Protected transactional delivery, attempt, provider event, versioned template, settings, consent, suppression, counter, moderation, audit, heartbeat tables; indexed due/history records and protected aggregate queries. |
| Tenant registration | Adds this app to tenant.json and sysadmin.json; startup apps and unrelated registrations retained. |
| Tenant plugins | One Notify shim; trusted notification queue entry point. |
| Events | Transactional outbox reservations, email/greeting relay, secure invitation contact/token/revision snapshots, explicit resend evidence, current-source dispatch guards, trusted link base, authorized status endpoint/panels. Existing non-email worker jobs retained. |
| Legacy email settings | Retires credential-returning and direct GET/PHP-mail tests in favor of authenticated masked new settings and queued POST tests. |
| Framework Notify/auth | Deterministic PHPMailer autoload; optional debug compatibility; tenant-scoped queue mode and no fallback; pre-rotation reset producer throttling. |
| Framework request handling | Optional bounded request-body reads used by notification admin/webhook services. Existing callers retain the prior default. |
| Framework datastore | Validated schema secondary indexes and declared large-string capacity support, tested through the real adapter. |
| Operations | Idempotent permissions/default-template installer, masked SMTP/globals/template imports, source migration/rollout tooling, key generation/rotation, SNS confirmation, readiness checks, retention, scheduler and rollback guide. |

Existing tenant Events changes were preserved and extended. The framework and tenant are separate Git checkouts through the localhost symlink; review both working trees.

## Unverified live prerequisites and limits

Live SMTP, Twilio, Meta, and SES/SNS delivery were **not** exercised. Credentials, provider onboarding/approval, actual supported Meta version selection, sender/DNS verification, public callback reachability, verified test-recipient delivery, production concurrency/load characteristics, and scheduler installation remain operator tasks. Plain SMTP has no delivery/read evidence. Read watermarks without message-level correlation are kept as signals, not invented per-message reads.

A visual check in a user browser was not completed: the dedicated browser connection was unavailable, and automatic approval review rejected selecting an unrelated Chrome cPanel window because it could expose private account content. The safe alternative was the isolated DOM workflow suite above. No existing browser session was accessed.

The test suites exercise the stated fixtures and contracts, not every possible provider failure, existing tenant workflow, browser layout, or deployment-specific permission/proxy configuration. Review any strict legacy-template import failures and the known missing auth/payment template mappings before compatibility rollout. The supplied live setup guide is not proof that DNS, sender authentication, provider approval, delivery, inbox placement, or reading has occurred.

## Shared email plugin

The framework plugin `plugins/notifications/notifications.php` exposes `SOSSNotifications::QueueEmail` for trusted server producers, an atomic source/queue transaction wrapper, and shared-key outbox sealing. Events invitations and greetings always relay through it. `tests/common_plugin.php` covers queue idempotency, encrypted payloads, joined transactions, rollback after caught failures, purpose isolation, retained-key rotation, actual QueueGreeting service authorization/CSRF, source revocation, invitation/greeting relay, and reading pre-migration snapshots. These checks use isolated fixtures and no provider transport.

## HTTP email cron

The protected cron service and web token controls are covered by `tests/cron.php`. Isolated checks exercise sysadmin/CSRF provisioning, hash-only secret storage, HTTPS/local checks, machine authentication, bounded GET queries/options, overlap/stale-lease protection, fake email dispatch, non-email exclusion, Events relay without CLI, moderation, token rotation and disable. The console suite also exercises the actual loopback HTTP cron route with token generation, rejection, paused execution, replacement and disable. No real provider is contacted.

Cron Run now accepts GET with `cronKey`, `limit`, and `maxSeconds` query parameters. The console shows the complete authenticated Service URL on generation. GET query authentication, rejection of conflicting credentials and POST requests, URL token rotation/disable, and the displayed URL are included in isolated service/HTTP workflows.

## SMTP settings and test service controls

The console suite covers labeled SMTP inputs, secure-port selection, encrypted provider save/password clearing, explicit approval of test inboxes, rejection of unapproved test recipients, durable queued test status, and refreshed submission evidence after the fake worker runs. It also verifies settings remain saveable after key re-encryption refreshes their revisions. No real SMTP connection or recipient delivery is performed by the suite.


## Automatic email and sender blocklist verification

118 MySQL/integration/provider checks passed with fake transports, including 100 new profiles without policy records, sender blocking after worker claim, block/unblock for Events and generic email producers, legacy ban compatibility, recipient revocation preservation, automatic recovery of old review holds by the worker, and exclusion of uncertain sends. The console passed 42 HTTP/DOM workflows, including block/unblock without JSON, SMTP configuration, cron authentication and encryption rotation. Three key-error/status workflows also passed. No live email transport was invoked.
