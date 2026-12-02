# T4: Users: addresses (issue #9)

Status: implemented.

## What
`apiResource('address')` (5 routes) under `/api/v1`, middleware auth:sanctum, lang, throttle:authenticated, all scoped to the caller's own `customer_id`.

## Legacy sources read

| Legacy | Lines | New file |
|---|---|---|
| `Http/Controllers/AddressController.php` | 1-end | `Modules/Users/app/Http/Controllers/AddressController.php` |
| `Http/Requests/AddressRequest.php` | 1-end | `Modules/Users/app/Http/Requests/AddressRequest.php` |
| `Http/Requests/AddressRequestUpdate.php` | 1-end | `Modules/Users/app/Http/Requests/AddressRequestUpdate.php` |
| `Http/Resources/AddressResource.php` | 1-end | `Modules/Users/app/Http/Resources/AddressResource.php` |
| `Database/Repositories/AddressRepository.php` | 1-16 | `Modules/Users/app/Repositories/AddressRepository.php` |
| `Rest/Routes.php` | 109, 114 | `Modules/Users/routes/api.php` |

## Deviations
- S19: the thin `Repository` gained `where()` (a plain Eloquent where on a fresh query). The legacy prettus `where()` kept state on the repository; the controller only chains `->get()` / `->find()` right after it, so behavior is the same.
- S20: `use Prettus ValidatorException` import dropped (unused, class removed).

## Legacy quirks pinned by tests
- `index` message is the bare key `success`, unknown to the translator, so the body message reads "Something went wrong." with `success: true`.
- `governorate_id` uses `exists:governorates,id`; the governorates table belongs to a later module, so the rule is tested with a minimal table created in the test. Null skips the rule.
- `Address::governorate()` relation is deferred (User model checklist, Governorates module).

## Tests
`tests/Feature/Users/AddressRoutesTest.php` (feature, validation, database): 401 per route, own-only list/show/update/delete, 404 for foreign, customer_id forced to the caller, validation cases, governorate rule.

Line-by-line check: files copied from legacy and compared after Pint; only namespaces, imports and style differ.

User model parity checklist: `address()` ticked (T1c); `Address::governorate()` still open.
