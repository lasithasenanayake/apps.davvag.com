# Guest cards and imports — 1.9.1

The Guests page has a search bar followed by Add new Guest, Import CSV / Excel and Export CSV actions. One card represents each attendee. Cards show RSVP status, party contacts, group, VIP/accessibility flags, allowed invitation size, consent/delivery state, personal notes, seating, admission/check-in information and response history. Search matches guest/party names, RSVP status, email, WhatsApp, group, notes and seat labels.

Add Guest opens a keyboard-accessible popup. One to twenty names can be entered together; those guests retain the app's shared invitation-party model and contact details. New guests start Pending. Record response opens a separate popup for that party's individual statuses and notes. Existing invitation link, email and admission actions remain available on cards. Successful changes refresh the owner-only guest projection; errors keep the popup and entered values. Escape, focus trapping, loading states and return focus are handled.

Import opens a popup with format instructions, a downloadable sample CSV, file selection, duplicate handling and validation results. Nothing is saved until a valid server preview is explicitly confirmed. All seven headers must be present, in this order:

```csv
name,email,whatsapp,group,vip,plusOnes,emailConsent
Alex Morgan,alex@example.invalid,94771234567,Friends,0,0,1
Jamie Lee,,,Family,1,1,0
```

Each row creates one guest in a separate invitation party. Name is required. Email, phone and group may be blank. VIP and emailConsent must be 0 or 1; emailConsent=1 must reflect actual permission. plusOnes is an integer from 0 to 10. Format phone cells as Text in Excel to retain + and leading zeros.

Supported files: UTF-8 comma-separated CSV up to 250 KB, and `.xlsx` up to 2 MB with at most 8 MB of expanded ZIP data. Only the first worksheet is imported, up to 500 guest rows. Older `.xls` files must be saved as `.xlsx` or CSV. Formulas, merged guest cells, external worksheet references, malformed archives and oversized expansion are rejected. The bounded XLSX reader runs locally in the browser using native decompression; no third-party spreadsheet service or new dependency is used. Browsers without native `deflate-raw` decompression receive a clear CSV fallback message.

Excel values become CSV and pass the existing owner-only PreviewImport / ApplyImport flow, including field validation, duplicate policy, session-bound preview hash, CSRF and aggregate revision protection. No new service methods, permission grants or schema changes are needed. The Guests response adds current seating, tickets, sanitized check-in information and free admission status; it never returns invitation/admission secrets or hashes. Sysadmin still cannot inspect another owner's guests.

Verification: 54 Node DOM/parser tests passed (12 new guest/import tests), 10 focused PHP guest projection checks passed, the existing isolated 74-check MySQL suite passed, and 276 static checks passed. All 17 generated route views matched `ui.html` and compiled/rendered with the installed Vue 2.0.3. No live invitations were sent or event guest records changed during testing. Desktop/mobile visual checks were not performed for this change.

Commands from the workspace root:

```powershell
& C:\xampp\php\php.exe -d xdebug.mode=off apps/davvag-events/tests/guest_cards_test.php
$env:DAVVAG_EVENTS_FRAMEWORK_ROOT='C:\xampp\htdocs\davvag-core'
& C:\xampp\php\php.exe -d xdebug.mode=off apps/davvag-events/tests/run.php
python apps/davvag-events/tests/validate.py
python apps/davvag-events/bin/build_views.py --check
```

From `C:\xampp\htdocs\davvag-core`:

```powershell
node --test C:/xampp/htdocs/apps.davvag.com/apps/davvag-events/tests/*.test.cjs
node C:/xampp/htdocs/apps.davvag.com/apps/davvag-events/tests/vue-template.cjs
```

Reload the dock after deployment to load version 1.9.1 and the updated stylesheet. The previously documented framework source-download protection issue remains outside this guest-page change.
