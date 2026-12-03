# 0042. Catalog brands port decisions (sortable package, products strip)

- Status: accepted
- Date: 2026-12-03
- Owner: answered "شوف الافضل ونفذو" at 11:46 PM to the two K1 questions (relayed by main),
  so both picks stand.

## Context

Porting K1 (brands) surfaced two decisions the legacy code forced:

1. The legacy `Brand` model implements `Spatie\EloquentSortable\Sortable` and the repository
   calls `setNewOrder()`; v2 did not install `spatie/eloquent-sortable`, and nothing in v2 used
   it. The reorder route (`PUT /api/v1/brands/reorder`, legacy `Rest/Routes.php` line 170) is
   routed, so it is in scope.
2. The legacy brand store/update/show load the `products` relation, the create/update requests
   validate `products`, and `BrandResource` renders a products block. Products are K6.

## Decisions

1. **Sortable: install the package.** `spatie/eloquent-sortable ^5.0` is added to
   `composer.json` (legacy pinned `"*"`). The model keeps `SortableTrait`, the `$sortable`
   config (`order` column, `sort_when_creating`) and the repository keeps `setNewOrder()`, so
   ordering behaviour is the legacy behaviour, including `order` being assigned on create.
2. **Products: strip now, restore with K6.** The `products()` relation, the `products` /
   `products.*` request rules, the `products()->sync()` calls, the `load('products')` calls and
   the products block of the admin resource are not ported yet, and the storefront
   `GET /api/v1/general/brands-products` route is not registered. All of it is recorded as
   deviation S2/S3 in `docs/specs/catalog/tickets/K1-brands.md` and comes back with K6.

## Consequences

- One new runtime dependency in v2, used only by catalog models for now.
- Brands are fully usable through their own routes; anything that lists products through a
  brand answers 404 (storefront) or simply omits the `products` key (admin) until K6.
- Brands import/export (legacy `Rest/Routes.php` lines 160-169) stays out of K1 and lands as K4,
  as ADR 0041 sequences it.
