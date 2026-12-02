# Enums keep bensampo/laravel-enum for parity

Legacy pins `bensampo/laravel-enum` 6.6.4 (`packages/marvel/composer.json:27`) and its `Role`, `Permission` and `UserType` enums extend `BenSampo\Enum\Enum`. The owner chose option A on 2026-12-02 (7:52 PM relay): keep the package for parity instead of rewriting the enums as native PHP enums. Recorded by the agent from the owner's relayed answer.

Installed version: 6.14.1, the newest 6.x, verified installable on Laravel 13. The three enums are namespace-swapped copies of the legacy files, so `Permission::VIEW_USERS` and friends behave exactly as legacy, including `getValues()` which `PermissionSeeder.php:734` calls.

Consequences:

- New enums introduced in later modules follow the same base class for consistency within this codebase.
- A move to native PHP enums remains a Phase 2 option; it is a deliberate deviation from legacy and was not taken.
