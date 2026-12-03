# 0027: Role display names are translated; uniqueness is per language

Date: 2026-12-03. Decided by the owner for ticket T5 (option أ, relayed through main).

Decision: role display names are stored as translations with `spatie/laravel-translatable`
(installed `^6.15`), and the "display name already taken" check uses
`codezero/laravel-unique-translation` (installed `^4.3`), exactly as legacy does.

What it means in code:
- `roles.display_name` is a plain varchar column holding a JSON object, e.g. `{"en":"Store Manager","ar":"مدير المتجر"}`.
- `Modules\Access\Models\Role` uses `HasTranslations` with `public $translatable = ['display_name']`.
- `POST /api/v1/roles` and `PUT /api/v1/roles/{id}` take `display_name` as an object keyed by language and
  validate every language with `UniqueTranslationRule::for('roles', 'display_name')` (`->ignore($id)` on update).
- `RoleResource` keeps legacy behavior: it returns `getRawOriginal('display_name')`, so the API returns the raw
  JSON string, not the translated value.
- The role `name` is derived from `display_name['en']` (lowercased, spaces to underscores).

Why: parity. Legacy `RoleAndPermissionController` validates and stores role names this way, so admin clients
already send `display_name` as an object and read the raw JSON back. Changing it now would break those clients.

Alternative rejected: keep `spatie/laravel-translatable` and hand-write the per-language unique rule
(option ب). Same storage, more code to maintain, no parity gain.
Alternative rejected: no translations at all (option ج). This would change the API shape and the stored data.

Consequences:
- Two packages added to `composer.json`: `spatie/laravel-translatable`, `codezero/laravel-unique-translation`.
- `config/permission.php` now exists and points `models.role` at `Modules\Access\Models\Role`, as legacy did,
  so every spatie role lookup returns the translatable model.
- Any code that reads `display_name` directly gets the current-locale translation; code that needs the stored
  form must use `getRawOriginal('display_name')`.
- The unique check compares inside the JSON per language, so the same English name cannot be used twice but an
  Arabic name can be reused as long as its English counterpart differs.
