# Architecture and schema reference

## Storage boundary

Every application read/write uses SOSSData. Tenant JSON schemas are the source of table definitions; the app does not create tables, execute SQL migrations, or call stored procedures. `SOSSData::Transaction()` and `UpdateIf()` provide the transaction and revision checks through the configured `phpmysql` adapter. Direct MySQL in tests is limited to isolated database lifecycle, assertions and fault injection; the CLI storage checker uses SOSSData to initialize and verify schemas.

`davvag_events_events` contains one versioned JSON aggregate per event. The aggregate holds `draft`, immutable-on-edit `published`, `members`, `groups`, `parties`, `guests`, `tokens`, `tables` (with stable seats), `assignments`, `greetings`, `media`, `ticketTypes`, `orders` (with attendee lines), `tickets`, `checkins`, `jobs`, `providerEvents`, `operations`, and `audit`. These consolidate the brief's logical namespaces to keep one atomic boundary on the installed adapter. Templates are versioned allowlisted PHP data copied into each draft/snapshot; an application update cannot replace a saved invitation.

The aggregate is bounded to 900,000 encoded bytes and 1,000 attendees. IDs are random 128 bit hex strings; bearer credentials are independent 256 bit random values. Instants use ISO UTC strings; invitation timezone is retained as an IANA name. Ticket currencies are explicitly configured ISO codes with integer minor-unit prices.

Other protected namespaces:

| Namespace | Purpose |
| --- | --- |
| `davvag_events_drive_connections` | One owner/tenant connection, encrypted provider credentials, persistent folder IDs, connection state, CAS revision. |
| `davvag_events_keys` | Transactionally maintained uniqueness projections of event/profile membership, seats, seated attendees, token hashes, issued admissions, check-ins, provider events/payments, order operations, and job keys. |
| `davvag_events_limits` | Atomic fixed-window public action counters keyed by a hash of tenant, event, action, and source address. No forwarded address is trusted. |

All schema JSON uses installed data types, supported annotations, and relation metadata. SOSSData adds system columns. The table schemas declare `transactional: true`; new tables use InnoDB and UTF-8. Object `maxLen` selects sufficient JSON storage capacity. Relations are documentation; integrity relies on server validation, conditional updates and transactional uniqueness projections.

## Atomic writes

1. Load the event with normal SOSSData view-object filtering.
2. Authorize the owner or scoped guest capability and validate business invariants.
3. Start a SOSSData transaction over the event and uniqueness namespaces.
4. Insert a new event, or update its primary key, owner and expected revision with UpdateIf. Zero affected rows is a conflict.
5. Replace uniqueness projections with checked SOSSData Delete/Insert calls. A failed call throws and rolls back the entire transaction.

Primary keys on projection hashes enforce unique slugs, credentials, payment identifiers and allocations. Revision checks serialize seats, inventory, check-in and job claims. The service validates JSON relationships.

Event and connection revisions advance only after commit. Existing tables and records need no destructive migration. Rate counters use bounded retries of conditional SOSSData updates on the prior hit count and expiry; simultaneous first hits compete on the counter primary key. A failed datastore operation fails closed.

## Authentication and public capabilities

`Auth::Autendicate()` provides the user. A bounded profile lookup resolves `profile.linkeduserid`; multiple linked profiles are supported, with stable selection of the oldest accessible primary profile (or oldest linked legacy profile). Owner IDs and audit actors come from that identity. All management operations authorize only the event owner. Administrator status and legacy membership records do not grant access. List queries constrain ownerProfile before pagination. `Auth::GetAccess()` remains an outer check; the installed `phpauth` connector requires database permission records in addition to launcher JSON.

Public invitations carry no PII in their QR URL. An RSVP credential is exchanged by CSRF-protected POST for a 30 minute scoped PHP session. Token expiry/revocation is rechecked against current state on every request. Private invitation/wall/seat data is projected narrowly; contacts, notes, the registry, pending greetings, connection secrets, staging references, and upload sessions never appear in public responses. CSV export defuses leading spreadsheet formula characters.

All public activity responses are private/no-store. Guest polling pauses when hidden and retries on network failure. Wall refresh is configured from 5–15 seconds. Output uses escaped Vue text interpolation, with no `v-html` and no executable template content. Provider requests use a fixed HTTPS host allowlist, no arbitrary fetch proxy, and no redirects.

## State policies

Lifecycle: draft → published/cancelled/archived; published → published/closed/cancelled; closed → published/cancelled/archived; cancelled → archived. Archived is terminal. Publishing takes a separate snapshot. RSVP/sales close on `closed`; valid private seat lookup remains available. Cancellation/archive revokes guest tokens, admissions, pending holds, and unfinished uploads.

Seating: confirmed attendees only; one seat per attendee, one attendee per seat. Declining releases a seat. Paid/ticketed attendees must first have an owner cancellation/refund. Occupied capacity reduction/deletion requires explicit release. Table revision detects stale layout edits. Auto-plan is deterministic (VIP, descending group size, stable IDs), preserves assignments, places accessibility needs first, and does not split groups unless explicitly allowed. A fresh server-derived preview is required before application.

