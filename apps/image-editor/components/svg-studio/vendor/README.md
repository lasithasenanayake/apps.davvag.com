# Local vector tooling

Paper.js 0.12.18 (`paper-0.12.18.min.js`), MIT, unmodified distribution from
https://cdn.jsdelivr.net/npm/paper@0.12.18/dist/paper-full.min.js.
Source: https://github.com/paperjs/paper.js/tree/v0.12.18.
Used for explicit path conversion, Boolean operations and Bézier anchor editing.
The editor document and renderer remain native SVG; importing a document never
passes it through Paper's scene model.

OpenType.js 1.3.4 (`opentype-1.3.4.min.js`), MIT, unmodified distribution from
https://cdn.jsdelivr.net/npm/opentype.js@1.3.4/dist/opentype.min.js.
Source: https://github.com/opentypejs/opentype.js/tree/1.3.4.
Used to outline simple text using the existing bundled DejaVu Sans face.
Both libraries load locally through the SVG component descriptor. Runtime CDN
access is unnecessary. License notices are included beside the distributions.
