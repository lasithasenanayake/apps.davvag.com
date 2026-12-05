# SaveEvent deployment diagnostics

Events now uses SOSSData CRUD, transactions and conditional updates. Deploy the matching framework update, app and four tenant table schemas together. Stored procedures and the former SQL migration are no longer used.

The supplied greeting fields save successfully against an isolated MySQL database. Empty venue/address, disabled modules, `customFont: null`, and the supplied local dates do not reproduce the failure with a complete storage installation. The second server response exhausts about 1 GB, after the first response exhausted 128 MB. Raising memory alone has not resolved this failure.

## What the app now records

Every service request reserves a small amount of memory for fatal-error logging. An exhausted-memory request records its last app checkpoint, datastore namespace, aggregate byte count when available, PHP version, memory limit, elapsed time and request reference in the PHP error log. Unexpected exceptions also return a reference matching that log. Logs exclude request bodies, CSRF/session tokens, credentials, SQL, joining links, guest data and exception messages.

Temporarily set `DAVVAG_EVENTS_DEBUG=1` in the web PHP process environment to log the ordinary checkpoints too. Remove that environment setting after reproducing once. Do not put it in a URL or request body. Search the PHP error log for `[davvag-events]`, and inspect the final `stage`/`namespace` for the failed request. A fatal at `store.write` / `davvag_events_events` isolates the atomic event commit call. Fatal logging works without the debug environment setting.

The browser distinguishes memory exhaustion from connection failures. If PHP warnings corrupt an otherwise successful JSON response, the UI advises checking the event list before retrying, because the original write might already have succeeded.

Version 1.9.7 also handles datastore failures returned as `success: false`, which do not throw a PHP exception. These failures always create a `[davvag-events]` log entry with `event: datastore_failure`, a safe cause category and a request reference, even with debug checkpoints disabled. The JSON error retains `code: DATASTORE` and includes that reference and a specific safe message for known causes: missing tables, mismatched schemas, size/encoding rejection, blocked service scope and connection failures. Raw database messages remain private and are not logged. An unrecognised cause stays generic; the response alone cannot identify it.

## SOSSData server check

Upload the app update, then run the following in the hosting terminal. These paths come from the supplied server trace. Use the hosting account's PHP executable if its CLI binary has a different path.

```sh
cd /home/davvagco/public_html
DAVVAG_EVENTS_FRAMEWORK_ROOT="$PWD" DAVVAG_EVENTS_HOST=www.ephraimgen.com \
  php davvag-core/www.ephraimgen.com/apps/davvag-events/bin/check-storage.php
```

This check uses SOSSData and initializes missing schema storage. Exit 0 means the four Events namespaces are ready through SOSSData; exit 1 reports inaccessible namespaces; exit 2 means the check could not connect or run. CLI PHP settings can differ from the web PHP settings.

Missing tables are created by SOSSData from tenant schema JSON during this check, using the same path as app services. No procedures or EXECUTE grants are required.

## Server changes for the administrator

1. **Keep PHP diagnostics out of HTTP responses.** In the web PHP configuration, set `display_errors=Off`, `display_startup_errors=Off`, `log_errors=On`, and `error_reporting=E_ALL`. Use the hosting panel/PHP-FPM configuration as appropriate. This preserves logs while keeping JSON and response headers valid. An app-level setting cannot undo warnings already printed by the dispatcher before the app loads.

2. **Check tenant schemas and framework support.** Deploy `davvag_events_events.json`, `davvag_events_keys.json`, `davvag_events_drive_connections.json` and `davvag_events_limits.json` under the active tenant's `schemas` directory. Confirm the framework includes SOSSData `Transaction` and `UpdateIf` support. The datastore user needs normal CRUD and SOSSData schema-creation permissions. Transactional tables must use InnoDB. No stored procedure installation or SQL migration is required.

3. **Install app permissions and the mail template if needed.** Run `bin/install.php` using the existing `DAVVAG_EVENTS_FRAMEWORK_ROOT` and `DAVVAG_EVENTS_HOST` environment. The compatibility command `bin/migrate.php` does the same work and does not execute SQL migrations. Existing event and settings records remain compatible. Old routines and migration-history rows are unused; do not drop event tables to remove them.

4. **Resolve the PHP compatibility warnings in the framework.** Declare `method`, `template`, `p`, `qP`, and `hP` on `CReq` in `components/carbite.php`, and its response properties on `CRes`. In `mysqlConnector.php::getValueToObject()`, preserve nullable string/date values before calling `mb_detect_encoding()`, `iconv()`, or `strtotime()`. PHP documents [dynamic property deprecation](https://www.php.net/manual/en/migration82.deprecated.php) and [null arguments to non-nullable built-ins](https://www.php.net/manual/en/migration81.deprecated.php). These framework changes were identified, not applied.

After the administrator completes the required server changes, rerun the SOSSData checker and retry one greeting save. Confirm a clean JSON response and a single saved record. The `dom` extension is unrelated to the supplied memory-exhaustion trace.

## Verification

The deployment test uses a random isolated MySQL database and removes it afterward. It verifies the supplied greeting payload shape, missing tables and zero stored procedures, SOSSData readiness checks and unchanged saved records. Diagnostic tests exhaust memory in a separate 24 MB PHP child and verify the shutdown checkpoint is logged without writing into the response. Frontend regressions cover warning-contaminated JSON, memory exhaustion and normal validation errors. These checks do not establish the production database's actual installation state.
