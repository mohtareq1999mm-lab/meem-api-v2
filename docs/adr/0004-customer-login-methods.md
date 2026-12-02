# 0004: Customer login methods

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session.

Decision: customers can sign in with password, SMS OTP and Google social login.
- Facebook login is dropped (owner choice B). The owner said it never worked in the legacy system. The legacy code path was identical to Google and needed a Facebook app and keys, which the repo does not show.
- The static test OTP code exists only when `APP_ENV` is not `production` and is off unless explicitly enabled.
Alternatives rejected: password + OTP only; password only; keeping Facebook disabled by default.
Consequence: social providers sit behind one interface, so Facebook or another provider can be added later with one class and one config entry.
