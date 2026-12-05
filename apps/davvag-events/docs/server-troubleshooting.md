# SaveEvent deployment diagnostics

All changes in this update are inside `apps/davvag-events`. No framework, tenant schemas, production database, hosting configuration or other application was changed.

The supplied greeting fields save successfully against an isolated MySQL database. Empty venue/address, disabled modules, `customFont: null`, and the supplied local dates do not reproduce the failure with a complete storage installation. The second server response exhausts about 1 GB, after the first response exhausted 128 MB. Raising memory alone has not resolved this failure.

## What the app now records

Every service request reserves a small amount of memory for fatal-error logging. An exhausted-memory request records its last app checkpoint, datastore namespace, aggregate byte count when available, PHP version, memory limit, elapsed time and request reference in the PHP error log. Unexpected exceptions also return a reference matching that log. Logs exclude request bodies, CSRF/session tokens, credentials, SQL, joining links, guest data and exception messages.

Temporarily set `DAVVAG_EVENTS_DEBUG=1` in the web PHP process environment to log the ordinary checkpoints too. Remove that environment setting after reproducing once. Do not put it in a URL or request body. Search the PHP error log for `[davvag-events]`, and inspect the final `stage`/`namespace` for the failed request. A fatal at `store.raw` / `davvag_events_commit` isolates the atomic event commit call. Fatal logging works without the debug environment setting.

The browser distinguishes memory exhaustion from connection failures. If PHP warnings corrupt an otherwise successful JSON response, the UI advises checking the event list before retrying, because the original write might already have succeeded.

Version 1.9.7 also handles datastore failures returned as `success: false`, which do not throw a PHP exception. These failures always create a `[davvag-events]` log entry with `event: datastore_failure`, a safe cause category and a request reference, even with debug checkpoints disabled. The JSON error retains `code: DATASTORE` and includes that reference and a specific safe message for known causes: missing routines/tables, EXECUTE denial, mismatched schemas or routine arguments, missing definers, size/encoding rejection, blocked service scope and connection failures. Raw database messages remain private and are not logged. An unrecognised cause stays generic; the response alone cannot identify it.

When importing routines manually, `001_atomic.sql` is input for the app migration runner: `-- STATEMENT --` is its separator, not a MySQL client delimiter. A SQL client/phpMyAdmin import of a complete `CREATE PROCEDURE ... BEGIN ... END` needs the client's supported delimiter handling. Confirm the CREATE succeeded with the storage checker; do not assume that copying the file created the routines.

## Read-only server check

Upload the app update, then run the following in the hosting terminal. These paths come from the supplied server trace. Use the hosting account's PHP executable if its CLI binary has a different path.

```sh
cd /home/davvagco/public_html
DAVVAG_EVENTS_FRAMEWORK_ROOT="$PWD" DAVVAG_EVENTS_HOST=www.ephraimgen.com \
  php davvag-core/www.ephraimgen.com/apps/davvag-events/bin/check-storage.php
```

This performs metadata SELECTs only. Exit 0 means the four Events tables and three procedures are visible; exit 1 reports missing/inaccessible objects; exit 2 means the inspection could not connect or run. Procedure visibility does not prove EXECUTE permission. CLI PHP settings can differ from the web PHP settings.

The required procedures are:

- `davvag_events_commit_v1`
- `davvag_events_connection_commit_v1`
- `davvag_events_rate_v1`

## Server changes for the administrator

1. **Keep PHP diagnostics out of HTTP responses.** In the web PHP configuration, set `display_errors=Off`, `display_startup_errors=Off`, `log_errors=On`, and `error_reporting=E_ALL`. Use the hosting panel/PHP-FPM configuration as appropriate. This preserves logs while keeping JSON and response headers valid. An app-level setting cannot undo warnings already printed by the dispatcher before the app loads.

2. **Check the Events database installation and routine privileges.** The schema files and `schemas/migrations/davvag-events/001_atomic.sql` must exist in the deployed tenant's `schemas` directory, next to its `apps` directory. Uploading the app directory alone does not install the database procedures. Verify the checker selects the expected tenant/database. The runtime database user needs EXECUTE on all three procedures and the table privileges required by their `SQL SECURITY INVOKER` definitions. Missing visibility can also indicate insufficient privileges.

   For an uninstalled database, the existing migration command is:

   ```sh
   DAVVAG_EVENTS_FRAMEWORK_ROOT="$PWD" DAVVAG_EVENTS_HOST=www.ephraimgen.com \
     php davvag-core/www.ephraimgen.com/apps/davvag-events/bin/migrate.php
   ```

   This command changes the selected database and installs method grants; the app does not run it automatically. If migration 1 is already recorded but procedures are missing, `migrate.php` skips that migration. Have the database administrator restore only the missing CREATE PROCEDURE definitions from the deployed `001_atomic.sql`, or restore the missing grants. Do not remove migration history, change its checksum or drop existing event tables to force a reinstall.

3. **Fix the framework's missing-procedure recovery loop.** In `plugins/sossdata/phpmysql/mysqlConnector.php`, `handleRawQueryError()` increments `$retry`, calls `ExcuteMySQLScript()`, resets `$retry` to zero, and recursively calls `ExecuteRaw()`. When error 1305 persists, the guard never sees the retry. A read-only reproduction using a fake connection repeated this path four times before the diagnostic stopped it. Keep `$retry` nonzero through the recursive call and restore it in `finally`, so recovery is attempted at most once. Return the database error if recovery fails. This is a confirmed connector defect; whether a missing routine triggers it on this server still needs the metadata/log check above.

4. **Resolve the PHP compatibility warnings in the framework.** Declare `method`, `template`, `p`, `qP`, and `hP` on `CReq` in `components/carbite.php`, and its response properties on `CRes`. In `mysqlConnector.php::getValueToObject()`, preserve nullable string/date values before calling `mb_detect_encoding()`, `iconv()`, or `strtotime()`. PHP documents [dynamic property deprecation](https://www.php.net/manual/en/migration82.deprecated.php) and [null arguments to non-nullable built-ins](https://www.php.net/manual/en/migration81.deprecated.php). These framework changes were identified, not applied.

After the administrator completes the required server changes, rerun the read-only checker and retry one greeting save. Confirm a clean JSON response and a single saved record. The `dom` extension is unrelated to the supplied memory-exhaustion trace.

## Verification

The deployment test uses a random isolated MySQL database and removes it afterward. It verifies the supplied greeting payload shape, missing tables/routines, read-only checks and unchanged saved records. Diagnostic tests exhaust memory in a separate 24 MB PHP child and verify the shutdown checkpoint is logged without writing into the response. Frontend regressions cover warning-contaminated JSON, memory exhaustion and normal validation errors. These checks do not establish the production database's actual installation state.
