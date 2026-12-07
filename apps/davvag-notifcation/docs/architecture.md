# Architecture and internal API

## Ownership and persistence

SOSSData is the sole production persistence facade. All application tables are `serviceOnly` and transactional. The MySQL adapter must provide real InnoDB transactions and `UpdateIf` affected-row counts. Unsupported adapters fail explicitly. No secondary production database connection is used.

The schema loader now supports validated `indexes` declarations, installs them before a transaction, and checks installed index definitions. A narrow string-column fix permits declared large encrypted snapshots to use MEDIUMTEXT rather than overflowing TEXT. These changes do not convert unrelated legacy tables to InnoDB.

| Namespace suffix | Records and indexes |
| --- | --- |
| deliveries | One request/delivery per channel and recipient. Deterministic primary key; due/state/priority/time, lease, owner/date, recipient/date, source/date, and provider-account/message indexes. |
| attempts | Immutable started/result/recovery events, grouped by attempt ID; delivery/time index. |
| provider_events | Verified, encrypted provider payloads; durable deduplication primary key; pending/time and delivery/time indexes. |
| templates | Immutable content versions, independent publication/disable state, declared placeholder schemas; template/channel/purpose/version index. |
| settings | Encrypted tenant configuration, provider secrets, imported globals, and CAS revision. |
| consents | Sender/profile blocklist decisions, recipient consent evidence/revocation, legacy organizer bans, and signed interaction history projections. |
| suppressions | Tenant-scoped recipient/channel/purpose blocks, HMAC recipient identity, reason, and revision. |
| counters | CAS quota, cooldown, backlog, policy gate, spend reservation, and provider circuit records. |
| moderation | Per-delivery review and owner/event suspensions. |
| audit | Immutable configuration/action evidence and redacted policy reasons. |
| heartbeats | Worker identity, last timestamp, state, and processed count. |

All table names begin `davvag_notification_`. Protected `state_counts`, `period_metrics`, and `provider_reputation` query schemas provide fixed SQL aggregates through `SOSSData::ExecuteRaw`; they accept bound values, never caller SQL. They are not generic transformers or browser CRUD namespaces.

The dashboard uses exact database counts. Rates describe the cohort of requests created within the last 24 hours that have provider acceptance evidence. Numerators count unique deliveries with bounce/complaint evidence, including late events. Imported legacy sent flags have no verified acceptance timestamp and are excluded from these rate denominators. A later complaint does not erase confirmed delivery evidence.

## Server producer contract

```php
require_once PLUGIN_PATH_LOCAL.'/notification/queue.php';

// Implement davvag_notification\TrustedProducer in trusted server code.
// Resolve the authenticated owner, actual recipient, consent evidence, category,
// template authorization, stable business operation, and expiry from source data.
$context = NotificationContext::fromProducer($serverOwnedProducer, [
    'reference' => $authorizedSourceReference
]);
$result = NotificationQueue::enqueue([
    'channel' => 'text',
    'scheduledAt' => $scheduledUtcEpoch
], $context);
```

The producer returns `sourceApp`, `owner`, `sourceReference`, `recipientReference`, `recipient`, `template`, `purpose`, `operation`, `variables`, `expiresAt`, `priority`, and a description of server-derived `consent`. Optional `sourceGuard` contains protected source-validation metadata. Priorities are 0 security, 1 transactional, and 2 invitation/greeting. A producer implementation must not pass a browser body through as context. PHP producer objects are server capabilities, not remotely supplied objects. Add source-specific dispatch guards when integrating revocable capabilities beyond Events or authentication.

Canonical channels are `email`, `text`, `whatsapp`, and `messenger`. Trusted inputs may use `sms` or `messager`; those normalize before identity and fingerprint checks. Phone contacts require E.164. Messenger requires a PSID and verified interaction bound to the configured page/account. The server location never determines a phone country.

The deterministic primary key scopes tenant, source, owner, source reference, operation, channel, and actual contact. The request fingerprint pins content and context and rejects changed payload reuse. A primary-key reservation and atomic quotas occur within one transaction. A result `{id,status}` is returned only after commit; expected states include queued, pending_review, blocked, and suppressed. Quota rejection commits neither content nor reservations. Random operation keys do not bypass recipient cooldowns.

Templates are pinned with their version, validated variables, rendered content, and recipient inside an AES-256-GCM envelope bound to tenant and key ID. Subject variables reject CR/LF; text and HTML contexts are distinct; URL attributes accept approved HTTPS URLs and are attribute-escaped. Expansion is tokenized and nonrecursive. Templates cannot evaluate PHP or expressions. Arbitrary HTML variables are not accepted. Published-version disablement is rechecked at dispatch. Publishing an older version disables newer versions, including their queued content; editing a draft never rewrites a queued snapshot.

## Worker and delivery boundary

