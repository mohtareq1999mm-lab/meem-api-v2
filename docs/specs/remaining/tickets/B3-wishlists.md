# B3 Wishlists (closes #129)

Legacy sources (read in full): `packages/marvel/src/Rest/Routes.php` 334-342,
`Http/Controllers/WishlistController.php`, `Database/Repositories/WishlistRepository.php`,
`Database/Models/Wishlist.php`, `Http/Requests/WishlistCreateRequest.php`, `Http/Resources/WishlistResource.php`,
the wishlists table in `database/migrations/2021_10_12_193855_create_reviews_table.php`.

## Routes (Marketing module, legacy admin group: auth:sanctum + throttle:admin + lang)
- `PATCH wishlists/toggle`, `GET|POST wishlists`, `GET wishlists/in_wishlist/{product_id}`, `DELETE wishlists/{id}` (owner scoped, by product id).

## Deviations
1. Prettus repository dropped (ADR 0024). Only `storeWishlist` and `toggleWishlist` are ported on the repository; the
   controller's other repository reads are written as `Wishlist` queries.
2. `Wishlist::variation()` names its foreign key `product_variant_id` explicitly. Legacy relied on the default
   (`variation_id`), a column that does not exist; the relation is unused by any route.
3. Wishlist product fan-out notification action `NotifyWishlistUsersOfProduct` and its listeners belong to B6 (notifications).
4. `in_wishlist` returns no `data` key when false (apiResponse omits falsy data), as in legacy.
5. Legacy `WishlistSeeder` and `WishlistApiTest` are not ported (seeders are not ported, see M8); the behavior is pinned in the new Pest file.

## Tests
`tests/Feature/Marketing/WishlistRoutesTest.php` (helpers `wsh*`).
