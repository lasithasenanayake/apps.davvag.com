# Operations and rollout

## Verified deployment paths

Framework: `C:\xampp\htdocs\davvag-core`.

Tenant alias: `C:\xampp\htdocs\davvag-core\davvag-core\localhost`.

The alias resolves to a separate checkout at `C:\xampp\htdocs\apps.davvag.com`. Shared PHP changes belong to the framework checkout; app, schema, registration, and tenant plugin changes belong to the tenant checkout. Existing Events working-tree changes were used as the input to the integration, not replaced with repository HEAD. Startup app registrations are unchanged.

The current root configuration loads the global Notify plugin. The tenant Notify shim supports explicit local imports as well. Deploy the engine and tenant integration together and restart PHP/Apache and long-lived workers, particularly when OPcache timestamp validation is disabled.

## Environment and installation

Use PHP 8.2 or newer with mysqli, mbstring, OpenSSL, DOM, and cURL. Development validation used PHP 8.5.13 and the actual MySQL/InnoDB adapter. The app-local Composer lock contains libphonenumber, Twilio SDK, locale data, and a polyfill. Run `composer install --no-dev --no-scripts --no-plugins` in this app on a fresh deployment. The framework PHPMailer dependency is not upgraded by this app.

### Set up keys in the application (recommended)

1. Install the route permissions with `php bin/install.php --permissions-only` from the selected app, using the framework root as the working directory.
2. Sign in as a sysadmin, open **DAVVAG Notifications → Setup**, and review the suggested private folder. Use durable storage outside the website, application, and tenant folders.
3. Click **Generate private key files**. If environment keys already exist, click **Use existing keys in web setup** to adopt them and retain encrypted data.
4. Enter the public HTTPS website address, including its deployment path, and the approved SMTP hostnames. Save setup. Missing default templates are installed automatically when setup is ready; the separate button safely retries this step.
5. Configure providers and reviewed sender details in Providers, then follow the rollout sequence below.

Key generation also works before entering the public URL. The console and CLI worker discover the saved files and hosting settings automatically for the same tenant. You do not need key-path or public-URL environment variables with managed setup. Selecting a tenant and locating the framework for CLI execution still follow the existing `DAVVAG_NOTIFICATION_HOST` and optional `DAVVAG_NOTIFICATION_FRAMEWORK_ROOT` settings.

PHP must be able to write to this tenant's `global/config` folder and the selected private folder. The application creates its own tenant-specific subfolder. If hosting permissions prevent private writes, the hosting provider must grant that account access or create a writable private directory once. On Windows restrict inherited ACLs to the hosting/worker service accounts and designated operators. On Linux use owner-only access and run PHP/CLI under the intended service account; group/world-writable private directories are rejected. The application cannot grant itself operating-system privileges.

Only the folder reference and key fingerprints are saved in `global/config/notification-runtime.json`; secret key bytes remain in the private directory. The browser never receives the key values. Back up the **entire private directory**, including `keyring.json` and all retained keys, in encrypted, access-controlled storage alongside the corresponding database backup. Keep backups outside public folders and repositories.

Use HTTPS for administration. HTTP key setup is permitted only through localhost from the same machine. Behind a TLS proxy, configure the trusted web server to supply the correct HTTPS request context; arbitrary forwarded headers are not trusted. The public recipient URL always requires HTTPS and is saved separately from the administration origin. Existing personal links created under another host are held rather than silently rewritten.

### Move to another server

Copy the database and the complete private directory to private durable storage on the new server. Open Setup, enter the copied private folder and new trusted public address, then click **Use an existing private key folder**. The app validates the tenant, key files, existing encrypted data, and known identity fingerprint before saving the new location. Restore preserves the identity key used for suppression and idempotency. Never generate replacement keys for an existing encrypted database. Keep the configured tenant identity consistent during a move.

### Existing environment-based installations

