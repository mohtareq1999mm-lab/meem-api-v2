# 0014: Admin account protection

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision:
1. Admin login lockout: 5 wrong passwords for the same account lock it for 15 minutes, plus a limit of 10 attempts per minute per IP.
2. Audit log of every admin write action: who, what, when, IP, and before/after values for sensitive changes (prices, roles, users, refunds, settings). Kept 12 months, readable only by a super admin.
3. A super admin can force-logout and disable an admin account (ADR 0009).
Why: these are the compensating controls for having no second factor (ADR 0013).
Alternatives rejected: lockout without audit log; audit log without extra lockout.
