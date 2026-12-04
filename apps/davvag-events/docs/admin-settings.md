# Events admin settings

Open `#/app/davvag-events/admin-settings` directly. Admin settings is not listed in the Events navigation. This page and both settings API methods require the existing `sysadmin` group. Event ownership and access to other users' events remain unchanged. The Google and occasion settings need no extra permission grants or database migrations.

Version 1.7.0 adds the **System fonts** upload panel. Administrators can publish shared fonts and disable or enable them; users can select them in card lettering controls or upload a font privately into a template. See [font uploads](fonts.md), including the new authenticated `SystemFont` read grant installed for `web_user`. No new schema is required.

## Google Drive

1. Enable the Google Drive API in your Google Cloud project and configure the consent screen.
2. Create a **Web application** OAuth client and register the exact authorized redirect URI displayed on the settings page.
3. Enter its client ID and client secret, then choose **Save Google Drive settings**.
4. Event owners connect their own Google accounts from the event's **Media** page.

The existing integration uses OAuth with offline `drive.file` access. It needs the OAuth client ID and secret, rather than a standalone API key. See [Google's web server OAuth guide](https://developers.google.com/identity/protocols/oauth2/web-server).

Client secrets are encrypted with the existing tenant-bound AES-256-GCM helper. Responses contain an empty `clientSecret` field and a `hasSecret` flag. Leave the secret blank to retain it. A client ID change requires its matching secret and owners must reconnect their accounts. An OAuth request already in progress must restart if the credentials change.

Before saving credentials, the server administrator must configure `DAVVAG_EVENTS_KEY_FILE` outside the public web directory. It contains a base64-encoded random 32-byte key; Apache and the upload worker must use the same key. The UI shows whether this prerequisite is ready. The existing private staging directory and worker setup are still required for guest uploads. These infrastructure paths are not writable from the admin page.

Until credentials are saved here, the provider uses `DAVVAG_EVENTS_GOOGLE_CLIENT_ID`, `DAVVAG_EVENTS_GOOGLE_CLIENT_SECRET`, and `DAVVAG_EVENTS_GOOGLE_REDIRECT_URI` from the server environment. Saving occasions alone does not change this fallback. Saved credentials are read by both HTTP handlers and workers, without restarting Apache. Secrets and encryption keys are not written to source files.

## Custom occasions

Enter a name, choose **Add occasion**, then **Save occasions**. You can also save directly after entering a new name. Rename occasions or turn off **Available for new events** and save again. Names are required, unique without regard to case, and limited to 80 characters. Up to 100 custom occasions can be saved.

Wedding, Birthday, Business party, Corporate gathering and Ticketed event remain built in. Each custom occasion gets a stable ID and a free generic invitation design. It becomes available in new event and reusable template selectors after they reload. Disabled occasions are hidden from new event choices. Existing events keep their occasion ID and authored invitation snapshot. Existing occasions are disabled instead of deleted so older designs retain valid references.

## Storage and API

Tenant settings occupy the reserved `__davvag_events_admin_settings__` owner record in the existing service-only `davvag_events_drive_connections` store. Its tenant-derived hash keeps it separate from profile connections. Writes use the existing atomic connection commit procedure and revision checks. No generic datastore access is enabled.

- `GET events/AdminSettings`: sanitized Google configuration, key readiness, exact redirect URI, occasions, and revision. Requires `sysadmin`.
- `POST events/SaveAdminSettings`: `section` (`google`, `occasions` or `fonts`), current `revision`, and the corresponding payload. Google uses a `google` object; occasions use a custom `occasions` array. Fonts use `action: upload` with a `font` object, or `action: toggle` with `fontId` and boolean `active`. Requires `sysadmin`, session CSRF, and same-origin checks. It returns refreshed sanitized settings. An outdated revision returns 409.
- `GET events/SystemFont`: `fontId`; returns the validated embedded font to a signed-in user if the shared entry is enabled. Administrators can also retrieve disabled entries.
- `GET events/Session`: adds an `occasions` catalogue with `id`, `label`, `active`, and `builtin`; it contains no Google credentials.

The two settings forms save independently and preserve unsaved edits in the other form. The Google secret field is cleared after a successful credential save.

## Verification on 4 December 2026

- 29 isolated admin settings checks: authorization, CSRF/origin, validation, duplicate names, stable IDs, disabled occasions, encryption, environment fallback, secret retention, and provider use through OAuth/token refresh doubles.
- Five Vue 2 DOM tests: admin navigation and direct-route restrictions, independent saves, secret field clearing, missing-key state, and custom occasion selectors.
- 70 existing and new checks against an isolated MySQL database, including persisted custom occasions and encrypted admin credentials. The test database is removed afterward.
- Six HTTP checks through Apache: admin settings and component loading, masked credentials, occasion catalogue, non-admin denial, and CSRF rejection. Temporary test sessions are removed afterward. Apache reports that its encryption key is not configured.
- All 16 route templates compile/render with the installed Vue 2.0.3. Syntax, descriptor, and existing editor/template/privacy checks pass.

The browser access host was unavailable, so live browser layout inspection was not completed. No real Google connection, email, payment, or upload was initiated.

## Host access and feature credits (1.9.0)

The access section uses the same tenant settings CAS revision as existing sections. Both host tiers are permitted and features Included by default, with feature credit billing disabled. Per-tier options are included, credits or unavailable; enabled=false blocks new use globally. Assignments use distinct protected per-profile connection records with their own revisions, resolved from sysadmin-only exact profile-ID lookup. Purchases do not assign a Paid tier. See [policy and entitlement behavior](occasion-access.md) and [verification and deployment blocker](verification-1.9.md).