Environment setup remains supported until you explicitly adopt managed setup. Existing variables include `DAVVAG_NOTIFICATION_KEY_FILE`, `DAVVAG_NOTIFICATION_IDENTITY_KEY_FILE`, `DAVVAG_NOTIFICATION_OLD_KEY_FILES` (semicolon-separated, at most five), `DAVVAG_NOTIFICATION_PUBLIC_URL`, `DAVVAG_NOTIFICATION_SMTP_HOSTS`, `DAVVAG_NOTIFICATION_LINK_HOSTS`, and `DAVVAG_NOTIFICATION_META_VERSIONS`. Configure the same values for web and worker processes. The CLI `bin/create-key.php ABSOLUTE_PRIVATE_FILE` remains available and refuses overwrites. Generate independent encryption and identity keys for a fresh installation.

Managed setup takes precedence after adoption. Existing encryption, identity, and retained keys are copied into the private keyring without changing their values. Retain original files until backups and restoration are verified. Do not change the stable identity key.

Run from the framework root:

```powershell
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\bin\check.php
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\bin\install.php
```

`check.php` verifies effective paths, datastore/schema/index support, key configuration, trusted URL, and provider libraries without connecting to a provider. It does not prove DNS, account approval, sender ownership, callback reachability, or delivery. The installer installs explicit method permissions and safe Events/test templates idempotently. It does not install a scheduled task or change rollout. `install.php --permissions-only` installs routes before keys are provisioned, without creating provider settings or templates.

Configure web-server request/read timeouts and a 128 KiB webhook body ceiling (4 KiB on preference forms, 64 KiB on admin JSON). The app also bounds request reads before JSON/signature processing, including requests without Content-Length. Keep these route-specific so unrelated Events media/import limits are preserved.

All admin methods require sysadmin independently of group JSON. Public permissions cover only provider/preference methods. `davvag-events/events/Notifications` receives web_user permission but still checks source ownership. The old email-settings write/test endpoints return an authenticated retirement response; they cannot leak credentials, issue GET sends, call PHP mail(), or bypass the queue policy. Configuration directories and the new app directory deny direct static HTTP access; the framework component router serves declared resources.

## Configuration import and template review

Back up `emailsmtp.conf`, `globals.conf`, rollout JSON, and database/key material to a private location before migration. The importer does not overwrite these source files. Keep them for legacy rollback until it is safe to retire direct mail.

```powershell
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\bin\migrate.php smtp
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\bin\migrate.php smtp --apply
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\bin\migrate.php template auth-passwordresetcode security
C:\xampp\php\php.exe davvag-core\localhost\apps\davvag-notifcation\bin\migrate.php template auth-passwordresetcode security --apply
```

SMTP previews are masked. Imports encrypt SMTP and legacy globals, retain configured providers, and leave imported email disabled. Review host allowlisting, TLS, approved From, sender/domain evidence, and feedback before enabling. Blank browser secret fields retain values; `removeSecrets` is explicit removal and normally requires disabling the channel in the same save. Revision conflicts prevent lost updates.

In queue mode encrypted imported globals are the compatibility source; original files are not reread as a settings bypass. Trusted producer data takes precedence over imported globals, then only declared template variables are selected. Import globals before switching compatibility mode. Repeating an import retains existing configuration. For an already configured provider, use the independent `globals` import command if needed.

Legacy templates are parsed from the existing `global/templetes/email` spelling into draft versions without overwriting originals. Unsupported tags, unsafe resources, partial URL construction, undeclared variables, and malformed delimiters fail explicitly. Resolve those failures in a reviewed new template version; the importer does not silently rewrite authentication content. Publish reviewed versions through the console. No real recipient credentials belong in preview fixtures.

Known mappings requiring review:

| Callers | Templates / behavior |
| --- | --- |
| Framework phpauth | auth-login, auth-passwordresetcode, auth-registeruser, auth-passwordchanged; auth-passwordchanged-reset is referenced but its file is missing. |
| Admission apps ephraim and qib-reg-app | qib-admision; persist the boolean into emailstatus. In queue mode true means accepted for processing. |
| com_qti_students payment request | com_qti_payment_request; returns the boolean. |
| userapp and stelup_shop payment request | payment_request is referenced but its template file is missing. |
| Events | Uses the structured bridge instead of interpreting a compatibility boolean as sent. |
| Legacy email settings | Retired test_mail GET and hardcoded PHP mail() test paths; use the new verified-recipient POST test. |

