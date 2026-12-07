# Invitation editor and templates (1.1.0)

The editor now follows Event details ? Choose invitation ? Review & share. Dates use native date/time pickers in the selected event time zone. Hosts do not enter ISO dates or UTC offsets. Date conversion and validity checks run on the server; stored instants remain UTC. An unchanged local value retains its exact existing instant, including repeated daylight-saving hours.

Switching a design changes its visual theme without clearing names, venue, dates, address or the host's own message. The five starter designs are available for every occasion. Custom designs may be available for all occasions or a specific occasion. Colours and lettering remain host choices. Advanced activities, programme and section settings stay behind optional controls.

## Personal template builder

Signed-in creators open My templates from the event list or Template Designer inside an owned event. Choose Create a template, add a name, card body HTML and separate CSS, then save. Existing custom templates can be edited there. Saving creates a new version; it does not silently update any event's saved draft or published invitation. Select the new version and save/publish the event to use it.

Supported placeholders: `{{title}}`, `{{hosts}}`, `{{heading}}`, `{{message}}`, `{{venue}}`, `{{address}}`, `{{start}}`, `{{end}}`, `{{rsvpDeadline}}`, `{{timezone}}`. Values render as escaped text. Use `var(--accent)`, `var(--background)` and `var(--font)` so hosts can choose colours and lettering.

```html
<section class="invitation">
  <p>{{heading}}</p>
  <h1>{{title}}</h1>
  <p>{{hosts}}</p>
  <p>{{start}}</p>
  <h2>{{venue}}</h2>
  <p>{{address}}</p>
</section>
```

```css
body { margin: 0; font-family: var(--font); }
.invitation {
  min-height: 650px;
  padding: 48px 24px;
  background: var(--background);
  color: var(--accent);
  text-align: center;
  animation: welcome 1s ease both;
}
@keyframes welcome {
  from { opacity: 0; transform: translateY(16px); }
  to { opacity: 1; transform: translateY(0); }
}
```

Cards support semantic text/layout HTML and self-contained CSS, including keyframes. Scripts, event handlers, forms, embeds, navigation links, external imports/URLs, and executable CSS are rejected. Guest interactions such as RSVP remain outside the card. Cards render in an opaque-origin sandboxed iframe with scripts/network/forms disabled by CSP. Reduced-motion preferences turn off animation. Preview, host-selected themes and guest publication use the same card renderer.

The versioned library is stored only inside this app at `templates/library.json`, with a separate lock and atomic file replacement. The PHP service account needs write access to that directory. The library contains presentation content, not provider credentials or private guest data. Up to 40 custom designs and a 2 MB total version library are supported. Template HTML is limited to 24 KB and CSS to 16 KB per version. PHP DOM is required for validation.

`POST events/SaveTemplate` requires a session CSRF token and an authenticated profile. Only the creator can update an existing template. Foreign used/purchased designs require sourceTemplateId/sourceTemplateVersion and save as private, unpriced copies; privateOnly and source provenance cannot be cleared by later edits. New original designs default to private; their creator may explicitly set visibility to market. Input: optional id/version, name, occasion (`all` or an event occasion), html, css, active, and design defaults. Stale edits return CONFLICT. `GET events/Session` includes the current selectable templates, the current creator?s own private or inactive templates, and supported time zones. `SaveEvent` accepts localStart, localEnd and localRsvpDeadline as picker values (`YYYY-MM-DDTHH:mm`), timezone, templateId and templateVersion. Client HTML is never accepted as an event template snapshot.

No framework core, tenant registry or external schema files were changed for this update. Existing event records were not rewritten. Legacy published invitations without a template snapshot keep their previous header until the host saves and republishes a design.

Checks: 26 PHP date/template/security/versioning checks, 13 JavaScript editor/preview checks, the existing identity/Retry checks, syntax/resource/descriptor checks and all 14 route templates (including the three editor steps) using installed Vue 2.0.3. Browser visual inspection was blocked: the browser connector was unavailable, and automatic approval review rejected inspecting the existing Edge window because it contained unrelated signed-in pages.


## Fixed text boxes in the canvas editor

Select a text or heading layer and enable **Fixed text box** in Layer properties. Set **Text box width** and **Text box height** in canvas pixels, then enable **Wrap text within box**. Bound content such as Event: message wraps using its actual invitation message, including explicit line breaks and long words. Dragging the resize handle changes the box dimensions without changing the font size; hold Shift to keep the box proportions.

Choose **Clip to box** to keep excess text inside the fixed rectangle, or **Show overflow** to display text beyond it. Top, Middle and Bottom control vertical alignment. Increase the height or reduce the font size if clipping hides part of a message. Newly added headings and text have a fixed box; older imported and saved text stays unchanged until the option is enabled. Solid text colours and card fonts are supported; SVG gradient fills and strokes remain available on ordinary SVG text.

Save the template to retain these settings. Existing published invitations use their saved template snapshot: select the saved template version in the event editor, save the event and publish it again to update its invitation link. Updating the reusable template alone does not rewrite a published invitation.


## Invite cards and sharing

The editor review step shows a short publish/share summary and **Your invites**. **Add invite** opens a popup; standalone greetings support a personal message for each recipient, and events use the existing guest/party form. Invites appear as searchable cards with their email status, **Private link**, **Send email** and an **Options** menu. Private links open in a popup with Copy link and WhatsApp sharing. Card previews also open in a popup.

**Send all** opens a recipient review popup before queuing emails. It includes unsent invites with an email address and permission to email. Previously queued, submitted, sent, failed or uncertain sends are excluded from this bulk action; use the individual card and existing resend review for another message. Requests run sequentially and maintain the latest event revision. Partial failures appear on their invite cards, alongside a queued/failed summary. Queued means waiting for notification review/delivery, not delivered. No provider, consent or moderation policy changes are made by this UI update.


## Stable personal invitation links

**Private link**, sending email, and an explicitly authorized resend reuse the same active URL for each party or greeting recipient. Opening or copying a link does not revoke credentials, cancel queued mail, or invalidate a link already sent. The owner copy is encrypted using the shared Notifications keyring; normal event/guest/public projections do not expose it.

Existing emailed URLs are recovered from their encrypted job snapshots where available. Older manual links with only a one-way hash remain valid when a reusable owner copy must be created. Only explicit **Revoke links**, recipient removal/contact-address changes, event cancellation, or natural expiry invalidate access. Revoked links are never silently revived. After revocation/expiry, requesting Private link creates a new stable URL. Already-invalidated email links need a new owner-authorized email or the current private link.
