# Occasions and host feature access — 1.9.0

## User flows

Create an occasion starts with an explicit **Event / Greeting** choice. `contentType` is independent of `occasion` (Wedding, Birthday, custom categories, etc.) and of the reusable card layout. Sender and recipient have safe card bindings. Greetings can save, publish, share by link or access code, and download HTML without dates, capacity, admission, venue or a join URL. Saved greetings also have [multiple recipients](greeting-recipients.md), each with a published main or custom message and a separate personal link. Event activity controls disappear; direct activity mutations and calendar export are rejected. A greeting layout can also be used on an Event; choosing a layout never changes content type.

Events separately choose `admissionType: free | paid | invite_only` and `attendanceMode: online | in_person`. Drafts can be incomplete. Continue to designs checks conditional fields in the browser; `ValidateDesign` provides the same central server readiness check and publication always checks it. In person needs venue and address; maps remain optional. Online needs an HTTPS URL without credentials; seating is disabled. Inactive venue/online data is retained in the owner draft, allowing deliberate changes without data loss. Release seating assignments before changing format. A non-owner, including sysadmin, cannot edit another owner's event.

Free rejects positive-price options and checkout, while supporting RSVP and zero-price reservations. Paid enables tickets, requires a positive-price option with a nonexpired sales interval and eligible Stripe configuration before first paid publication, and retains the existing integer minor-unit totals, stock holds, provider verification, issuance and refunds. Edit a ticket option to set its price to zero before converting to Free. Invites Only uses personal RSVP links, disables checkout and enforces the capability even when privacy is public. A shared access code is never a personal invitation. Privacy continues to control invitation visibility independently of pricing.

Admission/content conversion blocks active holds, issued admissions, and unresolved paid/refund obligations. Content conversion also blocks existing parties, media, guest greetings or jobs. No records are deleted to perform a conversion. Existing paid publication corrections do not require reopening sales or buying another entitlement; new sales still check feature access.

## Protected joining and exports

`public.Join` is a CSRF-protected, rate-limited endpoint returning join data separately from the invitation snapshot. It checks publication/lifecycle and the existing invitation privacy gate first. It then requires:

| Admission | Joining evidence |
| --- | --- |
| Free RSVP | A personal party capability and at least one confirmed attendee |
| Free reservation | A server-issued ticket, associated with an accessible issued order or personal party |
| Paid | An issued ticket and issued order with verified stored payment identity; an unverified browser success flag has no effect |
| Invites Only | A valid, unexpired and unrevoked personal invited-party capability |

Private/gated invitation authorization still applies. A private order alone does not bypass the invitation's privacy gate. Public paid online attendees can join from their private order or admission page. Refunded/revoked admissions cannot join. New tabs use `noopener noreferrer`; URLs and instructions are bound as escaped text/attributes. The server never fetches a join URL.

`joinUrl` and `joiningInstructions` are omitted from public invitation snapshots, including responses to authorized guests. They are not card bindings. Online venue/address/maps bindings are neutralized. Cards, preview frames and downloadable HTML contain no join fields, even in the host editor. Owner-only Event/Preview responses may carry host-owned draft data. Calendar export uses the protected invitation URL and `Online` location. Emails continue to contain a protected invitation URL, without joining instructions. Offline HTML is a card artifact and does not bypass invitation authorization.

## Tier source and protected storage

Discovery found no authoritative host membership field in Events, Credit Points, useradmin, profileapp/profileapp-admin, or framework auth/profile integration. Wallet balance, guest purchases and template purchases do not establish membership. Default tier is **Free**. Sysadmin looks up an exact numeric profile ID (one bounded result) and assigns Free/Paid with compare-and-swap revision checking. The existing linked authenticated profile resolution is unchanged.

No schema migration is needed. Tenant policy is an `access` section of the existing protected AdminSettings connection record. Each tier assignment and zero-credit grant uses a distinct protected connection record with logical owner `__events_host__:<profileId>` and its own CAS revision. The existing connection ID includes `DATASTORE_DOMAIN`. The account directory is not copied into settings; each profile record has one tier and at most the four registry grant keys. Google settings, secrets and other profiles' assignments never enter effective-access responses.

## Registry and enforcement

| Stable ID | Capability / central enforcement |
| --- | --- |
| `paid_event` | Selecting Paid on a new/converted draft; `sales.SaveType` positive prices; first paid publication; new positive-price checkout via `Ticketing::type/order` |
| `seating` | Enabling seating on new use/publication; all layout creation/editing, assignment and auto-plan helpers used by `seating.SaveTable/Assign/AutoPreview/AutoApply` |
| `guest_media` | Enabling media on new use/publication and new uploads in `Media::ingest` / `media.Upload`, using the event owner's access rather than the guest's wallet |
| `advanced_cards` | New/changed vector scenes saved through `InvitationTemplates::save` / `events.SaveTemplate`; ordinary cards/fonts and selecting a licensed template remain separate |

Defaults preserve access: both tiers may create and first-publish; features are enabled and Included for both tiers; feature credit billing is disabled; configured prices default to zero. No subscription products or production prices were added. Paid guest sales still require the existing Stripe merchant policy. There is no inference of a paid host from guest prices.

Each tier can be Included, Requires credits or Unavailable. Billing disabled leaves credit-required new use locked; it neither makes it free nor permits new spends. Existing purchased access survives tier/price/inclusion/billing-toggle changes. Global feature disable blocks new use even for purchasers. Included use does not need the wallet. Administrators see the effective behavior explained next to the toggle. Policy booleans, choices and integer prices are validated; settings revisions conflict instead of overwriting changes.

