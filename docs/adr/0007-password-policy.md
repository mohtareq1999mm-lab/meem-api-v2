# 0007: Password policy

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (his own wording; options A, B and C were rejected).

Decision (as understood from the owner's message, relayed in Arabic):
- Minimum 6 characters, one rule everywhere: register, change, reset, admin create, admin reset.
- No complexity rules (no required letter, number or special character).
- A small local blocklist of well-known weak passwords is rejected (for example 123456, 111111, password). No external service.
Open detail for confirmation: the exact blocklist. Proposal: a fixed list of the most common passwords shipped in the repo, compared case-insensitively, plus all-same-character and plain digit sequences such as 123456 and 654321.
Alternatives rejected: min 8 with letter and number; leaked-password check through an external service; keeping the legacy mixed minimums (8 and 6).
Consequences: legacy login accepted min 6 already, so existing accounts keep working. Weak-but-allowed passwords rely on login throttling (rate limiting is on by default in the new API).
