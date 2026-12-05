# K6d: Digital assets (7 routes)

Status: done (2026-12-05). Admin surface for product digital assets: file, external-URL, license-pool
and access-credential assets, byte-truth upload/replace pipeline, and encrypted license-key
provisioning. The entitlement management surface is K6e (5 routes).

## Routes

Legacy `Rest/Routes.php` lines 277-289, admin group (`auth:sanctum`, `throttle:admin`, `lang`),
registered after the `products` apiResource exactly as legacy orders them.

| Method | Path | Route name | Permission |
|---|---|---|---|
| GET | `/api/v1/products/{product}/digital-assets` | - | `view-products` |
| POST | `/api/v1/products/{product}/digital-assets` | `admin.products.digital-assets.store` | `create-product` |
| GET | `/api/v1/digital-assets/{uuid}` | `admin.digital-assets.show` | `view-products` |
| PUT | `/api/v1/digital-assets/{uuid}` | `admin.digital-assets.update` | `update-product` |
| DELETE | `/api/v1/digital-assets/{uuid}` | `admin.digital-assets.destroy` | `delete-product` |
| POST | `/api/v1/digital-assets/{uuid}/replace` | `admin.digital-assets.replace` | `update-product` |
| POST | `/api/v1/digital-assets/{uuid}/license-keys` | `admin.digital-assets.license-keys.store` | `manage-digital-licenses` |

`{product}` carries `whereNumber`, every `{uuid}` carries `whereUuid`, as legacy. License
provisioning is governed solely by `manage-digital-licenses` (route and controller constructor
agree): a product editor without it is rejected, a license manager without product permissions is
accepted.

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `database/migrations/*_create_digital_assets_table.php` | 1-33 | `database/migrations/2026_12_05_000010_create_digital_assets_table.php` |
| `database/migrations/*_create_digital_entitlements_table.php` | 1-30 | `database/migrations/2026_12_05_000011_create_digital_entitlements_table.php` (see S37) |
| `database/migrations/*_create_digital_asset_entitlement_table.php` | 1-23 | `database/migrations/2026_12_05_000012_create_digital_asset_entitlement_pivot_table.php` |
| `database/migrations/*_extend_digital_assets_for_multi_type_assets.php` | 1-71 | `database/migrations/2026_12_05_000013_extend_digital_assets_for_multi_type_assets.php` |
| `database/migrations/*_create_digital_license_keys_table.php` | 1-40 | `database/migrations/2026_12_05_000014_create_digital_license_keys_table.php` |
| `database/migrations/*_add_expires_at_to_digital_entitlements_table.php` | 1-18 | `database/migrations/2026_12_05_000015_add_expires_at_to_digital_entitlements_table.php` |
| `app/Enums/DigitalAssetType.php` | 1-38 | `app/Enums/DigitalAssetType.php` |
| `app/Enums/DigitalAssetCategory.php` | 1-40 | `app/Enums/DigitalAssetCategory.php` |
| `app/Models/DigitalAsset.php` | 1-81 | `app/Models/DigitalAsset.php` |
| `app/Models/DigitalLicenseKey.php` | 1-74 | `app/Models/DigitalLicenseKey.php` |
| `app/Models/DigitalEntitlement.php` | 1-112 | `app/Models/DigitalEntitlement.php` (see S37) |
| `app/Services/Digital/AssetTypeRegistry.php` | 1-330 | `app/Services/Digital/AssetTypeRegistry.php` |
| `app/Services/Digital/ExternalUrlValidator.php` | 1-229 | `app/Services/Digital/ExternalUrlValidator.php` |
| `app/Services/Digital/DigitalAssetService.php` | 1-417 | `app/Services/Digital/DigitalAssetService.php` |
| `app/Services/Digital/ItemTypePolicy.php` | 1-58 (asset half) | `app/Services/Digital/ItemTypePolicy.php` (see S38) |
| `config/digital.php` | 1-283 | `config/digital.php` (verbatim) |
| `config/filesystems.php` | 38-42 | `config/filesystems.php` `private` disk |
| `packages/marvel/src/Http/Controllers/DigitalAssetController.php` | 1-134 | `Modules/Product/app/Http/Controllers/DigitalAssetController.php` |
| `packages/marvel/src/Http/Requests/DigitalAssetCreateRequest.php` | 1-61 | `Modules/Product/app/Http/Requests/DigitalAssetCreateRequest.php` |
| `packages/marvel/src/Http/Requests/DigitalAssetUpdateRequest.php` | 1-36 | `Modules/Product/app/Http/Requests/DigitalAssetUpdateRequest.php` |
| `packages/marvel/src/Http/Requests/ReplaceDigitalAssetRequest.php` | 1-47 | `Modules/Product/app/Http/Requests/ReplaceDigitalAssetRequest.php` |
| `packages/marvel/src/Http/Requests/StoreLicenseKeysRequest.php` | 1-69 | `Modules/Product/app/Http/Requests/StoreLicenseKeysRequest.php` |
| `packages/marvel/src/Http/Resources/DigitalAssetResource.php` | 1-35 | `Modules/Product/app/Http/Resources/DigitalAssetResource.php` |

The item-type immutability guard (`App\Services\Digital\ItemTypePolicy`) returns with this ticket:
K6a dropped it because digital assets did not exist yet (K6a S15). It is wired into
`ProductRepository::updateProduct()`, the same place legacy calls it, and now refuses an `item_type`
change on a product that carries digital assets.

