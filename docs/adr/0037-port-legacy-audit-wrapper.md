# The legacy App\Audit wrapper is ported as-is

Status: accepted. The owner answered "اعمل نفس الي هناك وحدث" (do the same as the legacy there and update), relayed 2026-12-03 1:23 PM: option أ.

The currency services write their audit trail through the legacy `App\Audit` layer: `ActivityAuditService` (the canonical writer), `ActivityContext`, `ActivitySnapshot`, `ActivityRedactor`, `ActorResolver`, plus `App\Jobs\LogActivityJob`. v2 already records activity through `spatie/laravel-activitylog` (ADR 0020, module 1), but not through this wrapper.

Options put to the owner:

- **أ. Port the legacy `App\Audit` wrapper as-is (chosen).**
- ب. Call v2's existing audit path from the currency services and record the difference as a deviation.
- ج. Skip audit calls in currency until a later audit-parity pass.

Why أ: parity is the phase-1 rule, and roughly a dozen later legacy services (orders, payments, coupons, shipping) audit through the same wrapper. Porting it once here keeps every later port a copy instead of a re-decision, and keeps audit payloads byte-identical to legacy (same event names, same redaction rules, same actor resolution).

Consequences:

- `app/Audit/*` and `App\Jobs\LogActivityJob` join v2's shared kernel, next to `App\Traits\ApiResponse`, `App\Traits\HasCache` and `App\Enums\FrontendResource`.
- Module 1's own activity logging (ADR 0020) keeps its current shape; this ADR does not rewrite it.
- Tests pin the event names and the redaction behaviour the currency services rely on.