Creation/first-publication restrictions do not remove owner read/edit access, archiving, refunds, issued admissions, order redisplay, webhook fulfillment or queued jobs. Already-published snapshots and saved template snapshots remain readable after a feature is disabled or a spend is reversed. Releasing existing seat assignments and deleting occupied tables with the existing explicit release confirmation remain available without a new feature purchase. New seat assignments, new uploads and new sales do not inherit a blanket exemption from a saved artifact. Re-publication of existing occasions remains available for corrections; first publication/new paid conversion and newly enabled features are checked.

## Feature purchase and recovery

`FeatureAccess` returns sanitized effective access, current price, policy revision, tier revision, a profile-specific quote, scope and wallet availability/balance. The UI reads no authorization from browser storage. It shows an accessible confirmation dialog with price, balance and scope; only **Confirm unlock** calls `UnlockFeature`. The existing Credit Points top-up route is `#/app/davvag-credit-points/buy`.

Scope is a **one-time unlock per authenticated profile within this tenant**, usable across that profile's occasions, without expiry or recurring charges. The purchase does not change host tier. Charges are labelled Events feature unlocks, with `source_app=davvag-events` and `reference_type=occasion-feature`. Template licenses continue using `invitation-template`. Selecting an owned/paid template does not charge for vector tools; editing/creating a new vector scene is the separately configured feature.

For positive prices the durable entitlement is the shared CREDIT ledger's `POSTED SPEND` with the server-derived actor profile, feature reference and deterministic idempotency key `event-feature:sha256(tenant|profile|feature)`. Any posted reversal of that transaction invalidates it. There is no second wallet or entitlement mirror that could disagree with a successful debit. The server reads the ledger on retries and access checks, including after an interrupted application response. Concurrent tabs use the same key and stable debit context; the ledger serializes/deduplicates them. A successful debit needs no subsequent event/settings commit to grant access. Insufficient funds, an outage or a stale quote grants no new access. The debit response alone is never treated as ownership: a valid durable spend is checked. Previously reversed deterministic purchases require administrator resolution; replay cannot resurrect the spend.

Zero-price credit-required unlocks still require explicit current-quote confirmation while billing is enabled. They write a bounded durable zero grant to the protected per-profile CAS record, never an invalid zero debit. This grant is distinct from a positive ledger spend and survives later pricing changes. Global disable still applies. The wallet is read through its own database adapter without creating a user wallet on Session; final balance checks/debits use CreditLedgerService. Ledger policy and event/settings commits do not share a transaction: eligibility is checked before the durable spend; a concurrent later global disable can temporarily block use of an already purchased entitlement, which remains durable for recovery.

## Compatibility

Missing fields normalize to Event and In person. Legacy admission is inferred from actual positive ticket/order amounts first, then private invitation behavior versus Free, with an explicit legacy marker. Occasion `ticketed` alone never implies a positive price. Legacy aggregates keep their original modules, privacy and checkout behavior until `convertAdmission=true` is explicitly submitted. Normalized UI fields cannot silently convert an old event. Mixed-price/private paid orders, draft/published snapshots, guest data, fonts, canvas scenes and ledger history are retained. Legacy records without addresses still open and retain the old published invitation; the editor explains the address needed before publishing another snapshot.

## Install, deployment and rollback

1. Deploy the runtime app only, including regenerated views. Do **not** copy `packages/davvag-events/app` over this directory.
2. Run `bin/install-occasion-access.php` with the existing tenant/framework environment. It is repeat-safe and installs only web_user feature/validation methods, anonymous/web_user Join, and sysadmin tier methods. It does not change tiers, prices, policy or funds. It has been run twice locally to verify repeat safety. `bin/migrate.php` also recognizes the new public Join method; ordinary users are not granted the new admin tier methods there.
3. No new tables or data backfill is required; the existing Events connection/CAS schema and Credit Points installation are prerequisites. App/components use cache version 1.9.0. Reload the dock to obtain new service mappings and views.
4. Admin settings → Access and feature credits: choose tier access and integer prices deliberately before enabling credit unlocks. Assign Paid hosts by bounded profile lookup. Guest paid events continue to need existing Stripe setup, independent of host tiers.
5. **Deployment blocker discovered by verification:** the existing framework component-file endpoint downloads `services/events/service.php` as plain text. The framework was explicitly restricted to read-only discovery, so it has not been modified. `deployment/components.htaccess` is a reviewed replacement for the current four-line framework `components/.htaccess`: it adds one Events-only PHP-download deny rule, leaving service endpoints and unrelated apps unchanged. Applying it requires approval to cross the read-only framework boundary. Re-run the HTTP suite after applying it. Until then, source-protection verification fails and this is not a fully verified deployment.

Rollback: restore the reviewed runtime app backup and remove only the ten grants installed by `install-occasion-access.php` if desired (keys are derived in that script). Preserve all event JSON, protected settings/profile records and CREDIT transactions; never reverse/delete ledger history as part of a code rollback. An old 1.8 runtime does not understand Greeting/Online/admission rules, so use a forward fix or freeze new-format publication rather than serving these records through old code. The source-protection rule can remain across a code rollback; reverting it restores the demonstrated exposure.

Verification commands and observed results are recorded in `verification-1.9.md`. No live cards/wallets were charged, invitations sent or Drive accounts connected by these tests.
