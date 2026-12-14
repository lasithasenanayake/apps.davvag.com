# Asset Library 1.1.0

Tenant application code: `asset-library`. Title: **Asset Library**.

Authenticated creators can publish SVG, PNG, JPEG and WebP assets, choose a category,
provide a name, description and search tags, and offer the original for free or for
whole credits. Listings are searchable by text/tags and filterable by category,
format and price. My uploads and My collection keep creator and buyer views separate.
The empty library contains no sample listings; browser fixtures remain outside the app.

## Open the app

- `#/app/asset-library/` — explore and search.
- `#/app/asset-library/mine` — publish, edit details, withdraw and republish your work.
- `#/app/asset-library/acquired` — acquired assets and downloads.
- `#/app/asset-library/settings` — administrator storage and commission settings.

Publishing requires a title, description, `catogory`, at least one tag, a license,
and a rights attestation. Choose an existing category or type a new one. Free
acquisition records durable download rights. Withdrawing a listing stops new
acquisitions while preserving existing buyers' files and license. An administrator
block denies the original. File content and acquired license snapshots are immutable;
metadata and prices may be edited with an optimistic revision check.

## Image Editor

Use **Asset Library** in the editor Tools panel to select and acquire an asset.
The original is downloaded only after the library authorizes access. PNG/JPEG/WebP
become private editor image assets. SVG is rasterized for the editor's current image
layer document format; its original vector file remains downloadable from the library.

The editor Export dialog includes SVG and **Publish to library**. PNG retains the
existing transparency behavior. SVG export embeds image resources so private editor
URLs cannot escape into a listing. The reusable publishing dialog opens with the
exported file and design title. SVG text retains font names; custom fonts are not
embedded or converted to outlines in this version.

## Reusable popup

Declare `asset-library` in the consuming app's `dependencies.apps` and load the
registered component through DAVVAG:

```javascript
exports.getAppComponent('asset-library', 'asset-picker', function (picker) {
    picker.open({ title: 'Choose an image' }, function (asset) {
        // asset: id, title, format, mimeType, dimensions, license, downloadUrl.
        // downloadUrl is an authenticated library endpoint, never a storage key.
        fetch(asset.downloadUrl, { credentials: 'same-origin' })
            .then(function (response) { return response.blob(); })
            .then(function (blob) { /* Import into the authorized destination. */ });
    }).catch(function (error) { /* Show error.message. */ });
});

// Publish a File exported by another app; show metadata and explicit consent first.
picker.publish(file, { assetTitle: 'My design', description: 'About this design' },
    function (publishedAsset) { /* Publication completed. */ });
```

The popup includes search, purchase confirmation, download rights and the same upload
form. It does not auto-purchase when opened. For server consumers, declare local
plugin `davvag-assets` and include `/davvag-assets/davvag-assets.php` in the service
descriptor. `DavvagAssetLibrary::Read($authenticatedProfileId, $assetId)` returns
authorized bytes, MIME type and an internal asset record. Do not serialize that
internal record to browsers. A consuming service authorizes its own destination.

## Credits and seller payments

`DavvagCredits::Purchase` charges the buyer, pays the seller, retains commission and
commits the acquisition receipt in one ledger transaction. Same-operation retries
cannot charge or pay twice; any receipt failure rolls back every balance change.
Buyer and seller profiles come from stored application records. Users cannot send
their own price, payout destination or commission as authority.

Administrators set commission from 0–100%, in hundredths of a percent. The default
0% pays the full price to the creator. Commission rounds down to whole credits and
remains in the credit program's `SPEND_DESTINATION` system account. The seller receives
the remainder as a non-expiring `SALE` lot in the same credit program. These are
virtual credits; the app does not provide cash withdrawals.

Purchased originals are durable acquisitions. A multi-party sale cannot use the
generic one-sided credit refund operation. Coordinated marketplace refund and
seller recovery tooling is not included in this release.

## Storage

With no configuration, files use:

```text
{MEDIA_FOLDER}/{DATASTORE_DOMAIN}/asset_library_private/
  originals/{asset-id}/{content-sha256}.{extension}
  previews/{asset-id}/{preview-sha256}.png
```

The app uses the actual configured `MEDIA_FOLDER`, not `config-temp.json`. It creates
a direct-web deny file and registers a protected-media policy denying generic
uploader access to the private namespace. Authorized library endpoints serve files.

