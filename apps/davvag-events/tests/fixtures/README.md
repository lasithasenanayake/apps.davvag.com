# Synthetic font fixtures

`fonts.json` contains original minimal TTF, OTF, WOFF and WOFF2 fonts with `.notdef`, space and a rectangular A glyph. No third-party font artwork is included. They were generated for these tests with FontTools FontBuilder, using unrestricted embedding, and Node's Brotli encoder for the untransformed WOFF2 container. They exercise container validation and embedded-font rendering without depending on installed system fonts or network downloads.
