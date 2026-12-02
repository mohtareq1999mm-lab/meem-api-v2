# 0008: Token lifetime

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: customer tokens expire after 30 days, admin tokens after 12 hours. Both count from creation; there is no sliding renewal. Expiry is enforced by Sanctum (`expires_at` on each token and a pruning schedule for expired tokens).
Why: customers rarely need to sign in again; the admin dashboard is powerful, so its sessions stay short.
Legacy for comparison: customers 14 weekdays, OTP login 7 days.
Alternatives rejected: 14 days and 8 hours; one shared lifetime.
Kept from legacy: changing or resetting a password revokes all tokens of that user.
