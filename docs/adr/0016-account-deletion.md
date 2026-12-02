# 0016: Account deletion

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision:
- A customer can delete their own account from the app, confirmed by OTP. The account is disabled at once and all tokens are revoked.
- After a 30-day grace period (the customer can cancel by logging in with OTP) personal data is anonymized: name, phone, email, avatar, addresses.
- Orders and invoices are kept with an anonymized customer reference so sales records stay correct.
- Admins can deactivate and restore accounts. A super admin can force-delete.
Legacy for comparison: only admins could soft delete, restore and force-delete; customers could not delete themselves.
Alternatives rejected: admin-only deletion; immediate removal of personal data with no grace period.
