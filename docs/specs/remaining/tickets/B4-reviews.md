# B4 Product reviews (issue #130)

Legacy sources: `packages/marvel/src/Rest/Routes.php` 240-243, `routes/api.php` 325-326, `ReviewController`, `ReviewRepository`, `Review` model, `ReviewCreateRequest`, `ReviewUpdateRequest`, both `ReviewResource` classes, `ProductService` review methods and filters (legacy 546-599), migration `2021_10_12_193855_create_reviews_table.php`.

## Routes
- Admin: `PATCH reviews/{id}/toggle-approve` (approve-reviews), `apiResource reviews` except store/update (view-contacts|update-contact|delete-contact|approve-reviews|delete-reviews). Controller keeps the legacy approve/delete permission middleware.
- Storefront (auth): `POST v1/general/products/{id}/reviews`, `PUT v1/general/products/reviews/{id}`.

## S22 restores
Reviews average/count in `ProductService` queries, rating filters and comment search, `reviews` block of `ProductResource`, `BrandService`, `FlashSaleDataService` averages (the B1 note).

## Deviations
1. Plain `ReviewRepository` (ADR 0024), only `toggleApprove` ported; `storeReview`/`updateReview` have no live route.
2. `feedbacks` and `abusive_reports` relations/accessors not ported: no live route or model in v2.
3. `ReviewApproved`/`ReviewRejected` events fire; their notification listeners go with B6.
4. `ReviewCreated` stays unported (commented out in legacy).
5. `reviews` filesystem disk added.
6. Storefront resource `is_approved` reads the `approved` column (legacy attribute did not exist).
