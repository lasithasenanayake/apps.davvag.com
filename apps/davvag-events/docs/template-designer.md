# Visual HTML card designer (1.6.0)

Version 1.10.8 adds **Choose from Asset Library** beside card image uploads and **Asset Library** in the advanced canvas. Browse/search the shared library, acquire a free image or explicitly purchase it with Davvag credits, then select it for your greeting. Covers, backgrounds, icons, thumbnails and canvas image layers are supported. The acquired original is optimized and embedded into the card, so recipients and standalone HTML downloads do not need an Asset Library login. SVG assets are rasterized for the embedded card image format; the original SVG stays in Asset Library. Image imports can be undone in the template designer.

Version 1.8.0 adds a positioned vector canvas and the editable **Peace & Light** starter based on the supplied Christmas/Hanukkah greeting. Choose **Open advanced canvas**, import SVG/HTML with its CSS, or add an illustration to an existing composition. See [advanced canvas](advanced-canvas.md) for layer, drawing, typography, gradient and export controls.

Version 1.7.0 adds shared system fonts and custom font uploads under **Card appearance**. The selected font is embedded in saved templates, invitations and HTML downloads. See [font uploads](fonts.md).

Open **Template Designer** in the Events navigation, or use
`#/app/davvag-events/template-designer`. The requested legacy spelling
`#/app/davvag-events/Templete-Desinger` opens the same page.

The library contains created, used, and purchased templates. **Create template**, a template tile, and **Edit template** navigate to a separate editor at `#/app/davvag-events/template-editor`. Existing cards include their `templateId` and `templateVersion` in the URL, so the editor can be refreshed or reopened directly. The invitation-selection step can browse the market. Editing another creator's design creates a new private copy; its source and private-only status remain immutable on the server. It cannot be published or sold. Original creators can keep designs private or publish them to the market. Saved event snapshots keep their existing content.

## Visual editing

1. Choose **Create template** or **Edit template** to open the dedicated editor.
2. Set the template name and occasion. Choose an **Event invitation**, **Greeting card**, or **Blank card** starting layout. Replacing a layout can be undone.
3. Add heading, text, image, icon, divider or spacer blocks. Click text on the canvas to edit it, or use the selected block's text box. Choose its font size, weight, alignment, colour and space after it. Drag blocks in the canvas or block list to reorder, or use **Move up** and **Move down**. Blocks can be duplicated or removed. **Undo** and **Redo** restore design edits.
4. Expand **Card appearance** for colours, lettering, animation, background, gallery thumbnail, cover and decorative icon uploads. Image blocks display the card's cover; icon blocks display its selected decorative/custom icon. Images are resized in the browser. Detailed images are progressively reduced in dimensions as well as encoding quality until they fit the saved-card image limit. The server accepts bounded JPEG, PNG and WebP images; SVG and remote URLs are rejected. Embedded images need no public storage bucket.
5. **Preview card** displays the rendered HTML, including animations. **Save template** keeps the editable document in the personal library. Own original designs can also be published to the market and assigned a whole-number credit price. **Available in my library** controls whether the template is active for new selections.

## Greeting cards and optional fields

The **Greeting card** starting layout contains a personal heading, message, sign-off and icon. It has no venue, address, dates, time zone or guest activities. Edit its text directly to add a recipient name or greeting. Any block, including its icon, can be removed. A **Blank card** starts with no blocks.

The **Optional event fields** toolbox adds individual event bindings for title, hosts, opening line, message, venue, address, start, end, reply deadline or time zone. Each is independently removable. In the inspector, **My own text** switches a block to literal text. Sample dates and venues appear only in blocks explicitly bound to event fields. Removing a date or venue block removes its HTML placeholder; it is not automatically reinserted.

**Download HTML** exports a standalone, script-free card with the authored wording and embedded images. This makes greeting cards usable without creating or publishing an event. The download excludes live guest activities; those require a published invitation. Invitation templates can still use **Use for an event**. Existing event creation and publishing requirements remain in place.

## Existing HTML designs

Existing custom HTML/CSS opens on the new page with its original preview. Choose **Open in visual designer** to convert its text, headings, image/icon placeholders and event fields into editable blocks. Conversion uses the block designer's layout and replaces custom layout CSS; the confirmation explains this, and **Undo** restores the original HTML. Code editing remains available under **Advanced HTML & CSS**. A visual card can also switch to generated HTML editing; this can be undone.

