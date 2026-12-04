# Animated card template designer (1.4.0)

Open **Template Designer** in the Events navigation, or use
`#/app/davvag-events/template-designer`. The requested legacy spelling
`#/app/davvag-events/Templete-Desinger` opens the same page.

The designer is a personal library of created, used, and purchased templates. The invitation-selection step can browse the market. Editing another creator?s design creates a new private copy; its source and private-only status remain immutable on the server. It cannot be published or sold. A creator?s own original designs can be kept private or explicitly published to the market. Saved event snapshots keep their existing content.

## Visual editing

1. Choose a design, or select **Create a template** as a signed-in creator.
2. Set the name and occasion, choose a layout, colours, lettering and animation.
3. Upload a background image behind the card and a separate template thumbnail
   for users browsing either template gallery. Add or replace the cover and decorative icon. Images are resized in the browser;
   the server accepts only bounded JPEG, PNG or WebP images. SVG and remote image
   URLs are rejected. Embedded images need no public storage bucket.
4. Set the default opening line and message, and choose the guest shortcodes.
5. Set a whole-number credit price, with **0** meaning free, and save to the library.
   **Available in template selection** controls catalogue visibility.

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
