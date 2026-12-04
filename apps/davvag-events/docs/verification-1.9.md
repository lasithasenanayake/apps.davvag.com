# Verification — 4 December 2026

Runtime source: `C:\xampp\htdocs\apps.davvag.com\apps\davvag-events`. No package snapshot was deployed. Tests used fictional data, isolated databases, local HTTP sessions and provider doubles; no live charges, email deliveries or Drive connections.

## Commands

PowerShell from `C:\xampp\htdocs\apps.davvag.com`:

```powershell
$env:DAVVAG_EVENTS_FRAMEWORK_ROOT='C:\xampp\htdocs\davvag-core'
$php='C:\xampp\php\php.exe'
& $php -d xdebug.mode=off apps/davvag-events/tests/run.php
& $php -d xdebug.mode=off apps/davvag-events/tests/occasion_access_test.php
$tests=@('identity_test.php','service_loading_test.php','admin_settings_test.php','editor_templates_test.php','ownership_templates_test.php','template_designer_test.php','card_builder_test.php','card_art_test.php','fonts_test.php','seating_test.php','template_credit_integration_test.php')
foreach($test in $tests){ & $php -d xdebug.mode=off ('apps/davvag-events/tests/'+$test) }
python apps/davvag-events/tests/validate.py
python apps/davvag-events/bin/build_views.py --check
git diff --check
```

Observed: run.php **74 passed**, occasion_access_test.php **83 passed**. Each isolated test database was removed in `finally`. The deliberate generic-datastore firewall probe in run.php emits a denial on stderr and exits 0. The remaining PHP suites passed **11, 22, 34, 26, 49, 29, 20, 21, 32, 36 and 9** checks respectively. Template and feature credit suites used the real ledger against random isolated databases. The template-credit fixture was updated to install the existing Events migrations and use the service namespace boundary before reading admin settings.

Static validation: **273 descriptor, resource, JSON, PHP syntax and JavaScript syntax checks passed**. Installed node_modules are excluded from application source validation. Route generation/consistency covers **17** registered views. `git diff --check` passed (Git reports its normal LF/CRLF conversion notices for two test files).

The declared test dependency was installed from npm with lifecycle scripts disabled. A lockfile is included and node_modules is ignored:

```powershell
# Once, in the runtime app's tests directory:
npm ci --ignore-scripts --no-audit --no-fund
# From C:\xampp\htdocs\davvag-core (the fixture resolves the installed Vue from this cwd):
node --test C:/xampp/htdocs/apps.davvag.com/apps/davvag-events/tests/*.test.cjs
node C:/xampp/htdocs/apps.davvag.com/apps/davvag-events/tests/vue-template.cjs
```

Observed: **42 DOM/interaction tests passed**, 0 failed. These cover type/format controls, greeting card rendering, confirmation-only spending, quote/balance/scope display, focus, admin policy submission, existing font/canvas/private-copy/template interactions and owner workspace privacy. **17 route templates compiled and rendered with the installed Vue 2.0.3**. JSDOM and VNodes do not establish visual mobile correctness.

## HTTP result and deployment blocker

```powershell
& $php -d xdebug.mode=off apps/davvag-events/tests/http.php
```

This suite needs access to XAMPP's PHP session directory; the initial sandboxed run failed there, so subsequent runs used approved escalation. Its temporary fictional event/profile/session fixtures were removed by the existing cleanup.

Observed: **28 functional HTTP assertions passed**, including existing RSVP/guest ownership/CSRF flows, Greeting publication, rejection of event-only Greeting mutations, Online publication, join-detail exclusion from invitation/calendar, unconfirmed-join rejection, positive-price Free ticket rejection, invite-only capability enforcement, sanitized feature access and non-admin tier denial. The framework returns a failed envelope with HTTP 200 for a method-permission denial; the test now checks that actual denial rather than assuming every denial reaches the app's HTTP 403 handler.

The suite then **failed the existing source-download protection assertion**. A read-only probe confirmed that `http://localhost/davvag-core/components/davvag-events/events/file/service.php` returns HTTP 200 and raw PHP source. Traversal, staged-file and direct-library probes returned 404/404/403. The framework's `getFileInComponent` reads arbitrary files inside a registered component directory; this behavior predates these changes. No framework file was changed because the request expressly made it read-only.

The app includes a concrete, Events-only Apache fix in `deployment/components.htaccess`. Approval to apply this replacement to `C:\xampp\htdocs\davvag-core\components\.htaccess`, followed by rerunning the HTTP suite, is still required. The failed HTTP suite is **not** reported as passed.

## Installation and browser checks

```powershell
& $php -d xdebug.mode=off apps/davvag-events/bin/install-occasion-access.php
```

Observed: ten narrow method grants installed. Repeated execution reported all ten already installed. No host policy, tier assignments, template licenses or balances were changed by installation.

Native Edge desktop inspection used a separate verification tab and confirmed the Event/Greeting choices and disappearance of dates, venue, admission, capacity and event activities on Greeting. That tab was closed, preserving the original tab. Inspection prompted a radio sizing fix and collapsing the feature panel; those final adjustments passed DOM tests but were not visually rechecked. The browser access host was unavailable. A later native mobile-verification attempt was stopped by the user's physical Escape key; no further computer-use actions were taken. **Mobile visual verification remains incomplete.** The computer-use skill used was `C:\Users\Lael\.codex\plugins\cache\openai-bundled\computer-use\26.1123.101703\skills\computer-use\SKILL.md`.

No live Stripe, SMTP or Drive end-to-end provider run was performed. Existing isolated provider and reconciliation tests passed.
