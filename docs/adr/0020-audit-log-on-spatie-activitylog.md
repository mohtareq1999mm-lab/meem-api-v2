# 0020: Audit log built on spatie/laravel-activitylog

Date: 2026-12-02. Decided by the owner in the Accounts/Auth grill session (option B, after a re-ask; the recommendation was a custom table).

Decision: the Audit module uses `spatie/laravel-activitylog` as its base and adds:
- Redaction of secrets before storing (passwords, tokens, OTP codes, card data).
- A retention job that deletes entries older than 12 months.
- Reading only for a super admin, through the API.
- One writing path: the `AuditLogger` contract (ADR 0018). Automatic model logging is not used, so only deliberate, named actions are recorded (who, what, when, IP, before/after for sensitive changes). This keeps "who did what" clean.

Known limitation: the package table allows updates and deletes, so a bug or a person with database access could alter history.
Mitigation: MySQL triggers on the activity table. A BEFORE UPDATE trigger always refuses. A BEFORE DELETE trigger refuses unless the row is older than 12 months, which is the only delete the retention job needs. Application code never updates or deletes audit rows. A test per trigger proves it on MySQL 8.4 in CI.
Not covered: a database administrator can still drop the triggers. Shipping logs to an external write-once store is a later option.
Alternative rejected: our own append-only `audit_logs` table with INSERT/SELECT-only database grants.
