# System and template fonts

## Administrator: shared system fonts

Open `#/app/davvag-events/admin-settings` directly. Its **System fonts** panel lets a `sysadmin` choose a font file, edit its display name, preview it and choose **Upload system font**. Uploaded fonts become available in the **Lettering > System fonts** list in the template designer and event invitation editor. The Admin settings navigation link remains hidden.

The app accepts individual TTF, OTF, WOFF and WOFF2 files up to 256 KB. Font collections are not supported. WOFF2 generally reduces the size of saved cards. These are shared fonts for this application; nothing is installed in Windows or in the web server's operating system.

**Disable font** hides a shared font from new selections. Administrators can enable it again. Existing templates and invitations keep the copy already embedded in their design, including after a font is disabled. Font records are immutable; there is no delete or replacement operation. The catalogue supports up to 100 fonts with unique display names.

Google credential setup and its private encryption key are independent of font uploads. Font saves preserve unsaved changes in the Google and occasion panels.

## User: a font for one template

Open **Create template** or **Edit template**, expand **Card appearance**, and use **Custom template font > Upload a custom font**. The selected file is previewed immediately. Its display name can be edited. Choose **Save template** to retain it.

The uploaded font is attached to that template. It does not enter the shared system catalogue. Existing template visibility rules apply: private templates remain private; explicitly publishing an original design also publishes its embedded assets with that card. Copies of other creators' designs retain the existing private-copy restrictions.

The **Lettering** list can switch between built-in styles, a shared system font, and the currently attached font. **Remove attached font** clears the attachment and restores the serif default. Font changes, including removal, can be undone in the visual editor. One attached font is supported per card; blocks can still set their own size and weight.

## Rendering and storage

The chosen font's validated data is stored in `design.customFont`; `design.font` is `custom` when it is selected. The family identifier is derived from the font bytes, rather than interpolating the user-entered display name into CSS. Existing built-in serif, sans and rounded designs continue to work.

The native canvas loads the selected font with the browser's FontFace API. Card previews, published invitations and standalone HTML exports receive a generated `@font-face` rule containing the font as a data URI. No font URL, font hosting service, or extra sign-in is required to display a saved/exported card. The iframe's font policy allows `data:` only; raw template CSS still rejects external URLs and imports.

The server checks the actual font signature, table directory, required tables, declared lengths, overlapping ranges and size bounds. WOFF2 directories and transformed-length fields are parsed without running a decompressor. The browser's font decoder also checks that an uploaded font can load before the UI attaches it. This is bounded container validation, not a full font-engine sanitizer. Format references: [OpenType](https://learn.microsoft.com/en-us/typography/opentype/spec/otff), [WOFF](https://www.w3.org/TR/WOFF/), [WOFF2](https://www.w3.org/TR/WOFF2/), and [FontFace](https://developer.mozilla.org/en-US/docs/Web/API/FontFace).

System font metadata is stored in the tenant's existing admin settings record. Each shared font's bytes occupy a separate protected connection-store record, so ordinary catalogue/session responses do not download every font. `events/SystemFont?fontId=...` returns an enabled font to a signed-in user; administrators can also retrieve disabled fonts. Saving a card copies its selected font into the design, so rendering does not depend on future catalogue availability. Existing template-library and event aggregate size limits still apply, including when cards combine fonts and large images.

No new schema is needed. Deployments must run the updated narrow permission installer so `web_user` can call `SystemFont`:

```powershell
& C:\xampp\php\php.exe -d xdebug.mode=off davvag-core/localhost/apps/davvag-events/bin/install-template-designer.php
```

This installer was run successfully in the local checkout. The existing authentication, CSRF and same-origin checks protect system font mutations. Browser-uploaded template fonts are validated again when the authenticated owner saves their template. No font files are placed in a public executable directory.

## Verification

The update includes 32 isolated PHP checks covering all four formats, malformed headers/directories, size limits, authentication, shared-font administration, private template assets, embedded fonts, disabled fonts and raw-CSS restrictions. Six Vue DOM journeys cover both upload locations, selectors, native-font registration, save/reopen, export embedding, failure handling, undo and non-admin restrictions. FontFace is doubled in DOM tests; actual browser font decoding and visual layout have not been inspected.

The database suite passes 73 checks, including actual shared-font persistence and retaining a card's embedded font after disabling the shared entry. The isolated database is removed afterward. Original synthetic font fixtures are supplied under `tests/fixtures`, without copying an installed or third-party font.
