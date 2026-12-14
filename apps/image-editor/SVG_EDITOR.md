# SVG Editor 1.0.0

App code and installation directory remain `image-editor`. The launch title is
**SVG Editor**. Open `#/app/image-editor` or `#/app/image-editor/svg`.
The previous image design dashboard is available at `#/app/image-editor/designs`;
its editor, templates, fonts, AI generation and settings routes remain available.

## Workspace

- Native SVG artboard, original element hierarchy, groups, attributes, IDs,
  classes, text, embedded raster images, gradients, masks, clipping paths, symbols,
  static SVG filters and self-contained styles. Import never rasterizes vectors
  or passes the whole document through Fabric/Paper serialization.
- Rectangle, ellipse/circle, polygon, star, line, text, freehand, pen and smooth
  Bézier drawing. Enter finishes a pen path; Shift+Enter closes it.
- Select, Shift-select, marquee, Alt-click into nested groups, move, four resize
  handles, rotate handle, incremental numeric rotation/scaling/skew, flip, copy,
  cut, paste, duplicate, delete, group, ungroup, align, distribute and stacking.
- Searchable nested layer tree, visibility, locking and element names. Drag a
  layer onto another to reorder; Alt-drop onto a group to reparent while retaining
  its visual transform. Locked parents protect their children.
- Solid fills/strokes, linear/radial gradients, opacity, stroke dashes/caps/joins,
  shadow/blur filters, SVG attribute editing, global attribute/inline-style color
  replacement, sampled object colors, saved palettes and local style presets.
- Explicit shape-to-path conversion and Boolean union, subtraction, intersection
  and exclusion use pinned local Paper.js. Select a path and use A to edit anchors
  and Bézier handles; double-click a curve to add an anchor, Delete removes it.
- Canvas size, viewBox, transparency, zoom, pan, measured horizontal ruler,
  optional grid, guides and snapping to object/canvas edges and centers.
- Scoped light/dark themes, independent panel scrolling, collapsible timeline,
  mobile Layers/Inspector buttons, keyboard shortcuts and dialog focus handling.
- Source editor with XML highlighting, validation and explicit Apply changes.
  Invalid XML leaves the working illustration intact. Visual edits synchronize
  into the source panel until the user starts editing source.

## Animation assets

Use named groups as parent rigs and independently named components as children.
The Motion inspector edits IDs, names, classes, animatable/static/rig/joint roles,
joint names, tags, descriptions, custom animation JSON, root-coordinate pivots,
rotation limits and movement-offset limits. O places a pivot on the canvas.
Reusable symbols create shared `<use>` instances that can be duplicated.

The timeline supports position offsets, rotation, scale, opacity, optional fill
color and compatible path data, with linear/ease-in/ease-out/ease-in-out easing.
Choose a time with the scrubber, enter values in Motion and add a keyframe.
Selecting a diamond loads its values; adding at the same time updates it.
Remove keyframe deletes the frame at the playhead. Duration is 0.1–120 seconds;
looping, play, pause, stop and scrubbing are available. Stopping restores original
artwork attributes; saving/exporting also exits preview first.

Animation metadata lives as JSON in `<metadata data-svg-studio="1">`:

```json
{"version":1,"duration":4,"loop":true,"tracks":{"arm":[
  {"time":0,"values":{"x":0,"y":0,"rotation":0,"scaleX":1,"scaleY":1,"opacity":1},"easing":"ease-in-out"},
  {"time":2,"values":{"x":0,"y":0,"rotation":45,"scaleX":1,"scaleY":1,"opacity":1},"easing":"ease-in-out"}
]}}
```

Validation reports missing/duplicate/invalid IDs and unresolved references. Assign
IDs repairs missing/duplicate IDs, but a duplicate ID's ambiguous existing
references still need human review. ID edits update direct local references and
the associated animation track.

## Import, save and export

**Import SVG** opens local SVGs or `.svg-project.json` backups. **Asset Library**
opens the existing authorized picker and downloads the acquired SVG original
through the library endpoint using the current session. Import replaces the
current document after an unsaved-work check. PNG/JPEG/WebP designs remain
available through Image designs.

