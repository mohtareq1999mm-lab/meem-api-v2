# S3: pickup locations (issue #108)

Added to `Modules/Shipping`. Admin: legacy `Rest/Routes.php` line 200 (`apiResource('pickup-locations')`, permission middleware on the group). Storefront: legacy `routes/api.php` lines 124-125 (`GET pickup-locations`, `GET pickup-locations/{id}` with `whereNumber`).

Legacy files read in full: `PickupLocationController`, `PickupLocationRepository`, `PickupLocation` model, `StorePickupLocationRequest`, `UpdatePickupLocationRequest`, admin and storefront resources, `Api/General/PickupLocationController`, `PickupLocationService`, `PickupLocationObserver`, migration `2026_07_11_000003`.

## Ported
- Admin CRUD with its legacy quirks: store answers 200, missing id gives 404 via MarvelException, `per_page` beats `limit`, `active`/`inactive` filters.
- Storefront list (active only, limit clamp 1..100, search, `default`) and active-only show.
- Model: single default invariant, replacement default on delete, soft deletes. Activity-log observer (created, updated, statusChanged, deleted, restored, forceDeleted).
- Table migration.

## Deviations
1. The Prettus repository and its RequestCriteria are dropped; the controller queries the model directly (ADR 0024). The `search` query param on admin index keeps the legacy LIKE on `store_name`; Prettus generic `orderBy`/`filter` query params are not reproduced.
2. The `orders()` relation and `orders.pickup_location_id` column arrive with Orders.
3. Storefront controller lives in the Shipping module as `GeneralPickupLocationController`.
