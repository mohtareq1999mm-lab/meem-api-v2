# 0013: Admin login has no second factor

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option C, over the recommendation of an SMS OTP second step).

Decision: admins sign in with email and password only, as in the legacy API. No SMS or authenticator second factor.
Compensating controls (decided in ADR 0014): rate limiting and lockout on admin login, 12-hour admin tokens (ADR 0008), and an audit log of admin actions.
Risk accepted by the owner: a stolen or guessed admin password gives access until the token expires or is revoked. A second factor can be added later without changing the token model.
Alternatives rejected: SMS OTP after the password; authenticator app (TOTP).
