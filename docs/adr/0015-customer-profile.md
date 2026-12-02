# 0015: Customer profile

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision:
- The profile holds first and last name, phone, optional email, avatar, language and preferred currency. Addresses are a separate module.
- The customer edits name, avatar, language and currency freely.
- Changing the phone or the email needs an OTP sent to the NEW value before it takes effect, and revokes the user's other devices' tokens.
- Wallet and loyalty points are not part of Accounts. They move to a later Loyalty module with a ledger (every change recorded, no negative balance). The legacy `addPoints` endpoint (no validation, negative values allowed, no audit) is not ported.
Alternatives rejected: keep points on the user with admin adjustments; a minimal profile only.
