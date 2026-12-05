# K6a: Products admin (7 routes)

Status: done (2026-12-04). Option A from the owner (small tickets K6a-K6e). Scout is ADR 0044, support layer ADR 0045.

## Routes

Legacy `Rest/Routes.php` 260-261 and 275, admin group (`auth:sanctum`, `throttle:admin`, `lang`). Registered
before the apiResource, in legacy order. Note legacy `products/bulk-delete` is **POST**.

| Method | Path | Permission |
|---|---|---|
| POST | `/api/v1/products/bulk-delete` | `delete-all-products\|delete-product` |
| DELETE | `/api/v1/products/all` | `delete-all-products` |
| GET/POST/GET/PUT/DELETE | `/api/v1/products[/{product}]` | view/create/update/delete per action |

## Port log (legacy `/tmp/catch` to v2)

| Legacy source | Lines | v2 target |
|---|---|---|
| `packages/marvel/src/Http/Controllers/ProductController.php` | 98-522 | `Modules/Product/app/Http/Controllers/ProductController.php` |
| `packages/marvel/src/Database/Repositories/ProductRepository.php` | 100-670 (store, update, sync, cross-sell, variants, fetchRelated) | `Modules/Product/app/Repositories/ProductRepository.php` |
| `packages/marvel/src/Database/Models/Product.php` | 1-724 | `Modules/Product/app/Models/Product.php` |
| `Product{Create,Update}Request.php`, `BulkDeleteProductsRequest.php` | 159, 169, 28 lines | `Modules/Product/app/Http/Requests/` |
| `Http/Resources/product/ProductResource.php`, `ProductCollection.php` | 252, 30 lines | `Modules/Product/app/Http/Resources/` |
| `app/Services/Pricing/ProductPricingService.php`, `app/Services/Tax/*`, `ProductBarcodeService`, rules `ValidCrossSellIds`, `UniqueProductBarcode` | whole files | same paths in `app/` |
| Legacy migrations (marvel tables, tags, item_type, tax, variants price, barcodes, cross-sells) | | `Modules/Product/database/migrations/2026_12_04_000001_create_products_tables.php` |

## Numbered deviations

| # | Strip | Legacy |
|---|---|---|
| S13 | WMS: `locations`, `productLocations`, `validateInitialPlacement`, placement sync, variant locations | Controller 253-290, 335-345; Repository placements |
| S14 | banners, sliders: relations, request keys, sync, `banner`/`slider` list filters | Controller 183-201; Requests |
| S15 | ItemTypePolicy order/asset history check; order, fulfillment and location guards in variant replacement (tables not in v2; the digital-asset half returned in K6d, see S38 there) | Repository update; `ItemTypePolicy` |
| S16 | flash sales: relation, `flash_sale` filter, request keys, pricing leg returns null | Controller 177-182 |
| S17 | `type_id`, `shop_id`, Type/shop relations | Requests, Product model |
| S18 | **Lifted by K6b (2026-12-04).** `STOREFRONT_DISPLAY_LIMIT` lived on `ProductResource` until K6b ported ProductService; the constant is now on `App\Services\General\ProductService` and `ProductResource` aliases it | `ProductService` line 36 |
| S19 | `show` does not load `related_products`, `reviews`; reviews, wishlist, availability relations stripped | Controller 337-358 |
| S20 | Not-found maps to `MarvelException(NOT_FOUND)` (404) because `MarvelNotFoundException` is not ported | Controller 360-368 |
| S21 | Prettus base class not ported (ADR 0024 pattern) | Repository |

Request keys of stripped features are ignored, not rejected.

## Pinned quirks

- `price` is `sometimes|numeric`, so a null price is a 422 even for variable products: omit the key.
- Create requires `images`, `categories`, `in_stock`, `has_discount`.
- `products.index` is the only route where name and description collapse to the locale string.
- Bulk delete is POST. destroy-all without `confirm` is a 422 with the translated message.
- SKU is `PRD-<n>` when omitted.

## Tests

`tests/Feature/Product/ProductAdminTest.php` (25 tests): auth, permission matrix, CRUD, filters, search, bulk and
all delete with audit rows, barcodes, cross-sell, variants, item type, discount, cache flush, stripped keys.
Baseline 505 to 529 tests.
