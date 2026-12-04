# 0044. Products: install laravel/scout and keep the Searchable trait

- Status: accepted
- Date: 2026-12-04
- Owner: answered "ب" (option B) at 11:30 PM to the Scout question, relayed by main.

## Context

The legacy `Product` model uses `Laravel\Scout\Searchable` with a hand-written
`toSearchableArray()` (id, name, name_en/ar, description, description_en/ar) and a
`shouldBeSearchable()` gate (active status and in stock). The legacy app requires
`laravel/scout` (`*`) and `meilisearch/meilisearch-php` (`^1.17`) and ships `config/scout.php`
with the driver read from `SCOUT_DRIVER` (default `collection`). v2 had neither package.

## Decision

1. Install `laravel/scout` (v2 resolves `^11.11`) and `meilisearch/meilisearch-php` (`^1.17`,
   same constraint as legacy).
2. Copy legacy `config/scout.php` unchanged. The driver stays an env choice
   (`SCOUT_DRIVER`, default `collection`; `MEILISEARCH_HOST` / `MEILISEARCH_KEY` for Meilisearch),
   exactly as legacy. No driver is forced in code.
3. `Product` keeps `Searchable`, `toSearchableArray()` and `shouldBeSearchable()` as legacy.

## Consequences

- Tests run on the `collection` driver; no external search service is needed in CI.
- Production picks Meilisearch (or any driver) through env, as before.
- The public products read (K6b) can use Scout search the way legacy `ProductService` does.