## Numbered deviations

| # | Deviation | Legacy |
|---|---|---|
| S37 | The `digital_entitlements` table keeps `order_id` and `order_product_id` as plain `unsignedBigInteger` columns (unique on `order_product_id`) without foreign keys to `orders`/`order_products`, because the orders module is out of scope in v2 (no such tables exist). The `DigitalEntitlement` model therefore drops `order()`, `orderItem()` and `currentAssets()`. Nothing in the routed digital surface reads them; the entitlement endpoints land in K6e. | `create_digital_entitlements_table.php` 18-19; `DigitalEntitlement.php` 55-112 |
| S38 | `ItemTypePolicy::assertChangeable()` keeps only the digital-asset half; the `OrderProduct` existence check is dropped with the orders module. This narrows K6a S15: the guard now runs on the products update path again, minus the order half. | `ItemTypePolicy.php` 23-26 |

No other strip sits inside a routed path. Two port-level additions, recorded so they are not
mistaken for silent changes:

- `config/filesystems.php` gains the legacy `private` disk (legacy 38-42). v2 rooted only `local`
  and `imports`; `DigitalAssetService::disk()` returns `Storage::disk('private')`.
- `phpunit.xml` gains `<ini name="memory_limit" value="-1"/>`. With the catalog suite at 630 tests
  the run peaks above the 128M CLI default and a worker dies mid-suite ("Premature end of PHP
  process"); the limit is a test-harness setting only.

## Pinned quirks (each covered by a test)

- `index` orders by `sort_order` then `id` and is scoped to the product in the path.
- `store` refuses a product whose `item_type` is not `DIGITAL` with 422 and
  `ERROR.DIGITAL_ASSET_INVALID_FILE`; the JSON body is `success: false`.
- FILE upload derives everything from the real bytes: the extension must be in the active registry
  surface (`pdf` only today), finfo must report an active MIME type, extension and MIME must agree
  inside one category, SOFTWARE stays refused while `digital.allow_software_assets` is false, and
  the size cap comes from the registry. The stored name is a server-side UUID, the client filename
  never reaches the disk, and `original_name` is the client name without its extension.
- The row is written inside a transaction only after the file is on disk; a DB failure compensates
  by deleting the just-written file. `delete` removes the row first and the file after commit.
- URL assets run the SSRF validator: scheme allow-list (`https`), no userinfo, blocked hostnames and
  suffixes, literal IPs must be public, hostnames must resolve and every record must be public, and
  the URL is normalized (scheme lowercased, default port dropped, fragment dropped). No local file,
  no checksum, `mime` is `text/uri-list`, `original_name` defaults to the host.
- ACCESS assets require a `secret`, stored through the model's `encrypted` cast; the response never
  serializes it. LICENSE assets are empty pool containers (`text/plain`, `License Pool`).
- `license-keys` answers counts only (`created`, `skipped_blank`, `skipped_duplicate`), skips keys
  already in the pool (decrypted comparison, case-sensitive), rejects intra-batch duplicates with a
  422 on `keys.{index}`, and refuses non-LICENSE assets. Blank-entry skipping is only reachable
  through the service (TrimStrings turns a whitespace key into a failed `required` rule first).
- `replace` only accepts a FILE asset (the FormRequest adds the error before the service runs),
  refreshes path/mime/extension/size/checksum from the new bytes, and deletes the previous file only
  after the new state is committed. `uuid`, `original_name` and `display_name` survive.
- Legacy quirk kept: `replace` ignores a `display_name` sent with the replacement, because the
  controller passes `(array) $request->validated('display_name')` into the service, which produces a
  list, so `array_key_exists('display_name', $data)` is false.
- `update` accepts `original_name`, `display_name`, `sort_order`, `status` (only `active`/`inactive`)
  and a `metadata` map; it never touches bytes or checksum.
- `show`, `index` and the write responses use `DigitalAssetResource`, which never serializes `path`,
  `disk` or `secret`; `external_url` appears only for URL assets. A non-UUID segment 404s at the
  route.
- The controller keeps the legacy constructor permission middleware next to the route gates.
- `PUT /api/v1/products/{id}` refuses an `item_type` change once the product has digital assets
  (`ERROR.ITEM_TYPE_IMMUTABLE_ASSETS`); a product without assets is still reclassifiable.

## Tests

`tests/Feature/Product/DigitalAssetTest.php` (20 tests): the 401/403 matrix on all seven routes plus
the `view-products`-only quirk, ordering and product scoping, the FILE upload contract (mime, size,
checksum, sort order, storage on the `private` disk, hidden internals), physical-product refusal,
non-PDF rejection, URL creation and normalization, five unsafe-URL cases, ACCESS secret encryption
at rest, LICENSE container creation, show without internals and the non-UUID 404, metadata update
without byte changes plus the reserved-status rejection, replacement (old file retired, bytes
refreshed, legacy `display_name` quirk), non-FILE replacement refusal, license-key accounting
(created, duplicate skip, intra-batch 422, pool-only 422, permission gate), deletion with its file,
and the item-type freeze with its no-assets control.

Full suite: 631 tests / 2233 assertions. PHPStan: no errors. Pint: clean.