Save/autosave use the `svg-api` DAVVAG service and service-only tenant schema
`svg_editor_document`. Records belong to the authenticated active profile; browser
owner fields are never accepted. CSRF protects writes, and conditional SOSSData
updates enforce revision conflicts. Open project lists only the current profile's
saved SVG documents, with 30-item pagination. The schema is created by the existing
datastore adapter on first use. No parallel PHP entry point is introduced.

Local recovery is separated by origin and profile. A failed account save retains
the local copy. Reopening the workspace offers recovery before replacing it.
Undo/redo holds up to 80 SVG states in the current session. Quota failures ask
the user to save/export rather than claiming successful recovery.

Export choices:

| Format | Contents |
| --- | --- |
| Standard SVG | Vector artwork without the studio timeline metadata |
| Optimized SVG | Standard SVG with comments, titles and descriptions removed |
| Animation-ready SVG | Vector hierarchy, IDs, data properties and timeline JSON |
| Animated SVG | SMIL transform/opacity/color/compatible-path animations |
| Selection SVG | Selected subtrees, ancestor transforms and shared definitions |
| PNG | Current static artwork, transparency or chosen canvas background, 1–4× |
| JSON manifest | Hierarchy, attributes, bounds, pivots and animation data |
| Project backup | Title and complete editable SVG in a versioned JSON envelope |

Publish to Asset Library reuses `asset-picker.publish`, including its licensing,
rights attestation, category, tags and pricing form. Publication success is shown
only after its completion callback. The library accepts static SVG/PNG; animated
SVG and JSON formats are local downloads. Library SVG validation now retains
static filters, classes, data attributes, text-only metadata and safe styles,
while continuing to reject scripts, SMIL, external resources and HTML.

## Boundaries

- Imported SVG is validated, not arbitrary HTML. Scripts, event attributes,
  foreignObject, external images/fonts/styles, entities and processing instructions
  are rejected. The live artwork is isolated in a scriptless iframe with a
  restrictive CSP. SVG and project imports/account storage are limited to 5 MB,
  10,000 elements and 60 levels. PNG export is limited to 40 megapixels.
- Font names remain references in SVG. Bundled regular DejaVu Sans is loaded from
  the existing image editor resources. Outline text supports one regular line of
  that face without tspans, custom spacing or textLength. Other imported font
  families can use system fallbacks; inspect rendering before raster export.
- Morphing requires matching path commands and point counts. Unmatched paths hold
  their previous shape. The preview uses simple easing polynomials; exported SMIL
  uses corresponding CSS cubic curves, so timing can differ slightly.
- Boolean operations explicitly replace selected simple shapes with the result
  path and use the first shape's fill. They do not Boolean arbitrary groups/text.
  Complex group compositing/filter effects may need source-level adjustment after
  ungrouping. Global color replacement covers attributes and inline styles;
  stylesheet-defined colors remain editable in source.
- The joint/rig fields describe asset structure; this is not an inverse-kinematics
  solver. Imported SMIL is retained but paused in the artboard. The timeline edits
  studio metadata, not an arbitrary imported animation program.
- Optimized SVG is a conservative metadata/comment cleanup, not an SVGO geometry
  minifier. Existing SVG path data and vector quality are retained.

## Validation

From the framework root:

```powershell
C:\xampp\php\php.exe -d xdebug.mode=off davvag-core\localhost\apps\image-editor\tests\svg_studio_test.php
C:\xampp\php\php.exe -d xdebug.mode=off davvag-core\localhost\apps\image-editor\tests\svg_library_compat_test.php
C:\xampp\php\php.exe -d xdebug.mode=off davvag-core\localhost\apps\image-editor\tests\svg_studio_datastore_test.php
```

The datastore test creates a fresh random fixture database, refuses to reuse any
existing database and drops only the database it created. It does not edit active
projects. `tests/svg_studio_test.html` is a browser fixture using the installed
Vue/Paper/OpenType runtimes and mocked account/picker calls. It covers actual SVG
geometry, hierarchy, preview restoration, source errors, recovery, publishing
contracts, transparent raster rendering and responsive layout. No actual library
asset is purchased or published by the browser fixture.

Third-party versions and licenses are in `components/svg-studio/vendor/README.md`.
