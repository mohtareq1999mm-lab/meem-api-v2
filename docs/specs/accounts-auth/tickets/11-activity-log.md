# T11: Audit: activity log (issue #16)

Status: implemented.

## What
One legacy admin route under `/api/v1`, in the `Audit` module (ADR 0018):

| Method | URL | Legacy route line | Middleware |
|---|---|---|---|
| GET | `/api/v1/logs/activity` | 143 | `auth:sanctum` + `throttle:admin` + `lang` + `permission:view-activity-log` |

Route count after this ticket: 37 of 45.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/ActivityLogController.php` | 1-70 | `Modules/Audit/app/Http/Controllers/ActivityLogController.php` |
| `Http/Resources/ActivityLogResource.php` | 1-32 | `Modules/Audit/app/Http/Resources/ActivityLogResource.php` |
| `Rest/Routes.php` | 137, 143 | `Modules/Audit/routes/api.php` |
| `resources/lang/{en,ar}/activity.php` | 1-117 | `lang/{en,ar}/activity.php` (copied verbatim) |
| `config/activitylog.php` | 1-end | `config/activitylog.php` |

## Deviations
- S38: the controller and resource live in the `Audit` module (ADR 0018); names and bodies unchanged, the
  constructor `permission:view-activity-log` middleware is kept alongside the route middleware, exactly as legacy.
- S39: `spatie/laravel-activitylog` is installed as `^5.1` (legacy pinned `*`), so the published v5 config is used
  instead of the legacy file. v5 renamed the retention key: the legacy `delete_records_older_than_days` (60) is
  set as `clean_after_days` = 60, and the legacy custom keys that v5 does not have are not carried over.
  ADR 0020 remains the decision that this package is the audit backend.
- S41: the legacy `/** @var Activity $this */` docblock is dropped from the resource (Larastan rejects it as
  `varTag.nativeType`); the resource body is unchanged and the magic attribute reads are already covered by the
  existing `property.notFound` ignore for `Modules/*/app/Http/Resources/*`.
- S40: the `activity_log` migration is published into `Modules/Audit/database/migrations` so the Audit module owns
  its own table, matching how `personal_access_tokens`, `one_time_passwords` and `password_resets` are owned.

## Legacy quirks pinned by tests
- The response is **not** the ApiResponse envelope: it is `{success, message, data, meta}` with the pagination
  meta spelled out (`current_page`, `from`, `to`, `last_page`, `per_page`, `total`), and `data` is the resource
  collection.
- Filters are `log_name`, `event`, `causer_id` and `search` (search matches `description` or `log_name`, `like`
  both sides). They apply only when the parameter is filled.
- `per_page` defaults to 15 and is taken from the request.
- Ordering is `latest()` first.
- The route needs the `view-activity-log` permission: an admin without it gets 403, an unauthenticated call 401.

## Tests
`tests/Feature/Audit/ActivityLogTest.php` (5 tests): listing with the legacy meta and resource shape, the four
filters, `per_page` pagination, 403 without the permission, 401 unauthenticated.

Line-by-line check: controller, resource, route and language files were copied from legacy and compared after
Pint; only namespaces and the config key differ.