Authentication mappings are restricted to the actual framework phpauth producer, priority 0, and a five-minute credential lifetime budget. Reset requests are throttled before rotating codes; superseded reset codes are rechecked at dispatch. Queue mode returns a neutral result for unknown/throttled reset recipients. Confirm existing passwordresets tables are InnoDB before enabling queued reset dispatch; transaction support must fail explicitly for old nontransactional tables. Review the legacy registration template's treatment of passwords before enabling it; this app does not invent replacement authentication content or change the underlying authentication protocol.

## Worker switch sequence

1. Pause dispatch; stop every old Events/email worker and every shared notification worker. Back up and deploy engine, app, schemas, and source bridge together. Restart Apache/PHP to invalidate stale code. Web producers can continue recording transactional source outbox intents.
2. Configure keys, trusted URL, provider setup, approved templates, recipient permission and the sender/profile blocklist. Run the check/installer and fake test suites. Keep dispatch paused.
3. Preview source import: `php bin/migrate.php events`. Running and uncertain source jobs are counted and left untouched. Old invitations without a secure contact/token snapshot require explicit owner review. Completed/sent records import only historical submission evidence, never a delivered claim or guessed recipient.
4. Preview and apply `php bin/migrate.php rollout eventsMode queue --apply`. This is an operator-only filesystem gate, independent of database availability. Events email now always uses the shared queue plugin; this Events gate remains for compatibility with older deployments. The shared worker is still paused. With old workers stopped, run `php bin/migrate.php events --apply`. Transfers are idempotent; existing personal links are not re-rotated by relay retries.
5. Use the HTTP cron endpoint for email relay/dispatch, or resume the newly deployed Events worker for its business jobs and email relay. It relays all invitation/greeting email through the framework SOSSNotifications plugin and never submits SMTP directly, independently of legacy Notify rollout. Confirm source jobs become relayed and carry shared durable IDs. No old binary/process may still run.
6. If also migrating legacy Notify callers, resolve/publish every needed mapping first, then preview/apply `php bin/migrate.php rollout mode queue --apply`. A database/enqueue failure now returns false without direct SMTP fallback.
7. Only after reviewed test evidence, enable the provider and resume shared dispatch, then install the operator's worker schedule. Test sends go only to configured verified recipients and consume quotas. No production test send or scheduler installation is performed by development tooling.

Completed legacy history imports are deterministic and repeatable. Exact historical acceptance time/contact may be unavailable; the console marks that limitation. Running/uncertain jobs are never imported for automatic replay. A source resend is a new linked operation with owner acknowledgement, reason, fresh policy checks, cooldown, and credential rotation. A shared uncertainty review never changes uncertainty into proof that resending is safe.

## HTTP cron for email

Use **Notifications ? Setup ? HTTP cron job for email** to generate a dedicated scheduler token and copy the endpoint URL. Schedule an authenticated GET once a minute. This single endpoint relays Events email and processes the shared email queue, replacing both CLI email tasks. See [the HTTP cron guide](http-cron.md) for the complete Service URL, hosted scheduler and curl examples, limits, and timeout requirements. Keep the Events CLI worker only for non-email work and keep a retention schedule as needed.

## Optional CLI scheduler syntax

`bin/worker.php` is the optional CLI worker for all notification channels. Supported options are `--limit=N` (1–1000, default 50) and `--max-seconds=N` (1–300, default 45). Unknown/invalid options fail. Exit 0 means the bounded run finished; exit 64 is argument misuse; exit 2 is setup/runtime failure. Structured logs contain IDs and safe codes, never recipient payloads or SMTP transcripts.

Windows Task Scheduler, created explicitly by the operator:

```text
Program: C:\xampp\php\php.exe
Arguments: C:\xampp\htdocs\davvag-core\davvag-core\localhost\apps\davvag-notifcation\bin\worker.php --limit=50 --max-seconds=45
Start in: C:\xampp\htdocs\davvag-core
Trigger: every minute
Environment: select the same tenant as Apache; managed setup supplies keys, trusted URL, and provider allowlists
```

Overlapping workers use the same durable claims and pacing counters. Configure a reasonable outer execution timeout, e.g. two minutes, and record failures. Do not use repeated forced termination as an uncertainty recovery policy.

Linux, after replacing paths and provisioning a private log directory:

