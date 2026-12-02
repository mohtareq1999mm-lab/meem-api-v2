# 0018: Accounts split into Auth, Users, Access and Audit modules

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option B, against the recommendation of one Accounts module).

Decision: four nwidart modules.
- Users: owns the `users` table, customer and admin profiles, phone and email verification state, deletion and anonymization.
- Auth: owns login flows, OTP challenges, social accounts, Sanctum tokens and devices, password reset, lockouts.
- Access: owns roles, permissions, admin creation rules, the super admin rules.
- Audit: owns the audit log. Every other module writes to it.

Dependency direction (no cycles): Auth -> Users, Access -> Users, every module -> Audit. Users and Audit depend on no other module.

Contracts (interfaces in each module's `Contracts` namespace; other modules depend on these, never on models or tables):
- Users: `UserDirectory` (find by id, find by phone or email, create customer, create admin, mark phone verified, mark email verified, change password hash, disable, anonymize).
- Access: `AccessGate` (permissions of a user, assign and remove role, "has at least one role" check used when creating admins).
- Auth: `OtpChallenges` (issue and verify a code for a purpose and subject) and `TokenIssuer` (issue named token with abilities and expiry, revoke one, revoke all).
- Audit: `AuditLogger` (record actor, action, subject, before/after, IP).
- OTP delivery: `OtpGateway` (ADR 0005), bound in Auth.

Events (Laravel events, queued listeners where they do work in another module):
- Users: UserRegistered, PhoneVerified, PasswordChanged, UserDisabled, AccountDeletionRequested, AccountDeletionCancelled, AccountAnonymized.
- Auth: UserLoggedIn.
- Access: RoleAssigned, RoleRemoved.
Listeners: Auth revokes all tokens on PasswordChanged, UserDisabled and AccountDeletionRequested. Cart merges the guest cart on UserLoggedIn. Orders attaches guest orders by the verified phone on UserLoggedIn (ADR 0017). Audit records admin actions from Access and Users.
Why the owner chose it: more isolation between login, user data and permissions.
Cost accepted: login, OTP and token flows cross module boundaries through the contracts above.
Alternative rejected: one Accounts module with inside folders, plus Audit.