Under Settings, choose S3-compatible storage and enter endpoint, bucket, region,
access key, secret and an optional preview CDN base URL. AWS S3, DigitalOcean Spaces
and Cloudflare R2 use the S3 API; use `auto` as R2's region. The adapter implements
[S3 Signature Version 4](https://docs.aws.amazon.com/AmazonS3/latest/developerguide/sig-v4-header-based-auth.html)
over HTTPS with path-style bucket requests. The optional CDN serves **previews only**.
Keep originals private at the bucket and CDN origin policy. An authenticated server
request fetches a paid original; no permanent original object URL is returned.
[R2 presigned URLs do not use custom CDN domains](https://developers.cloudflare.com/r2/api/s3/presigned-urls/),
so this app uses the S3 API for authorized originals separately from preview delivery.

Settings are stored in the protected tenant `global/config/asset-library.json`,
or an administrator-owned `DAVVAG_ASSETS_CONFIG_FILE` environment path. Secrets are
omitted from responses, and blank credential fields retain existing values. Earlier
storage profiles are retained for already published files. Changing settings affects
new uploads; it does not move previous assets. No cloud credentials are bundled.
Use Test saved connection after saving credentials. CDN origin policy, cache
invalidation and bucket provisioning remain infrastructure configuration.

## Services, schemas and safety

The `api` service registers Bootstrap, List, Upload, Acquire, Change, Preview,
Download, SaveSettings and TestStorage. HTTP writes require a session CSRF token.
Identity is derived through DAVVAG Auth/Profile. Administrative settings are separate
from creator operations. Storage keys and credentials never appear in normal listings.

Three service-only InnoDB schemas are included: `asset_library_asset`,
`asset_library_entitlement` and `asset_library_category`. Their JSON files declare
profile, asset and credit-transaction relationships. The entitlement's deterministic
primary key enforces one acquisition per asset and buyer. Standard reads/writes use
SOSSData; only the existing credit transaction callback uses its database adapter for
the atomic entitlement write.

Raster uploads are inspected by content and dimensions. SVG accepts a static,
self-contained subset, including paths, text, gradients and embedded validated
raster images. Scripts, HTML, animation, external resources, entities, recursive
symbol references and unsupported SVG elements fail validation. Client-generated
watermarked previews are validated as small PNGs; full originals stay private.
The application limit is 20 MB/8192 pixels/40 megapixels, further constrained by
PHP's configured upload and POST limits. Raise those server limits if needed.

Failed uploads can leave unreferenced private blobs after a storage or metadata
failure; no published record points at them. Storage lifecycle cleanup should only
remove objects confirmed unreferenced after a retention period. Existing content is
never overwritten when a user edits listing metadata.

## Verification

Run from the framework root with PHP and MySQL available:

```powershell
C:\xampp\php\php.exe -d xdebug.mode=off davvag-core\localhost\apps\asset-library\tests\rules_test.php
C:\xampp\php\php.exe -d xdebug.mode=off davvag-core\localhost\apps\asset-library\tests\integration_test.php
```

Integration tests create and remove a fresh random test database and write test
media/settings only below the framework `.tmp` directory. They never charge real
profiles or contact payment/storage providers. Test coverage includes uploads, search,
free and paid acquisitions, commission, concurrency, receipt rollback, protected
downloads, SVG rejection, moderation, CSRF, settings authorization and secret masking.
Cloud signing/configuration is tested offline; real provider credentials are required
to verify a live bucket and CDN.

## Theme-aware UI

The gallery, forms, settings and externally opened picker consume the dock's
CMS v7 background, surface, text, muted, primary, secondary, accent and font
variables, with scoped fallbacks for other docks. The app does not change the CMS
theme or its stored preference. Local foreground fallbacks preserve contrast when
an inherited on-primary or muted color is unsuitable for a selected palette.
Theme-change listeners are removed when views or popup roots are destroyed.

Collection and category buttons announce their selected state. Dialogs trap
keyboard focus, support Escape and return focus to their opener. The app header
remains removed; publishing is available in the collection toolbar/empty state,
with administrative storage settings in the collection navigation.

## Preview watermark setting

Administrators can change **Settings → Preview watermark → Watermark text** and
choose **Save settings**. The default remains `ASSET LIBRARY · PREVIEW`. Use up to
80 characters on one line. The value is validated on the client and server and
is supplied to ordinary uploaders and the reusable publishing popup through
Bootstrap. New PNG previews use the saved text, fitted to their width.

This affects newly generated previews. Existing preview files retain their baked-in
watermark, and downloadable originals are never watermarked by this feature.
Older settings files and callers that omit the field retain the existing/default
watermark. The existing administrator and CSRF checks protect changes.

## Add your own Cloudflare R2 bucket

Choose **Settings → Asset storage → Cloudflare R2 + CDN**. Enter your Cloudflare
account ID, existing originals bucket, R2 Access Key ID and Secret Access Key.
The app generates `https://<account-id>.r2.cloudflarestorage.com` and uses region
`auto`. These are R2 S3 credentials, not the Cloudflare dashboard API token string.
No buckets, domains or Cloudflare accounts are created by the app.

For private R2 storage only, leave Preview bucket and Preview CDN base URL blank.
Both original and preview objects stay in the selected bucket, and authorized
application endpoints serve them. New uploads use R2 after you save; existing
assets keep their previous storage profiles.

For CDN previews, use a **separate preview bucket** and connect a custom domain to
that bucket in Cloudflare. Enter its name and domain, such as
`https://assets.example.com`, in the app. Keep public access disabled on the
originals bucket. The app routes `previews/` objects to the preview bucket and
`originals/` objects to the private bucket. The CDN URL includes the configured
object prefix and tenant namespace; do not append the bucket name yourself.
The app rejects shared original/preview buckets when using the R2 CDN, as well as
`r2.dev` development URLs and S3 API endpoints used as CDN URLs.

Use an R2 credential with Object Read & Write permission for the selected bucket(s).
Save settings, then Test saved connection checks both buckets when separate buckets
are configured. Saved secrets remain masked. Blank secret fields retain existing
credentials when the endpoint and access key still match.

Cloudflare documents the [S3 endpoint and credential setup](https://developers.cloudflare.com/r2/get-started/s3/)
and [custom-domain caching](https://developers.cloudflare.com/cache/interaction-cloudflare-products/r2/).
Connecting a custom domain makes that bucket public, which is why originals must
not share the CDN preview bucket. Live connectivity requires credentials entered
by the administrator; integration tests use fictional settings without contacting R2.

## SVG Editor structured vectors (1.1.0)

SVG Editor now uses the existing picker to import original SVG bytes and the
existing publishing form to export static SVG/PNG artwork. SVG validation retains
classes, inert `data-*` attributes, text-only metadata, safe embedded styles and
static filter definitions, including blur and shadows. This preserves component
names, pivots, custom properties and timeline JSON for later editing. Scripts,
HTML, event attributes, external resources, SMIL and stylesheet imports remain
rejected. Animated SVG is a local export in SVG Editor.