```cron
* * * * * cd /srv/davvag && /usr/bin/php /srv/tenant/apps/davvag-notifcation/bin/worker.php --limit=50 --max-seconds=45 >> /var/log/davvag-private/notifications-worker.log 2>&1
17 3 * * * cd /srv/davvag && /usr/bin/php /srv/tenant/apps/davvag-notifcation/bin/retention.php 100 >> /var/log/davvag-private/notifications-retention.log 2>&1
```

Set log ownership to the service/operator accounts; keep logs outside every web root. Rotate daily, retain operational logs for 14 days, and alert on nonzero worker exits, no heartbeat for three minutes, increasing oldest-due lag, uncertainty, circuit opening, or elevated bounce/complaint rates. Logs do not substitute for durable attempt records.

## Retention, recovery, rotation, and rollback

`retention.php 100` is bounded per table/state batch. It expires held unsent work, redacts terminal snapshots/IP hashes after 30 days, removes terminal metadata after 180 days, redacts provider payloads after seven days, removes provider events after 30 days, removes attempts after 90 days, and retains action audit for one year. Expired counters and stale heartbeat records are removed. Suppressions/consent evidence persist to prevent recontact; clearing them requires explicit authorization and new consent where applicable. Archive required redacted evidence before its retention deadline. Uncertain work is not replayed when it is archived. Events retains ownership of its own source aggregate and source retention policy.

On failure, restart normally. Reclaim only pre-boundary claims; uncertain jobs require provider reconciliation using correlation IDs. A provider-deferred event means the provider is retrying, so do not submit again. Correct credential/configuration errors and review the circuit before enabling. Retry only a definite failed attempt under current policy. Use owner-authorized new logical sends for uncertain resends.

To rotate managed encryption keys, back up the private folder, then use **Setup → Rotate encryption key**. A new encryption file becomes active atomically; the identity key stays fixed and prior encryption keys are retained. Repeated requests do not rotate twice. Use **Update stored encryption (100 records)** repeatedly to migrate encrypted settings, templates, delivery snapshots, and provider events. Each batch is bounded, uses checked revisions, and skips deliveries actively processing; revisit those after processing finishes. `php bin/rotate-key.php 100` uses the same migration logic. Keep old keys until all stored ciphertext has migrated and every 90-day public token using them has expired. The UI retains at most five old keys and never prunes them automatically; retirement requires operator review.

For environment-only installations, pause/stop workers, freeze the original identity file, generate a new encryption key, update `DAVVAG_NOTIFICATION_KEY_FILE` and `DAVVAG_NOTIFICATION_OLD_KEY_FILES`, and restart every process consistently before migration. Adopting these keys in Setup avoids further manual environment changes.

For rollback, pause dispatch and stop workers first. Restore compatible code and source/config backups together. Reconcile/drain shared queued, processing, review, and uncertain work before switching a gate back to legacy; the command refuses a blind rollback with active work. Relayed source jobs remain relayed and must not be reset to queued. Never run an old direct sender alongside the new worker, and never replay imported legacy sent history. Restore original template/config files only from the private backup; secrets are not exported by the console.


## Private-key configuration errors in the console

`invalid_private_key_configuration` is a site setup error, not an organizer policy
failure. The console now opens Setup and identifies invalid JSON, an unreadable
configuration or a tenant mismatch without showing key material. A malformed
managed locator remains in recovery mode, so it does not look like a new site.

Restore the original private folder for this website using **Use an existing
private key folder**. If the website moved, select its current server path; if
configuration files are damaged, restore their complete backup with the original
keys. PHP must be able to read the folder. Do not replace the keys for encrypted
SMTP settings or queued messages. This recovery is once per site, not per user.
UTF-8 BOMs introduced by hosting editors are accepted, while tenant binding and
key file validation remain enforced.

Organizer exceptions use a single status choice; a record cannot be both verified
and revoked. Saving contradictory organizer flags through the API is rejected.


Emails now use the automatic send policy described in [email policy](email-policy.md). Organizer verification and individual email approvals are not deployment steps. After code deployment, the next unpaused worker/cron run rechecks old Events email review holds automatically. Existing sender bans, recipient opt-outs, source guards, provider settings and dispatch pacing remain effective.
