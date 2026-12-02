# Repositories use a thin Eloquent base, not prettus/l5-repository

Legacy pins `prettus/l5-repository` 2.9.0 (`packages/marvel/composer.json:23`) and every repository extends its `BaseRepository`. Asked what each package is for, the owner chose option B on 2026-12-02 (7:52 PM relay): drop prettus and use a thin repository on plain Eloquent, with tests pinning the legacy search/filter/orderBy behavior. Recorded by the agent from the owner's relayed answer.

What the legacy accounts code actually used prettus for (read 2026-12-02):

- `UserRepository` extends `Marvel\Database\Repositories\BaseRepository`, which extends `Prettus\Repository\Eloquent\BaseRepository` and mixes in `CacheableRepository` plus small helpers (`findOneByField`, `findOneWhere`, overridden `find`/`findOrFail`).
- `UserController::index()` calls `$this->repository->with(['permissions'])` then chains `where`/`onlyTrashed`/`orderBy`/`paginate($limit)->withQueryString()`, which prettus forwards to the Eloquent builder via `__call`.
- `UserRepository::boot()` pushes prettus `RequestCriteria`, which auto-applies `?search=` against `$fieldSearchable` (name, email). The controller also applies its own explicit search on top, so the criteria is partially redundant in this flow.

Decision: `App\Repositories\Repository` is an abstract class with the smallest call surface the ported code uses: `model()`, `with()` (returns a plain Eloquent `Builder`, so the legacy controller chains stay native Laravel line for line), `find`, `findOrFail`, `create`, `findOneByField`, `findOneWhere`.

Consequences:

- No `RequestCriteria` magic: observable HTTP behavior is pinned by feature tests in the route tickets instead of reproduced implicitly.
- Legacy quirk kept deliberately: `findOneByField` ignores its `$columns` argument exactly as the legacy override does (documented in the method).
- prettus cache behavior (`CacheableRepository`) is dropped; legacy ran it on default (disabled) cache config, so no observable change.
- `prettus/l5-repository` 4.0.0 was verified installable on Laravel 13 (dry run) before the owner chose B; that option stays open if a later module needs it.
