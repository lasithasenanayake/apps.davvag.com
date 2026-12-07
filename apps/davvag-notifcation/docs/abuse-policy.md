# Abuse, consent, quotas, and privacy

## Policy at enqueue and submission

Authorization, CSRF, and possession of an event link do not establish recipient consent. Events external sends require an authenticated source owner and administrator-recorded organizer verification. An organizer's `emailConsent` checkbox is recorded as an assertion. It does not become recipient-verified opt-in. Unverified organizers/recipients and risky message links enter review; approval does not bypass organizer verification, quotas, suppression, expiry, or dispatch guards.

Recipient consent records identify channel, purpose, scope, source/evidence reference, time, verification, and revocation. Audit records preserve changes. Signed Meta interactions establish conversation evidence, not blanket marketing permission. Browser clients cannot create their own authoritative priority, category, identity, consent, provider account, or sender address. Only sysadmin policy actions or verified provider events change protected evidence. Public routes only unsubscribe/report or verify provider events.

No generic anonymous or authenticated browser send/enqueue route exists. Public event pages and CSV uploads do not grant marketing permission. CSV/contact import remains bounded by Events; each actual email intent also reserves source outbox quotas before commit. New/untrusted organizers cannot use random event IDs, operation IDs, content punctuation, or template versions to evade tenant-recipient limits. Verification and password-reset producers have their own bounded policy.

## Initial configurable limits

These are product defaults, not provider limits:

| Dimension | Default |
| --- | --- |
| Organizer | 10 source intents/minute, 100/day |
| Event | 200/day |
| Recipient/channel identity | 3/day across organizers and events |
| Same recipient/purpose | One per sliding 15 minutes; explicit resend still observes cooldown |
| Tenant ordinary traffic | 1,000/day |
| Owner pending capacity | 500 |
| Provider | 30 submissions/minute |
| Channel | 30 submissions/minute |
| Recipient domain | 10 submissions/minute |
| Owner/event dispatch pacing | 5/10 per minute |
| Paid-channel budget | Zero until explicitly configured |
| Security requests | Separate bounded recipient, source-IP, and tenant request limits; five-minute credential budget |

Additional source-IP, source outbox, recipient-purpose, backlog, provider-account, and spend counters are persisted. A cron batch size is not treated as a rate limiter. CAS reservations participate in the same transaction as durable intent, so simultaneous requests cannot exceed a hard cap. Quota rejection rolls back new queue rows and reservations. Pre-submission policy and capacity are checked again atomically across workers.

Provider/channel/domain caps reserve headroom for security and transactional traffic; invitations cannot consume all of it. Finite owner/event pacing prevents one organizer from consuming the entire dispatch capacity. Security identities and priorities are derived from trusted producers, not a browser category flag. Authentication notices are short-lived, and queued reset credentials are checked for supersession.

Email contact validation preserves the supplied local part for delivery and lowercases the domain. Abuse/consent/suppression matching conservatively case-folds the full validated address so local-part case changes cannot evade protections. It does not remove dots, plus suffixes, or apply provider-specific Gmail rules. This conservative protection can group rare case-sensitive mailboxes; it never silently changes the actual delivery address. Phone and Messenger identities remain channel-specific because consent/use-case scope differs. No automatic channel fallback is implemented.

Only the server's direct `REMOTE_ADDR` is used, with a day-salted HMAC; arbitrary forwarded headers are ignored. Behind a proxy, configure the web server's trusted-proxy handling explicitly. Without that, shared proxy IPs may conservatively share producer limits. Raw source IPs are not retained in queue counter keys or logs.

Every paid-channel submission reserves the configured worst-case per-message/per-segment estimate in the common tenant budget unit. Ambiguous outcomes keep the reservation. Do not configure unrealistically low unit estimates to simulate a billing guarantee. Use provider geographic restrictions and account-level spend controls as well. Destination countries are parsed from E.164 using libphonenumber without a guessed default country.

## Suppression, moderation, and emergency response

Hard bounces, complaints, STOP/opt-out, signed abuse reports, and manual suppression block relevant future sends tenant-wide for that channel/contact. Purpose unsubscribe is scoped explicitly; abuse/complaint blocks all purposes. Pending work is swept to suppressed and always rechecked before submission. Suppression does not trigger another account, sender, provider, or channel. A block is not evidence that an alternate route is permitted.

Moderators can approve/reject held notifications with an audit reason. Admins can suspend an owner/event, disable a channel, or pause all dispatch. The source owner sees safe shared queue/outcome/reason codes without needing the admin app. The admin console exposes masked operational metadata; it does not grant private Events aggregate/content/link access.

Clearing a suppression requires a recorded reason and new verified re-consent later than the suppression. Scope `all` requires new evidence at scope `all`; it is not cleared incidentally by a narrower record. No automatic suppression recovery is performed. Circuits open for invalid credentials, repeated provider failures, or configured reputation thresholds. Review the cause and evidence before resuming.

For an abuse incident, pause dispatch first, suspend the source owner/event if appropriate, preserve redacted audit and provider correlations, and review recipient protections and provider feedback. Do not erase an uncertain flag to make a resend eligible. Any additional owner-authorized send has a new linked logical ID, a reason, renewed checks, and retained original evidence.

## Public preferences and data retention

Tokens are opaque authenticated/encrypted envelopes with tenant binding and expiry. They disclose no contact list, personal invitation credential, or source owner content. GET confirmation pages do not mutate state when scanners visit. Human confirmations require session CSRF and same Origin. One-click unsubscribe accepts only the standards-defined POST form with a signed unsubscribe token; effects are idempotent. Replays do not create a new logical suppression action every time.

Template previews use fictional variables, escaped content, sandboxed opaque-origin iframes, and restrictive CSP. URLs are HTTPS and domain-approved. There are no open pixels or click tracking by default. Provider bodies and content snapshots are encrypted; logs contain safe codes and IDs, not payloads. CSV exports are masked and protect spreadsheet formula prefixes.

Run the bounded retention tooling and keep operational logs private. Sensitive snapshots have shorter retention than operational metadata. Suppression records use stable keyed identities and persist so archival cannot silently authorize recontact. Preserve the identity key during encryption-key rotation. See the operations guide for exact retention periods and backup/recovery steps.


## Approved Events notifications returning to review

Message approval and organizer verification are separate records. A policy export
with approved moderation rows and an empty `consents` list has no verified
organizer; the worker must continue holding those messages.

In History, open the held notification and choose **Review organizer verification**.
The Policy tab fills its owner profile ID. Record reviewed organizer evidence,
check **Organizer identity and sending evidence verified**, leave **revoked**
unchecked, and apply the audited action. Return to the same notification and
choose **Recheck approved notification**. This queues the existing delivery for
the next worker run; it does not create another email or reset quotas.

Approval now remains `pending_review` with `organizer_verification_required`
until that prerequisite is met, rather than briefly reporting `queued` and
returning to review at dispatch. The detail response exposes policy flags only;
private content, recipient contacts and invitation links remain protected.
Existing approvals stored as `"1"` remain valid. Suppression, source/token checks,
organizer revocation, expiry and dispatch quotas still apply.
