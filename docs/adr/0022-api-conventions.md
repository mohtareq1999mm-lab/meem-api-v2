# 0022: API conventions (prefix, language, rate limiters)

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option C).

Decision:
1. All routes live under `/api/v1`.
2. Language comes from the `lang` header (`ar` or `en`). If the header is missing, use the logged-in user's saved profile language (ADR 0015); if there is none, use Arabic. (The order of the last two steps is the grill agent's wording of the owner's choice.)
3. Rate limiters are defined by name for every route group: login, sensitive, otp (fail-closed), authenticated, admin. No route may use an undefined limiter name. CI fails when a route references an undefined limiter.
Legacy for comparison: missing `lang` header meant English; many routes used limiter names that were never defined, and rate limiting was off by default.
Alternatives rejected: Arabic when the header is missing without using the profile language; English as default (legacy).
