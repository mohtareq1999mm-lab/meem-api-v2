# 0029: Post-authentication work sits behind a `PostAuthentication` contract in Auth

Date: 2026-12-03. Decided by the owner for ticket T6 (option أ, relayed through main).

Decision: the Auth module depends on `Modules\Auth\Contracts\PostAuthentication`, not on the legacy
`App\Services\Customer\PostAuthenticationService`. The default binding is
`Modules\Auth\Services\NullPostAuthentication`, registered in `AuthServiceProvider::register()`:
- `isEligibleCustomer(?User $user): bool` is the legacy rule ported as-is: an active `type = user` account.
- `afterAuthentication(User $user, ?Request $request = null): ?array` returns null, which is exactly what legacy
  returns when there is no guest cart to merge, so the response carries no `guest_cart_merge` key.

Why: legacy's service does two jobs that belong to modules v2 has not built yet. Currency adoption belongs to
Currency (`UserCurrencyPreferenceService`) and the guest cart Login Merge belongs to Cart
(`GuestCartMergeService`). Porting them now would mean inventing both modules inside the Auth ticket. The
contract keeps every call site in place, so those modules only bind a real implementation later.

Parity is preserved where it is observable today: eligibility is identical, and a customer login returns the
same payload shape (no `guest_cart_merge` key, which legacy omits when the merge returns null).

Call sites that use the contract, and the tickets that port them:
- `AuthController::token` — legacy `UserController` lines 499 (eligibility) and 515 (after auth). Ticket T6.
- OTP login and verify — legacy `UserController` lines 607, 622, 1051, 1069. Ticket T9.
- Social login and exchange — legacy `UserController` lines 1269, 1286 and `SocialController` 115, 191, 209.
  Ticket T10.

Consequences:
- Until Cart and Currency land, no guest cart is merged at login and no guest currency is adopted. That is a
  known, documented behavior gap, not a regression: neither module exists.
- When a real implementation is bound, it must keep the legacy order (currency adoption, then cart merge) and
  the legacy non-fatal merge failure (`['status' => 'failed']`).
- The same seam approach applies to T7 (`AdminLoggedIn` event and listener), T9 and T10 unless something
  genuinely different appears.

Alternative rejected: port `UserCurrencyPreferenceService` and `GuestCartMergeService` now (option ب). Those are
Cart and Currency module work and would drag their tables, models and endpoints into this module.
Alternative rejected: drop the post-authentication step entirely (option ج). That would silently change login
behavior later, when the cart merge is supposed to run.
