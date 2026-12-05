# Advanced visual card canvas (1.8.0)

Open **Create template** or **Edit template**. Choose **Open advanced canvas** to turn the current blocks into positioned text and image layers, or **Peace & Light example** to start with the supplied Christmas/Hanukkah design. Both changes can be undone. The existing block designer remains available for older cards.

The example preserves the supplied 1200 by 1500 composition, eight separate text elements, Nativity and Hanukkiah vector details, local gradients, opacity and double border. Its accessible title and description are retained. The example is bundled as typed vector data; it is not flattened into a screenshot or dependent on the original Documents folder.

## Layout and artwork

- Set the canvas width, height and background colour. Canvas dimensions range from 200 to 4000 pixels. **Fit canvas** adjusts the view; the zoom slider changes magnification without changing the saved design.
- Add headings, text, rectangles, ellipses, lines, stars, hearts or a double border. Upload JPEG, PNG or WebP images as independent layers. **Draw by hand** creates a vector stroke; its outline colour and thickness remain editable.
- Select a layer in the canvas or layer list. Drag it to move it. Shift-click selects several layers. Selecting a group in the layer list lets you drag the complete group from its artwork.
- The corner handle resizes from the layer's centre; hold Shift to retain proportions. The round handle rotates. Numeric offsets, rotation, scale and layer dimensions accept decimal measurements, including values produced by dragging. **Snap to 5 px** affects dragging and rotation snapping.
- Use **Group**, **Ungroup**, **Duplicate**, **Bring to front**, **Send to back**, **Forward** and **Backward**. Groups retain their child shapes. Hidden layers remain saved, and locked layers resist accidental movement. Ungrouping retains transforms and inherited presentation attributes; group opacity is distributed to its children.
- **Align to canvas** positions selected layers against the page edges or centres. Arrow keys nudge selected layers by one pixel; Shift uses ten pixels. Delete removes unlocked layers. Ctrl+D duplicates; Ctrl+Z and Ctrl+Shift+Z undo and redo while the canvas is focused.

The layer list includes imported groups and their individual parts. Gradients and reusable symbol definitions are retained separately from the visible layer list. Select a symbol instance and choose **Expand symbol** to turn its reused illustration into independent editable parts, such as the example's candle flames. Different shapes may share a gradient, so editing its colours changes every shape using that gradient.

## Text and colour

Select a text layer or double-click it to focus its text editor. Edit its wording, size, letter spacing, line height, alignment, weight, italic style and typeface. **Use card font** uses the built-in, system or custom font chosen under **Card appearance**. Imported text keeps its original font family until changed.

Text can be literal greeting copy or an explicit event-field binding. Dates, venues and other event fields are optional layers and can be deleted. Typography and paint changes apply to the selected unlocked layers; numeric transform controls show the primary selected layer.

Shape and text fills support solid colours, linear gradients, radial glows or no fill. Gradient stops have independent colours and opacity. Outline colour and width, corner radius, ellipse radii and image size are editable. Each layer also has overall opacity. Photos retain the existing browser resize and server image validation limits.

## Importing artwork

**Import SVG / HTML + CSS** replaces the canvas with a self-contained SVG or an HTML file containing SVG. Select the HTML and matching CSS file together to preserve the class-based presentation styles. Inline SVG styles and ordinary presentation attributes are also supported. The import can be undone.

**Add SVG artwork** adds an illustration as a movable group without replacing existing layers. Identifier prefixes keep separately imported gradients and symbols independent. Small vector icons are scaled into a usable scene before insertion.

The importer supports groups, text, paths, rectangles, circles, ellipses, lines, polygons, polylines, local `use` references, linear/radial gradients and embedded raster images. It imports the supported SVG presentation properties from CSS, rather than running a general HTML/CSS layout engine. Rich nested text spans become the containing text element's editable wording. Filters, clipping/masking, embedded HTML, scripts, event handlers and remote assets are not supported. Attach custom fonts through the font upload controls.

## Saving, previews and downloads

**Save template** retains the editable scene in the existing personal library with the same creator, private-copy and market rules. Reopening the template URL restores its layers. Published event snapshots retain their own version of the scene.

**Preview card** renders the final card. **Download HTML** produces a standalone card; **Download SVG** preserves scalable vector artwork. Embedded photos and the selected uploaded font stay with the download. Editing handles and layer identifiers used by the editor are omitted. Event activities remain live only in published event invitations.

The free-canvas document uses `builder.version: 2`; existing block documents remain version 1. The server validates the typed scene and generates SVG itself. Raw SVG pasted into the legacy HTML editor remains disallowed. Allowed properties and local references are bounded; missing references, loops, executable attributes, external URLs and invalid embedded images are rejected. Canvas scenes support up to 500 nodes and 350 KB of scene JSON, with a 500,000-character generated HTML limit to accommodate embedded photos. Larger compiled scenes report a canvas size error. Raw HTML retains its separate 24,000-character limit. Existing image, library and event aggregate limits still apply.

No schema changes or new service grants are needed for the canvas. Refresh with Ctrl+F5 to load the 1.9.5 component resources.

Published canvas invitations use the saved canvas width/height ratio for their frame instead of a fixed 720px height. Portrait and landscape cards scale to the available page width on desktop and mobile, with activities below the complete card. Tall cards scroll with the surrounding page. Legacy HTML retains its existing frame behavior. The iframe sandbox and content security policy remain unchanged.

The 1.9.4 regression checks cover native form submission with fractional image transforms and text measurements, continued scale bounds and whole-pixel canvas dimensions, and saving/reopening multiple embedded photos beyond the former 120,000-character output limit. Oversized scenes, individual images and raw HTML remain rejected. Excessive generated markup reports a specific canvas size error.

## Verification on 4 December 2026

Twenty-one isolated PHP checks cover reference fidelity, vector compilation, saved/reopened transforms, immutable snapshots, safe text and explicit bindings, and rejection of unsafe scene properties and references. Eight Vue 2 DOM journeys cover the reference editor, consecutive pointer moves across redraws, resize, drawing, layer operations, gradients, import, adding illustrations, save/reopen and both downloads. The pointer tests supply SVG geometry doubles and do not replace a real browser interaction check.

The MySQL suite also verifies that compiled SVG and its editable scene survive in a published invitation snapshot. Test databases and template libraries are isolated and removed afterward. Existing block, font, creator/privacy and event regressions remain part of verification.

Live browser inspection was attempted through native Chrome because the browser access host was unavailable. The public local dock reported an unavailable CMS configuration, and the admin dock required sign-in. No sign-in or account changes were performed; live visual layout and pointer behavior remain unverified.
