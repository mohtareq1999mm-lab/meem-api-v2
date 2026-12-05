# M4: FAQs (admin + storefront)

Closes #98. Module: `Modules/Cms`.

## Routes ported (7)

Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), legacy `packages/marvel/src/Rest/Routes.php` lines 303-305:

- `PUT /v1/faqs/reorder` (`permission:update-faq`)
- `apiResource /v1/faqs` (`permission:view-faqs|create-faq|update-faq|delete-faq`, plus per-action permissions in the controller)

Storefront (`api` + `throttle:public-api`, prefix `v1/general`), legacy `routes/api.php` line 113: `GET /v1/general/faqs`.

## Port log

| v2 | Legacy |
| --- | --- |
| `Models/Faqs.php` | `packages/marvel/src/Database/Models/Faqs.php` 14-41 |
| `Repositories/FaqsRepository.php` | `packages/marvel/src/Database/Repositories/FaqsRepository.php` 14-89 |
| `Http/Controllers/FaqsController.php` | `packages/marvel/src/Http/Controllers/FaqsController.php` 34-161 |
| `Http/Controllers/General/FaqController.php` | `app/Http/Controllers/Api/General/FAQController.php` 12-38 |
| `Services/FaqService.php` | `app/Services/General/faqService.php` |
| `Http/Requests/CreateFaqsRequest.php`, `UpdateFaqsRequest.php` | same-named legacy requests |
| `Http/Resources/FaqResource.php`, `General/FaqResource.php` | `packages/marvel/src/Http/Resources/FaqResource.php`, `app/Http/Resources/Faqs/FaqResource.php` |
| migration `..._create_faqs_table` | `packages/marvel/database/migrations/2023_07_19_162433_create_faqs_table.php` |

## Deviations

1. **S1: Prettus `RequestCriteria` replaced by explicit code (ADR 0024).** The legacy repository pushed `RequestCriteria` with `$fieldSearchable = ['faq_title' => 'like']`. The port keeps the `search` query (`?search=term` or `?search=faq_title:term`, a `like %term%` on `faq_title`) inside `FaqsRepository::paginate`, and pins it in tests.
2. **S2: RequestCriteria `orderBy` / `filter` / `with` params not reproduced.** Only the controller's own whitelisted `order` + `sortedBy` apply. Prettus would order by any column passed in `?orderBy=` (an unknown column was a database error, HTTP 500). Reproducing that would also expose arbitrary-column ordering; flagged in the final parity report as the one behavior left out, for the owner to confirm.
3. **S3: service class name** `faqService` becomes `FaqService` (PSR class naming; behavior identical).

## Pinned legacy quirks

- Create returns **201**; no uniqueness rule on create, uniqueness (ignoring own id) on update.
- Default index limit 10; `order` whitelisted to id/faq_title/faq_description/status/created_at/updated_at; no default ordering.
- Show/update/delete of a missing id: the controller only catches `MarvelException`, so `ModelNotFoundException` goes to the global handler (404).
- `reorder` does **not** flush the FAQS cache tag (legacy omission, kept).
- Admin index shows localized text; show/store/update show the `{ar, en}` map (resource checks `routeIs('faqs.index')`).
- Storefront: `status = 1` only, cached per URL, text localized.

## Verification

`tests/Feature/Cms/FaqRoutesTest.php`: auth, permission gates, envelope and limit, order and search, create (201, validation, no uniqueness), update (uniqueness ignoring self), missing ids, soft delete, reorder, storefront.
