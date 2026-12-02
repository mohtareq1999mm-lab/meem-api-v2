# 0003: Separate customer and admin login endpoints

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A, confirmed after a re-ask).

Decision: two login endpoints, one for customers and one for admins, as in the legacy API. An admin token carries admin abilities; a customer token carries customer abilities only. A customer account cannot obtain an admin token through the admin endpoint.
Why: keeps the client contract and keeps the two audiences from mixing through a single permission setting.
Alternative rejected: one login endpoint with the role deciding the token's powers (fewer endpoints, but one wrong permission exposes admin actions).
