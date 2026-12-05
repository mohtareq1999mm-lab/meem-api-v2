# M9: Contact inbox (public submit, admin management)

Closes #103. Module: `Modules/Cms`.

## Routes ported (8)

Public (`throttle:sensitive` + `lang`, no auth, prefix `v1`), legacy `Rest/Routes.php` lines 123-129: `POST contact-us`, `POST contacts` (alias, kept by legacy for its tests).
Admin (`auth:sanctum` + `throttle:admin` + `lang`, prefix `v1`), lines 131-134: `POST contacts/{id}/reply`, `DELETE contacts/delete-all`, `DELETE contacts/delete-all-read`, `apiResource contacts` except update and store (index, show, destroy).
Permissions (controller constructor, as legacy): index `view-contacts`; show and reply `update-contact`; destroy and delete-all `delete-contact`; delete-all-read `delete-read-contacts`.

## Port log

| v2 | Legacy |
| --- | --- |
| `Modules/Cms/app/Models/Contact.php` | `packages/marvel/src/Database/Models/Contact.php` |
| `Services/ContactService.php` | `packages/marvel/src/Database/Repositories/ContactRepository.php` |
| `Http/Controllers/ContactController.php` | `packages/marvel/src/Http/Controllers/ContactController.php` |
| `Http/Requests/ContactCreateRequest.php`, `ContactCreateReplayRequest.php` | same names in `packages/marvel/src/Http/Requests/` |
| `Http/Resources/ContactResource.php`, `ContactCollection.php` | same names in `packages/marvel/src/Http/Resources/` |
| migration 000014 | `packages/marvel/database/migrations/2026_05_09_000003_create_contacts_table.php` |
| `app/Events/ContactMessageReceived.php`, `app/Listeners/SendContactMessageNotification.php`, `app/Notifications/NewContactMessageNotification.php` | same names in legacy `app/` |
| `lang/{en,ar}/notifications.php` `admin.contact_message` | `resources/lang/*/notifications.php` lines 131-134 |

## Deviations

1. Repository replaced by `ContactService` (ADR 0024 style, same logic). The Prettus `RequestCriteria` pushed in the legacy repository is never applied because the controller queries the model directly, so nothing is lost.
2. The legacy `try/catch (MarvelException)` around store only rethrows a generic error; v2 lets exceptions propagate to the global handler. Same success and validation behavior.
3. The `fcm` channel stays the no-op driver from T7 until the Notifications module lands.
4. The `sensitive` and `admin` limiters are undefined in legacy and here, so requests pass.

## Pinned legacy quirks

- Reply sends no mail: it stores a new row copied from the original (`is_replay` and `is_read` true) and returns it.
- `show` marks the contact read (a GET with a side effect).
- Index `limit` is not clamped (default 15). Filters `read`, `unread`, `replay` are boolean and combinable. The collection carries its own `links` block.
- Delete-all and delete-all-read are bulk soft deletes.
- `is_replay` keeps the legacy spelling.

## Verification

`tests/Feature/Cms/ContactRoutesTest.php`.
