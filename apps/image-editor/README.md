# SVG Editor 1.0.0

Native SVG editing and animation asset preparation now open at `#/app/image-editor`.
Import original vectors from **Asset Library**, edit paths and component hierarchy,
prepare motion metadata/keyframes, then export SVG/animated SVG/PNG/manifests or
publish static SVG/PNG through the existing library form.

See [SVG_EDITOR.md](SVG_EDITOR.md) for the workspace guide, supported features,
format boundaries, storage contract and tests. The prior image-design workspace
remains at `#/app/image-editor/designs`, with existing projects and tools.

## Legacy image editor documentation

# DAVVAG Image Editor

Version 0.2.0 starts Phase 2 while preserving the secure Phase 1 editor for
thumbnails, posters, social graphics, and reusable tenant templates.

Version 0.2.1 keeps the templates compatible with the dock's Vue 2.0.3 runtime.
It fixes the null multi-selection render error in the editor and restores the
My Designs loading/empty/results branch so returned projects render correctly.

Version 0.2.2 adds a per-page Transparent background checkbox under Tools.
The editor shows a checkerboard behind transparent areas. Transparency is retained
in saved revisions, undo/redo, duplicated pages, and PNG/WebP exports. JPEG exports
composite transparent areas onto white.

## Asset Library integration (0.2.3)

The Tools panel can import free or acquired images through Asset Library's reusable
picker. SVG originals remain vectors in the library and become raster image layers
in the editor. Export supports standalone SVG with embedded image resources and a
Publish to library action for PNG, SVG, JPEG or WebP exports. The publishing popup
collects title, description, category, tags, license and free/credit pricing.
Custom fonts are retained by name in SVG; they are not embedded or outlined.

## AI SVG generator and responsive tools (0.3.0)

- The editor measures the space below the dock header. Tools and properties scroll
  independently; mobile has a horizontal tools strip and a Properties toggle.
- Controls consume the CMS v7 theme tokens, with scoped fallbacks for the admin dock.
- Administrators open **Image Editor → Settings** (`#/app/image-editor/settings`) and map a saved agent. The model
  and credentials remain managed in AI Agent Creator. Choose a model that writes
  SVG, and enable image input for reference-image requests.
- In a design, open **AI SVG generator**, enter a prompt, optionally select a PNG,
  JPEG or WebP reference (5 MB maximum), and generate. Preview/download the static
  SVG or add it to the current page as a raster image layer. SVG paths are not
  individually editable in the current document format. Download the original SVG
  to retain vectors; generated originals are not saved as project attachments.
- Mapping is tenant-wide at `data/image-editor/settings.json`. Saving and agent
  discovery require administrator access. Generation requires ownership of an
  active design; caller-supplied agent codes and profile IDs are not accepted.
- The shared AIAgent runtime handles providers and multimodal input. Static SVG
  validation rejects scripts, external resources, embedded images and animation
  before the browser receives any markup. Each generation uses an independent
  app-scoped conversation to avoid carrying old image references into later runs.

## Phase 2 slice: pages and versions

- Designs can contain up to 30 same-size pages, with a maximum of 500 elements
  per page and 2,000 elements across the document.
- Users can add, duplicate, delete, reorder, and switch pages. Page deletion is
  recoverable through session undo until the editor is closed.
- Revision persistence now writes and verifies every page in an immutable
  revision, and asset/font authorization scans every page.
- The editor exposes named versions, lists immutable revision history, and
  restores a selected revision by creating a new completed restore revision.
- Raster export currently downloads the active page. All-page PDF export remains
  a later Phase 2 slice.

## Included in the first working slice

- DAVVAG app routes for projects, editor, template gallery, fonts, and admin tools.
- Fabric.js 7.4.0 runtime vendored locally with its MIT license.
- Single-page canvas editing: text, rectangles, ellipses, triangles, lines, images,
  selection, move/resize/rotate, alignment, layer ordering, locking, hiding,
  duplication, background color, zoom, undo, and redo.
- Versioned and normalized JSON documents persisted as immutable revisions.
- Owner-scoped projects and assets, tenant template publishing, soft lifecycle states,
  optimistic save conflict detection, and idempotent save keys.
- PNG/JPEG/WebP image validation and protected media access.
- Built-in DejaVu Sans plus private or tenant TTF/OTF uploads, server-side font
  inspection, licensing attestation, approval workflow, and dynamic FontFace loading.
- PNG/JPEG export at 1x, 2x, and 3x after document fonts are ready.

## Remaining work

- Generate stored project/template preview thumbnails after saves and publishes.
- Add visual crop-box handles and additional non-destructive image filters beyond
  the current crop offsets, brightness, and grayscale controls.
- Add WOFF/WOFF2 parsing; the first slice intentionally accepts TTF and OTF only.
- Add copy/paste across pages, grouping, distribution, gradients, shadows, masks,
  richer filters, PDF export, brand libraries, favorites, and richer search.
