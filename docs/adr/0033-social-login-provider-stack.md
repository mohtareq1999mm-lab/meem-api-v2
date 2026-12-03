# 0033: Social login on Laravel Socialite

Date: 2026-12-03. Decided for ticket T10. The owner delegated the T7/T9/T10 package and structure choices to the
legacy source on 2026-12-03 ("always look at the original project's files and choose the best"), so the legacy
files decide and this ADR records what they show.

Decision: port the legacy social login flow as-is on Laravel Socialite, Google and Facebook only.
- `laravel/socialite` is installed at `^5.33` instead of legacy's exact `5.10.0`. The legacy pin requires
  `guzzlehttp/guzzle ^6|^7` and this stack is on Guzzle 8 through Laravel 13, so 5.10.0 cannot be installed here.
  Same major, same API surface the ported controller uses (`driver()->stateless()->redirectUrl()->user()`).
- The ported controller keeps legacy behavior exactly: the `state` parameter carries `web`/`mobile`, the callback
  issues a reusable authorization code (TTL from `shop.social_login.code_ttl_minutes`, default 10), web clients are
  redirected to the configured frontend with `?code=`, mobile clients get JSON, and `exchange` trades the code for a
  Sanctum token without consuming it.
- Accounts are matched by provider identity first, then by email (`firstOrCreate`), else created with no email. The
  eligibility rule goes through the `PostAuthentication` contract (ADR 0029) instead of the legacy service call.
- Configuration is config-driven and never request-derived: `services.google`/`services.facebook` (client id,
  secret, redirect) and the `shop.social_login` block. A missing or non-HTTPS-in-production redirect fails safely
  with the generic social-login failure.

Consequences: social login works only when the OAuth client ids, secrets and redirect URIs are configured; without
them the endpoints answer the legacy failure instead of a redirect. Tokens are never placed in a URL.

Alternatives rejected: legacy's exact 5.10.0 (impossible with Guzzle 8 without downgrading the whole stack);
hand-rolled OAuth (no legacy reference to copy).
