# M5: Content pages (admin + storefront)

Closes #99. Module: `Modules/Cms`. Depends on M6 (sections, section types), merged first.

## Routes ported (9)

Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `Rest/Routes.php` lines 365-367: `POST content-pages/{content_page}/attach-sections`, `PATCH content-pages/{content_page}/toggle-active`, `apiResource content-pages`.
Storefront (`api` + `throttle:public-api`, `v1/general`), legacy `routes/api.php` lines 92-95: `GET content-pages`, `GET content-pages/{slug}`.

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/ContentPage.php` (landed in M6) | `packages/marvel/src/Database/Models/ContentPage.php` |
| `Http/Controllers/ContentPageController.php` | `packages/marvel/src/Http/Controllers/ContentPageController.php` |
| `Http/Controllers/General/ContentPageController.php` | `app/Http/Controllers/Api/General/ContentPageController.php` |
| `Http/Requests/{Store,Update}ContentPageRequest.php`, `AttachSectionsRequest.php` | same-named legacy requests |
| `Http/Resources/ContentPageResource.php` | `app/Http/Resources/Pages/ContentPageResource.php` |
| `Observers/ContentPageObserver.php` | `app/Observers/ContentPageObserver.php` |

## Deviations

None. Controller and storefront are line-for-line ports.

## Pinned legacy quirks

- Controllers extend CoreController (v2 base that provides middleware()), as the other ported controllers do.
- Admin index is fixed at 15 per page, no search or order.
- Store: 201, slug from `Str::slug(title.en)`, always active; title unique per locale, max 30.
- Update: missing id answers 404 through the controller; unique title ignores the page itself.
- Attach with an empty list detaches all sections and answers the delete message with no body data.
- Storefront: active pages with active sections, cached per URL under the content_pages tag, missing slug 404.

## Verification

`tests/Feature/Cms/ContentPageRoutesTest.php`.