1. Atomically claim a due indexed delivery using revision and a unique lease token.
2. Decrypt the pinned snapshot. Inside a fresh transaction, recheck policy and current source credentials. Events dispatch takes a CAS lock on its current aggregate revision, so concurrent source changes conflict rather than silently authorizing stale content.
3. Reserve persistent provider/channel/domain/owner/event/cost capacity. Commit the attempt start and submission boundary. No database transaction is held during provider I/O.
4. Invoke one adapter send. Network operations have bounded timeouts; SMTP additionally has a total protocol deadline. Commit a result only when revision and lease ownership still match.

Leases last 180 seconds. A transport is started only with at least 45 seconds of lease remaining; transport I/O is bounded to 25 seconds. Pre-boundary expired claims can be reclaimed. Post-boundary expired claims become uncertain, even when a crash happened before the process actually called the adapter: this conservative gap prevents duplicate submissions. A stable SMTP Message-ID is correlation, not exactly-once delivery.

Definite transient failures use exponential backoff with jitter, Retry-After, expiry, and five automatic attempts. HTTP 5xx and unclassified post-call failures remain ambiguous. Explicit provider rejection is permanent. Provider-deferred events are already submitted and are not requeued. There is no automatic provider/channel fallback. Five consecutive provider failures in a 15-minute window open a circuit; credentials errors open it immediately. Reputation circuits use configured acceptance samples and complaint/bounce thresholds. Operators must review before re-enabling a provider.

`--max-seconds` stops starting additional jobs after the elapsed budget. A job already in progress can finish its bounded transport and final database write; it is not asynchronously killed at the exact second. DNS and datastore availability also affect elapsed time. Set an outer scheduler execution timeout above the budget plus transport allowance, and never use forced termination as a retry signal.

## Events and legacy compatibility

Events retains its transactional business aggregate/outbox. Its save transaction also reserves notification outbox growth quotas in queue rollout mode. The Events worker relays only email and greeting_email jobs; Drive, payment, refund, and cleanup jobs remain in that worker. The notification worker owns provider submission after the bridge is enabled.

Relay IDs are stable source job IDs. A crash after shared enqueue and before source acknowledgement repeats that enqueue safely. Source claims explicitly marked as notification relays can be reclaimed without claiming an SMTP submission happened. Old running/uncertain source jobs are held for reconciliation. An Events owner status projection reads the shared queue only after normal Events ownership authorization. Tenant sysadmin status does not grant private event access, bearer links, message content, or event mutation capabilities.

New invitation payloads include contact/name/token hash and published revision. Greeting validation retains its contact/token checks and pins published revision for new jobs. Revocation, contact change, cancellation, republishing, or superseded credentials block pending dispatch. Old invitations missing these security snapshots require review instead of guessed import. Personal links use a configured trusted HTTPS public URL. A Host header is not link authority.

A repeated source operation returns the existing outbox intent without re-rotating its link. A new logical send after a previous send requires explicit owner acknowledgement and a reason, links the prior notification, reuses the active invitation URL, and still passes quotas. Uncertainty review records a decision while preserving the original uncertain state and evidence. Admins cannot use a shared-console resend action to bypass Events ownership.

`Notify::sendEmailMessage($name,$email,$template,$data,$debug=0)` still returns a boolean. In legacy mode, true is the existing synchronous SMTP result. In queue mode, true means durably accepted as queued or under review, not sent or delivered. False never triggers direct SMTP fallback. Debug arguments produce no browser output. The tenant Notify file delegates to the single framework class; the previous second Send call is removed. The worker calls adapters, never Notify.

## Access and endpoints

Services are under `/components/davvag-notifcation/{admin|webhook|public}/service/{Operation}`. Admin methods authenticate and require sysadmin inside each handler. Mutations require POST, bounded JSON, session CSRF, exact configured Origin, same-origin checks, and no-store responses. GET methods only read data. Operational detail is redacted even for admins. CSV contains masked metadata and neutralizes formula prefixes.

Anonymous permissions are installed only for signed provider webhook operations, Meta verification, and the preference confirmation route. They grant no generic enqueue, worker, settings, template, or history access. Human preference GET renders a confirmation form without mutation. Human POST uses session CSRF and Origin; RFC 8058 one-click unsubscribe is a signed opaque-token POST with idempotent effects and no login/CSRF requirement. Abuse reporting blocks all purposes for that channel/contact; unsubscribe is purpose-scoped.

Provider events are verified against raw bodies/account configuration before persistence. Raw bodies never appear in admin JSON. Early unknown correlations remain durable pending records for reconciliation. Account/channel/message and tenant bindings prevent cross-tenant status updates. SNS certificate URLs and supplied subscription URLs are never fetched from webhook bodies. The optional operator subscription command constructs its fixed AWS endpoint from configured topic identity.
