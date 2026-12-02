# 0012: Admin accounts and roles

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: only a super admin creates admin accounts, through an admin endpoint. Every admin has at least one role. Permissions come only from roles (spatie roles and permissions); there is no account-type shortcut and no toggle that turns a customer into an admin. A person who is both a customer and an admin has two separate accounts. Only a super admin can grant or remove the super admin role.
Why: a clear audit trail and no accidental admins.
Legacy for comparison: a toggle flipped users.type between user and admin without touching roles, so an "admin" with no role got nothing or confusing access.
Alternatives rejected: keep the toggle but require a role at the same time.