Visual documents support up to 32 blocks, each with up to 2,000 characters of literal text. The existing 24,000-character HTML, 16,000-character CSS, image and library limits still apply. The server validates block types, field bindings, identifiers and styles and compiles its own restricted HTML/CSS; submitted generated markup is not trusted. Literal braces and shortcode-like text remain literal. The block document is retained in invitation snapshots so a used design can later be edited as a private copy.

Hosts can replace the background image, cover, icon, colours, lettering and animation under
**Invitation > Choose invitation**. The separate template designer also offers
classic, poster and frame layouts. Select **Use for an event** to carry changes
into the event editor. Save the event draft and publish to update its public card.

## Preview before purchase

Every template tile offers **Preview template**. Free and paid templates open a
full animated preview in a dialog, including the uploaded background. The event
editor preview uses the host's current event details. Users can scroll the complete
card before choosing a design. A locked design also opens this preview when clicked.
The preview works even when the credit wallet is unavailable. Opening or closing
a preview never calls the purchase service or grants a licence. Only the explicit
**Unlock for … credits** button spends credits. Escape or **Close preview** returns
to browsing. Uploaded thumbnails are catalogue images and are not copied into
published invitation snapshots. Existing templates without uploads keep their
current image-free backgrounds and gallery fallback.

## One-page guest activities

`[participation]` adds the existing RSVP/attendee section, `[greeting]` adds guest
wishes and the moderated memory wall, and `[media]` adds the existing private photo
and video uploader. The card preview displays activity placeholders. Published
invitations render the real forms below the card on the same page, in shortcode
order. Activity navigation scrolls to those forms. Repeated codes produce one
section. Removing a code through the visual controls removes its section.

Event activity switches and existing privacy, capability, moderation and deadline
checks continue to apply. Enable the matching activities in event details. Media
collection also needs the host's configured Google Drive connection and open media
window, as described in the main README. Selecting a design does not connect Drive.

Advanced templates support `{{cover}}` and `{{icon}}`, plus the existing escaped
text placeholders. HTML/CSS remain script-free, without external URLs or imports;
cards render in a sandboxed iframe with a restrictive CSP. Reduced-motion settings
disable animations. Use text/layout HTML and separate CSS. Shortcodes should follow
the card markup; interactive forms are rendered by the application, outside the
card sandbox.

## Credits and permissions

`events/TemplateWallet` shows the current actor's available Davvag credits and
unlocked designs. `events/UnlockTemplate` requires authentication and CSRF, checks
the current version and quoted price, then calls the existing
`davvag-credit-points` ledger's atomic `debit`. Browsing never spends credits.

A posted `SPEND` transaction is the durable licence, scoped to the profile and
template ID. The deterministic key prevents duplicate charges on retries or
concurrent requests. The licence covers future versions of that template for the
same profile. Reversed transactions cannot grant new selections; contact an
administrator to restore a reversed purchase. Saved event snapshots remain usable
by the event owner. There is no creator payout or marketplace revenue split.

`SaveEvent` checks paid selections on the server and uses only server-owned HTML
and CSS. The client cannot submit trusted template HTML or bypass the licence by
forging a template snapshot. Credit outages leave free templates usable.

After copying the update, run from the framework root:

```powershell
& C:\xampp\php\php.exe -d xdebug.mode=off davvag-core/localhost/apps/davvag-events/bin/install-template-designer.php
```

This idempotently adds `SaveTemplate`, `TemplateWallet`, and `UnlockTemplate` grants for
`web_user`. Sysadmins retain their existing framework access. No anonymous wallet
or purchase permission is added. No event or credit schema changes are required.

## Verification

The feature checks cover design validation, raster image restrictions, shortcode
ordering/visibility, quoted prices, profile-scoped access, retries, immutable
snapshots, and actual debit/reversal/reconciliation in a random isolated datastore.
The temporary datastore is deleted after the test; real profile funds and external
providers are not used. Vue route compilation and regression checks use the installed
Vue 2.0.3. Browser visual QA could not run because the native browser-control pipe
was unavailable. Live Google Drive behavior remains subject to the existing provider
setup and verification requirements.

The 1.6.0 update adds 20 isolated PHP checks for block validation, safe server compilation, standalone greeting persistence and immutable snapshots. Eight Vue 2 DOM journeys cover separate-page navigation, greeting/blank layouts, block editing and ordering, undo/redo, save/reopen, legacy conversion and HTML downloads. Existing creator/private-copy checks run on the new editor route. All 17 route templates compile with the installed Vue 2.0.3. These checks do not substitute for live browser layout inspection.
