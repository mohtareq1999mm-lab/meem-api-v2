# HasCache and FrontendResource are ported from the legacy app tree

Status: accepted. The owner answered "اعمل نفس الي هناك وحدث" (do the same as the legacy there and update), relayed 2026-12-03 1:23 PM: option أ, legacy parity.

The first module 2 controller (`CountryController`, legacy `packages/marvel/src/Http/Controllers/CountryController.php`) uses `App\Traits\HasCache` and `App\Enums\FrontendResource`. Both live in the legacy application tree, not in `packages/marvel`, and v2 had neither. Roughly twenty later legacy controllers use the same pair (banners, sliders, settings, catalog, products, faqs, content pages), so whatever is decided here is reused by every remaining module.

Legacy behavior read 2026-12-03:

- `HasCache::remember($tag, $key, $data, $ttl = 4h)` appends `|lang:<locale>` to the key, then uses `Cache::tags([$tag])->remember(...)`, falling back to a per-tag key registry (`cache-tags:<tag>`, 90-day TTL) for stores without tag support.
- `flushTag($tag)` flushes by tag, or deletes every registered key on stores without tags.
- `FrontendResource` is a string enum of cache tag names, one per frontend surface.

Options put to the owner:

- **أ. Port both files verbatim (agent pick, implemented).** Same class names, same keys, same fallback registry, same TTL. Cache behavior matches legacy exactly, including the quirk that a write behind the controller does not invalidate the list.
- ب. Skip caching in v2 geo and currency controllers. Simpler code, but a visible behavior change (no stale-window, different query load) and every later module would have to decide again.
- ج. Reimplement the cache wrapper natively in v2 (single helper class, no enum). Cleaner naming, but every ported controller would need edits at port time, which breaks the "copy legacy as-is" rule and adds a deviation per controller.

Why أ: parity is the owner's stated approach for phase 1, and the trait is self-contained (one file, no dependencies beyond the cache facade). Improvements to the cache layer belong to phase 2.

Consequences:

- `app/Traits/HasCache.php` and `app/Enums/FrontendResource.php` are now part of v2's shared kernel, alongside `App\Traits\ApiResponse`.
- Tests pin the emulated-tag fallback (the test suite runs the `array` store, which has no tag support).
- Any future change to caching is a phase 2 change with its own ADR.
