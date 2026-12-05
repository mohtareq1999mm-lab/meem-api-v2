# M8: Site reviews (admin moderation, storefront list, authenticated store)

Closes #102. Module: `Modules/Cms`.

## Routes ported (6)

Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `Rest/Routes.php` lines 245-248: `GET site-reviews` (`view-site-reviews`), `GET site-reviews/{id}` (numeric), `PATCH site-reviews/{id}/approve` (`approve-site-reviews`), `PATCH site-reviews/{id}/reject` (`reject-site-reviews`).
Storefront (`api` + `throttle:public-api`, `v1/general`), `routes/api.php` line 129: `GET site-reviews`.
Authenticated (`api` + `auth:sanctum` + `throttle:authenticated`, `v1/general`), line 331: `POST site-reviews`.

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/SiteReview.php`, `Enums/SiteReviewStatus.php` | `app/Models/SiteReview.php`, `app/Enums/SiteReviewStatus.php` |
| `Services/SiteReviewService.php` | `app/Services/SiteReview/SiteReviewService.php` |
| `Http/Controllers/SiteReviewController.php`, `General/SiteReviewController.php` | `packages/marvel/src/Http/Controllers/SiteReviewController.php`, `app/Http/Controllers/Api/General/SiteReviewController.php` |
| `Http/Requests/CreateSiteReviewRequest.php` | `app/Http/Requests/SiteReview/CreateSiteReviewRequest.php` |
| `Http/Resources/AdminSiteReviewResource.php`, `General/SiteReviewResource.php` | `app/Http/Resources/SiteReview/` |
| migration 000013 | `2026_08_10_000001_create_site_reviews_table.php` |

## Deviations

1. **S1: demo `SiteReviewSeeder` and factory not ported.** They create fake customers and reviews for local demos; no route behavior depends on them. Flagged for the final report.
2. Controllers extend `CoreController` (v2 base providing `middleware()`).

## Pinned legacy quirks

- Store: 201, always pending, public resource never exposes status.
- Admin index: `limit` clamped 1..100 (default 15), `status` filter only for known values (`all` or unknown means no filter).
- Approve/reject only transition from pending; anything else answers 404 `SITE_REVIEW_NOT_FOUND`.
- Moderation flushes the `site_reviews` cache tag; the storefront list is cached per URL.
- Admin show/approve/reject ids are numeric only (`whereNumber`).

## Verification

`tests/Feature/Cms/SiteReviewRoutesTest.php`.
