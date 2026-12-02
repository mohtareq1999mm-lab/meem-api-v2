# 0011: Password reset

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: a customer resets a forgotten password with an SMS OTP sent to the verified phone, using the same OTP rules as login (ADR 0006). If the account also has a verified email, the customer may choose email instead.
The reply to "forgot password" is always generic (no user enumeration). A successful reset revokes all tokens of that user.
Why: every customer has a verified phone (ADR 0010), so everyone can reset.
Alternatives rejected: phone only; email only (customers without an email could not reset).