- Run datastore migrations and browser-level tenant integration tests in a configured
  DAVVAG environment.

## Validation

From the repository root:

```powershell
C:\xampp\php\php.exe davvag-core\localhost\apps\image-editor\tests\document_rules_test.php
node davvag-core\localhost\apps\image-editor\tests\workspace_render_test.js
C:\xampp\php\php.exe davvag-core\localhost\apps\image-editor\tests\svg_generator_test.php
```

Open `tests/transparency_test.html` in a browser to check real Fabric canvas alpha, page/history round trips, PNG/WebP pixels, JPEG compositing, and export cleanup.

The app's schema files are service-only. All reads and writes go through the app
service and are authorized against the current DAVVAG profile.


For browser regression checks, serve the tenant `apps` directory locally and open
`image-editor/tests/editor_ui_test.html` (also at a 390 px viewport with `?dark`)
and `image-editor/tests/settings_ui_test.html`. These fixtures use the
installed Vue/Fabric runtimes and mocked services; they do not call a provider or
save active tenant data. An authenticated tenant/model smoke test is separate.

Version 0.3.1 moves the mapping screen under Image Editor and adapts raw Webdock
then/error service calls at the screen boundary. The old settings-app URL redirects
to the nested route. Run `node tests/settings_service_test.cjs` for the raw-service
contract and route-registration regression checks.

## Unlimited-SVG on LM Studio (0.3.2)

Unlimited-SVG is an image-to-SVG model. Mapping it enables reference-required mode
in the generator; prompt-only artwork needs a general instruction model that can
write SVG. The runtime sends a single user message containing the image followed
by ` SVG:`, without chat/profile/history instructions. For this request only it
uses image input, temperature 0, at least 12,288 output tokens (up to 30,000), and
a 180-second timeout. Saved agent settings and other agent calls are unchanged.
Ensure LM Studio has enough context for the image plus the requested output.

Complete SVGs may be extracted from surrounding prose and receive an omitted
namespace. OCR metadata is removed. Local `<use>` references are validated for
missing IDs, cycles and excessive expansion; external references remain blocked.
Fragments and token-limited completions are rejected with specific errors.

Run `php plugins/AIAgent/tests/run.php` from the tenant directory for shared runtime
checks. Open `image-editor/tests/editor_ui_test.html?vector` for the image-required
UI regression fixture. The model card is at
https://huggingface.co/markldn/Unlimited-SVG-GGUF.

## Independent text and image modes (0.4.0)

In Image Editor → Settings, map **Text to SVG** to a text instruction agent and
**Image to SVG** to Unlimited-SVG or another agent with image input enabled. Select
which mode opens by default. Either mapping can be disabled independently. The
editor has a mode switch, retains both inputs, and sends only the selected mode's
input to its agent. Image instruction agents receive an optional prompt alongside
the image; Unlimited-SVG traces the image using its dedicated input format.

Settings now use `version: 2`, `textAgentCode`, `imageAgentCode` and `defaultMode`.
A previous single-agent mapping is interpreted without rewriting the file: an
Unlimited-SVG mapping is retained for images, while a text agent is retained for
text (and for images if image input is enabled). Saving writes the new format.
The `GenerateSvg` payload accepts `mode: "text"` or `mode: "image"`. Agent codes
and profile identity are always selected on the server.

The shared runtime now preserves complete inline media references instead of
applying a 50,000-character prompt limit. This fixes larger valid image files
being rejected by local model decoders. Actual decoded byte sizes enforce the
existing 10 MB runtime attachment cap; the editor retains its 5 MB image cap.
SVG requests allow 180 seconds for local model loading and generation.

Validation includes both per-mode settings, migration and authorization checks,
raw Webdock service contracts, mobile mode switching and payload isolation, and
media larger than 50 KB. The long-image regression also rejects understated
attachment sizes that exceed the real byte limit.

Version 0.4.1 shows the selected agent's real output limit in the generator,
recognizes Gemini MAX_TOKENS in addition to OpenAI length stops, and explains
which runtime setting controls truncation. Asset prompts request concise artwork
without invented UI, captions or backgrounds; transparent areas remain unpainted.

Version 0.4.2 decouples generated image sizing from the editor canvas. Optional
image width/height inputs start blank. Text generation sends no default dimensions;
image generation uses server-validated reference dimensions when no override is
provided. Explicit sizes require both values (1–8192 pixels per side, 40 megapixels
maximum). Output SVG width/height follow that image size while its vector viewBox
is retained. Unlimited-SVG keeps its dedicated image-plus-SVG task protocol.

Version 0.4.3 adds **Publish to Asset Library** directly below the generated SVG
preview in either generation mode. It opens the existing library publishing form
with the original vector SVG, a suggested title and the generation brief. Users
complete category, tags, license, pricing and rights attestation in that form.
Successful publication is announced in the generator; cancelling or an opening
failure retains the generated SVG and preview. Publishing does not require adding
the artwork to the canvas or exporting the design.
