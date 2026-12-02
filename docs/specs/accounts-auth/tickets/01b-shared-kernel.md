# T1b: Shared kernel (issue: to be created after the owner approves it)

Draft status: branch `feat/t1b-shared-kernel`, no PR until the ticket is approved. Blocks T2-T11.

## What
The legacy pieces every account route depends on: message-key constants, the full message catalogue (ar, en), `MarvelException`, the `ApiRejection` contract and the JSON exception `Handler`.

## Why
Reading legacy `UserController` (T2) showed it calls global constants (`USERS_LISTED_SUCCESSFULLY`), throws `MarvelException`, and relies on the Handler for every 401/403/404/422 body. No ticket covered them.

## Alternatives
- Port constants and catalogue per ticket (only the keys each route uses). Rejected: 1021 constant lines and about 1500 lang lines are shared by all modules; splitting them invites drift from legacy.
- Not yet in this ticket (waiting for the owner's package decision): prettus repository base, MediaManager, legacy User model.

## Legacy sources read and where they went

| Legacy source | Lines | New file | Result |
|---|---|---|---|
| `app/Exceptions/Handler.php` | 1-468 (all) | `app/Exceptions/Handler.php` | same render logic and helpers; registered as the ExceptionHandler singleton in `bootstrap/app.php` |
| `packages/marvel/src/Exceptions/PickbazarException.php` | 1-52 | `app/Exceptions/MarvelException.php` | same class |
| `app/Contracts/ApiRejection.php` | 1-end | `app/Contracts/ApiRejection.php` | same interface |
| `packages/marvel/config/constants.php` | 1-1021 (all) | `app/Support/constants.php` | same defines; loaded in `AppServiceProvider::register` (legacy: `ShopServiceProvider` line 230) |
| `packages/marvel/config/shop.php` | 33-41, 58 | `config/shop.php` | keys the constants read |
| `resources/lang/{ar,en}/message.php` | all (702 / 791) | `lang/{ar,en}/message.php` | byte-identical (`cmp`) |
| `packages/marvel/src/Enums/Role.php` | 1-19 | `app/Enums/Role.php` | namespace swap only |
| `packages/marvel/src/Enums/Permission.php` | 1-525 | `app/Enums/Permission.php` | namespace swap only |
| `app/Enums/UserType.php` | 1-14 | `app/Enums/UserType.php` | same file |
| `packages/marvel/src/Http/Resources/Resource.php` | 1-21 | `app/Http/Resources/Resource.php` | namespace swap only |
| `packages/marvel/src/Http/Resources/RoleResource.php` | 1-26 | `app/Http/Resources/RoleResource.php` | namespace swap only |
| `packages/marvel/src/Http/Resources/PermissionResource.php` | 1-26 | `app/Http/Resources/PermissionResource.php` | namespace swap only |
| `packages/marvel/src/Traits/MediaManager.php` | 1-73 (all) | `app/Traits/MediaManager.php` | namespace swap + Pint style (see S7) |
| `app/Enums/QueueName.php` | 1-63 (all) | `app/Enums/QueueName.php` | byte-identical (native enum) |
| `config/queue.php` queues block | 20-37 | `config/queue.php` | same block with parity comment |
| `app/Notifications/VerifyEmailNotification.php` | 1-16 (all) | `app/Notifications/VerifyEmailNotification.php` | byte-identical |
| `config/one-time-passwords.php` | 1-75 (all) | `config/one-time-passwords.php` | namespace swap only (notification class) |
| `packages/marvel/src/Notifications/OneTimePasswordNotification.php` | 1-47 (all) | `app/Notifications/OneTimePasswordNotification.php` | namespace swap only |
| `resources/views/emails/one-time-passwords.blade.php` | all | `resources/views/emails/one-time-passwords.blade.php` | byte-identical (`cmp`) |
| `database/migrations/2026_06_01_065407_create_one_time_passwords_table.php` | 1-24 (all) | `Modules/Auth/database/migrations/` same name | line-for-line + parity comment |
| `packages/marvel/src/Database/Repositories/BaseRepository.php` | helpers only | `app/Repositories/Repository.php` | thin Eloquent rewrite per ADR 0024 (owner chose B, no prettus) |

## Deviations
- S1: `MarvelException` no longer implements the GraphQL `RendersErrorsExtensions` interface (no GraphQL here). Methods kept.
- S2: Handler: the `GuestSessionRejection` branch and the additive guest `code` key are not ported; they belong to the guest module.
- S3: `phpstan.neon` ignores three legacy-shaped findings in the Handler.
- S4: Pint style changes only (use ordering, spacing).
- S5: `bensampo/laravel-enum` kept for enum parity: legacy pins 6.6.4 (`packages/marvel/composer.json:27`); installed 6.14.1, the newest 6.x, which supports Laravel 13. The three enums extend `BenSampo\Enum\Enum` exactly as legacy.
- S6: `phpstan.neon` ignores legacy-shaped `property.notFound` / `method.notFound` findings under `app/Http/Resources/` (JsonResource magic accessors).
- S7: Pint reformatted the MediaManager trait (concat spacing, not-operator spacing, blank lines). Logic untouched; verified by diff before Pint ran.
- S8: `phpstan.neon` ignores `trait.unused` for MediaManager; controllers start using it from T2 on.
- S9: `phpstan.neon` ignores two legacy-shaped findings in `OneTimePasswordNotification` (env() call in toMail, redundant ??); ported as-is per parity.
- S10: Thin repository drops prettus `RequestCriteria` magic and `CacheableRepository` (legacy ran cache disabled); observable behavior pinned by tests per ADR 0024. Legacy `findOneByField` `$columns`-shadowing quirk kept.

## Package decisions (owner, 2026-12-02 7:52 PM relay)
- ADR 0024: no prettus/l5-repository; thin Eloquent repository (option B).
- ADR 0025: bensampo/laravel-enum kept (option A, parity); 6.14.1 installed.
- ADR 0026: spatie/laravel-one-time-passwords approved for the email OTP login; 1.1.2 installed.

## Still pending in this ticket
- Legacy User model (waiting for the scoping answer: accounts-only relations now vs full relation set).
- `App\Events\UserRolesUpdated`: constructor type-hints the User model, so it lands with the User model.

## Test types
Feature (HTTP through routes that throw each exception type: 19 cases), localization (ar/en), constants loaded, enum values and resource shape (6 cases), MediaManager unit-style cases against a fixture model with a real media table (9 cases: multi/single upload, replace, clear-then-upload, delete, no-file false paths, uuid file names), queue-name resolution and verify-email notification queue (4 cases), OTP config values + create/consume/expiry/notification end to end against the real one_time_passwords table (5 cases), thin repository behavior (7 cases). Policy mapping of spatie exceptions is inside the Handler cases.
