# 0021: Response envelope

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: every API response uses one envelope: `{ success, message, data, errors, code }`.
- `success`: true or false.
- `message`: localized text for people.
- `data`: the payload on success; null or omitted on errors.
- `errors`: field errors on validation failures.
- `code`: a stable machine-readable error code (for example INVALID_OTP). Apps use `code`, never the message text.
The legacy duplicate key `status` is dropped. Clients that read `status` must move to `success`.
Legacy for comparison: success `{status, message, success, data}`, errors `{message, status:false, success:false, errors?, data?, code?}`, both keys pinned by legacy tests.
Alternatives rejected: keep both `status` and `success`; plain Laravel JSON with HTTP status only.
Consequence: one exception renderer builds every error response; business rejections are typed exceptions with a code.