Orders: holding → checkout → issued; expired/cancelled reservations release stock; a late verified payment may issue if capacity remains or enter refund_pending. Browser success cannot fulfill. Refund/revocation invalidates admissions and seat allocations. One admission is issued per attendee. Ticket display rotates codes rather than reconstructing hashes. Check-in requires staff; viewing QR is read-only. Manual admission/reversal records the actor and reason.

Jobs: queued → running (lease) → done, queued with bounded backoff, failed, or uncertain (email). Drive resumable state and reserved file IDs permit reconciliation after a crash. SMTP is deliberately not retried after ambiguous delivery. Scheduler screens do not execute transfers; use the CLI worker.

## Framework gap addressed

`components/component_manager.php` previously concatenated component file paths without canonical containment and could expose PHP/config sources. The narrow guard validates app/component references, canonicalizes resource paths, rejects traversal/hidden segments, and limits served extensions to browser assets. It retains descriptor-based loading and existing supported static libraries. This earlier core guard was reverted on the project owner's instruction; no core patch is part of the current app-only fix. Asset routing already has a containment guard. Private uploads use dedicated ingress and never use the generic uploader or `/files` storage.

## Release boundaries

The existing scheduler lacks durable atomic claims; the app supplies its own leased queue. Existing Stripe adapters are credit-specific/legacy; event Checkout uses a small event-scoped PHP adapter. Plugin metadata follows maintained manifests' `plugins.local`/`plugins.global` shape; the inspected downloader is a frontend launcher, not proof of a different installer contract. Do not normalize other apps.

Live host OAuth, real Drive ACLs/storage quotas, SMTP delivery, Stripe merchant eligibility and provider event timing must be verified with configured test accounts. Browser render/mobile/accessibility/dock interaction QA could not run because the browser access host was unavailable; VNode compatibility is a narrower check.


## Service file organization (1.1.1)

Each HTTP handler lives in the service file declared by its own component descriptor:

| Service folder | Handler class |
| --- | --- |
| `services/events/service.php` | `davvag_events\EventService` |
| `services/guests/service.php` | `davvag_events\GuestService` |
| `services/public/service.php` | `davvag_events\PublicService` |
| `services/seating/service.php` | `davvag_events\SeatingService` |
| `services/greetings/service.php` | `davvag_events\GreetingService` |
| `services/media/service.php` | `davvag_events\MediaService` |
| `services/oauth/service.php` | `davvag_events\OAuthService` |
| `services/sales/service.php` | `davvag_events\SalesService` |
| `services/webhook/service.php` | `davvag_events\WebhookService` |
| `services/checkin/service.php` | `davvag_events\CheckinService` |

`lib/bootstrap.php` loads reusable support, domain, seating, ticketing, provider and job helpers. It does not load HTTP handler classes. CLI jobs and domain tests load that reusable bootstrap; handler tests explicitly load the relevant service file. The former `lib/Services.php` monolith has been removed. Handler bodies, namespaces, routes, authorization and method mappings are unchanged.


Templates use creator-owned version records with explicit private/market visibility. Derived copies store sourceTemplateId/sourceTemplateVersion and immutable privateOnly provenance. Private templates are excluded from other profiles? catalogue and direct-ID selection. Existing legacy records retain their original creator and market visibility. No schema migration is needed.

## Occasion rules and host policy (1.9.0)

OccasionRules handles snapshot-specific type, admission, conditional readiness, compatibility and protected join projections. HostAccess centralizes bounded profile tier records, policy evaluation and shared CREDIT entitlements; positive posted spends are the durable authorization source, without a cross-database commit dependency. Zero grants use the existing protected connection CAS store. Domain, ticketing, seating, media and vector-template helpers enforce these checks. See [detailed mapping and legacy policy](occasion-access.md).

## Greeting recipients (1.10.0)

The existing event aggregate contains owner-only greetingRecipients. Personal links use independently revocable greeting capabilities, not event RSVP capabilities. Public snapshots substitute only the selected name/message and never include contact lists. Greeting email uses encrypted durable greeting_email jobs with consent/contact/token checks, idempotent queue operations and the existing ambiguous-delivery policy. See [greeting recipients](greeting-recipients.md).


## Events welcome and account handoff

The root/dashboard route calls the public Session service. An absent actor shows the welcome page and account calls to action without fetching ListEvents or other private resources. A valid server actor loads the existing private dashboard. A signed-in account missing a linked profile gets an explicit profile setup action, rather than a request to create another account. Failed session requests retain their retry error. Public invitation and activity routes keep their existing anonymous access.

Events uses the existing User App login page with `mode=register` for direct registration. It stores a return route under `davvag_events_auth_return`; the login form accepts only the current origin/path and the exact Events root/dashboard hash. This route survives a logged-out LoginState failure and is consumed after a successful session refresh. Successful registration shows sign-in with an account-created message; it does not bypass authentication or host/profile access checks. Other User App and marketplace login flows remain available.

Validation: eight welcome/account DOM workflows, the existing editor, invitation, greeting, private-workspace and account-return regressions (27 passing Node test entries, including 13 editor-flow checks), two Session/profile retry checks, and all 17 route templates compiled/rendered with Vue 2.0.3. No real account was registered and no messages were sent.
