# 0002: API authentication uses Sanctum personal access tokens

Date: 2026-12-02. Decided by the owner in the grill session for the Accounts/Auth module (option A).

Decision: clients authenticate with Laravel Sanctum personal access tokens sent as Bearer tokens. No Passport, no OAuth2 server.
Why: same model as the legacy API (Sanctum), works for mobile, web and admin clients, supports per-device revoke, abilities and expiry.
Alternative rejected: Passport (OAuth2 with refresh tokens). Only worth it if third parties log in through this API.
Consequences: token expiry and per-token abilities are configured explicitly (legacy had none by default). Details of customer vs admin tokens are decided in the next grill question.
