# 0028: API-only authentication: `api` is the only guard and the default

Date: 2026-12-03. Decided by the owner (option أ, his words: "yes, remove web, make it api for everyone").

Decision: v2 is API-only. `config/auth.php` declares a single guard, `api` (driver `sanctum`,
provider `users`), and `auth.defaults.guard` is `api`. The `web` session guard is removed.

Why: every surface in v2 is an API endpoint authenticated by a Sanctum bearer token. The `web` guard was
skeleton leftovers: nothing in the app, the routes or the tests used a session login. Keeping a default guard
nothing authenticates with is a trap, because `auth()->user()` silently resolves the wrong guard.

Deliberate deviation from legacy: legacy `packages/marvel/config/auth.php` lines 38-52 declare `web`, `api` and
`sanctum`, with `web` as the default. This ADR changes that on purpose. It is the only place so far where v2
does not copy legacy configuration verbatim.

Two framework details make the removal non-obvious, both handled here:
- Laravel re-merges the framework's own `auth.guards` into the app config
  (`LoadConfiguration::mergeableOptions()`), so deleting the `web` block from `config/auth.php` alone is not
  enough: the session guard comes back. It is declared as `'web' => null`, which wins the merge, and
  `Auth::guard('web')` then throws "Auth guard [web] is not defined".
- Sanctum checks `config('sanctum.guard')` for a session user before it looks at the bearer token
  (`Laravel\Sanctum\Guard::__invoke`), and its package default is `['web']`. `config/sanctum.php` now sets
  `'guard' => []`, so every request is authenticated by its token only.

What stays parity:
- `api` keeps driver `sanctum` and provider `users`, which is what spatie/laravel-permission resolves roles and
  permissions against (`roles.guard_name = 'api'`, `User::$guard_name = 'api'`), and what `Role::users()` uses to
  find the user model.
- Every protected route still uses the `auth:sanctum` middleware string, exactly as legacy.
- The `sanctum` guard name still exists at runtime: `laravel/sanctum` registers it in
  `SanctumServiceProvider::register()`, so it does not need to be declared in `config/auth.php`. Its provider is
  `null` there, which is fine: the guard resolves the user from the token, never from the provider.

Consequences:
- No session-based authentication. A future web or session feature needs its own decision and guard.
- `auth()->user()` and `Auth::user()` resolve the `api` guard; inside a request that ran `auth:sanctum`, Laravel's
  `Authenticate` middleware calls `shouldUse('sanctum')`, so the resolved user is the token's user either way.
- Role and permission checks stay on the `api` guard; nothing may create roles or permissions with another guard.
- Pinned by `tests/Feature/Foundation/AuthGuardsTest.php`: default guard, no `web` guard, `api` driver and
  provider, the package-registered `sanctum` guard, an empty `sanctum.guard` list, a protected route
  authenticating through `auth:sanctum`, and `Role::users()` resolving through the `api` provider.

Alternative rejected: keep legacy's `web` guard as the default (option ب). That is what legacy has, but it is a
session guard nothing uses in an API-only service.
Alternative rejected: keep all three guards as legacy does (option ج). Same trap, more config.
