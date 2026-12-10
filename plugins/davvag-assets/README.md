# DAVVAG Assets

Tenant-local reusable backend for Asset Library. Loading `davvag-assets.php` performs
no datastore or file writes. The app owns HTTP authorization, publishing UI and storage
settings. `DavvagAssetLibrary::Read($authenticatedProfileId, $assetId)` is the server
import contract; web callers must match the current profile. It verifies entitlement
and returns original bytes plus an internal record, which must not be exposed directly.

Declare `davvag-assets`, `davvag-credits`, Auth, Profile and SOSSData dependencies in
the consuming app/service. Use the registered `asset-picker` for browser integrations.
See `apps/asset-library/README.md` for picker examples, storage and license behavior.

`Rules`, `Svg`, `Settings`, `Storage`, `Data` and `Library` form the single backend
implementation used by the app. They are not generic HTTP CRUD endpoints. Original
storage locations remain internal. The media-access policy intentionally rejects all
generic uploader requests for the private library namespace.
