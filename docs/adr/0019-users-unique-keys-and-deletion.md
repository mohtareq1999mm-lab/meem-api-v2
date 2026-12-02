# 0019: Unique phone and email with deletion

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option A).

Decision: phone and email are unique among live accounts. During the 30-day grace period (ADR 0016) the phone stays reserved. When the account is anonymized, phone and email are set to NULL, so the same person can register again later with the same phone. Anonymized rows stay so orders keep their customer reference.
Why: no permanently blocked phone numbers and no personal data left behind.
Legacy for comparison: soft delete kept phone and email on the deleted row, so they stayed taken forever.
Alternatives rejected: keep soft delete only (numbers reserved forever); keep a one-way phone hash for abuse checks.
Database note: unique indexes on nullable columns (MySQL allows many NULLs); status column drives live, pending deletion and anonymized states.
