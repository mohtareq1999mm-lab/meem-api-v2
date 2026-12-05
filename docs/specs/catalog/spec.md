# Catalog module

Status: in progress. Spec written 2026-12-03. Scope fixed by the owner: only what the two route
files register, nothing extra (ADR 0041).

## Scope rule

The owner's constraint for this module: port only the routes registered in
`routes/api.php` (public storefront) and `packages/marvel/src/Rest/Routes.php` (admin).
Anything that is not routed there is out of scope, including the legacy shops layer: the owner
confirmed shops do not exist in the API he agreed on.

Every place where a routed controller needs something the route files do not provide is
recorded as a numbered deviation in the ticket that touches it.

## Routed surface

### Admin (`packages/marvel/src/Rest/Routes.php`)

| Group | Routes | Legacy lines |
|---|---|---|
| Brands CRUD | 5 | 171 |
| Brands reorder | 1 | 170 |
| Brands import/export | 10 | 160-169 |
| Categories CRUD | 5 | 197 |
| Categories feature toggle | 1 | 184 |
| Categories bulk-delete trio | 3 | 195-197 |
| Categories import/export | 9 | 185-193 |
| Attributes CRUD | 5 | 204 |
| Products CRUD | 5 | 275 |
| Products bulk-delete + delete-all | 2 | 260-261 |
| Products import/export | 11 | 264-274 |
| Products digital assets (product-scoped 2, by uuid 4, license keys 1) | 7 | 278-289 |
| Digital entitlements | 5 | 292-296 |

### Public (`routes/api.php`, prefix `v1/general`)

| Group | Routes | Legacy lines |
|---|---|---|
| Categories read | 2 | 69-70 |
| Brands read | 3 | 72-74 |
| Products read | 2 | 102-103 |

**Total: 76 routes** (69 admin + 7 public): brands 16, categories 18, attributes 5, products 30 (CRUD 5, bulk 2, import/export 11, digital assets 7, entitlements 5), plus 7 public reads.

Out of scope because they belong to other modules, even though they are routed: flash-sale
product endpoints (Rest 301, api 107-109), product reviews (api 325-326), google-ads
(api 395-400), dashboard analytics (Rest 434, 439, 441), the commented-out `attribute-values`
resource (Rest 205) and the commented-out `shippings` resource (Rest 453).

## Tickets

| Ticket | Scope | Routes |
|---|---|---|
| K1 | Brands CRUD + reorder | 6 |
| K2 | Categories CRUD + feature toggle | 6 |
| K2b | Categories bulk-delete trio + file-operation foundation (done) | 3 |
| K3 | Attributes CRUD (done) | 5 |
| K4 | Brands import/export (export half done, 5 of 10 routes) | 10 |
| K5 | Categories import/export | 9 |
| K6a | Products admin CRUD + bulk-delete + delete-all (done) | 7 |
| K6b | Products public read + storefront brands-products (done) | 3 |
| K6c | Products export (done) | 5 |
| K6c2 | Products import (done, incl. sample) | 6 |
| K6d | Digital assets (done) | 7 |
| K6e | Digital entitlements (done) | 5 |

## Owner decisions (ADR 0041)

The owner delegated the five open questions to this agent ("شوف الافضل ايه"), so the answers are:

1. Order: brands, then categories, then attributes; the products decision waits until those three merge.
2. Products: when they come, port the routed methods with the non-API parts stripped (flash sale, order product, availability, product type, WMS, Prettus base class), each strip recorded as a numbered deviation.
3. Shape: one `Modules/Catalog` for brands, categories and attributes; a separate `Modules/Product` later.
4. Import/export: its own ticket per group, after that group's CRUD.
5. Media: reuse the `spatie/laravel-medialibrary` already installed in v2, with the legacy collections.

## What the routed controllers need

| Group | Tables and models | Notes |
|---|---|---|
| Brands | `brands`, `brand_product`, media library | self-contained |
| Categories | `categories`, `category_product`, media library, `App\Services\General\CategoryHierarchyService`, `Import` model + `BulkDeleteCategoriesJob` for the bulk-delete trio | the hierarchy service is a legacy service, ported as-is |
| Attributes | `attributes`, `attribute_values`, `attribute_product` | self-contained |
| Products | `products`, `product_variants`, `variations`, `attribute_product`, `brand_product`, `category_product`, `product_tag`, media library, plus what the store/update path reaches: flash sale, order product, availability, product type, WMS placement and the pricing service | the reason products get their own decision |
