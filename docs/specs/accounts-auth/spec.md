## Problem Statement

The owner runs the catch API (legacy Marvel/Laravel 10). Its accounts area (sign-in, users, addresses, roles, permissions, activity log) lives in one large package and one 1558-line controller. He wants it moved into clean modules in the new Laravel 13 project, with every behavior kept exactly as it is today. Improvements come later (Phase 2). Nothing may be lost: all 45 legacy routes must exist with the same function.

## Solution

Port the accounts area as a **parity port** into four modules: Users, Auth, Access, Audit (ADR 0018). Same URLs under `/api/v1`, same methods, same middleware names, same validation, same response bodies and status codes, same database columns. Each route is proven by an HTTP feature test, and each ported file is checked line by line against the legacy source.

## User Stories

1. As a Customer, I want to register with my details, so that I can shop with an account
2. As a Customer, I want to sign in with email and password, so that I get a token
3. As a Customer, I want to sign in with a phone OTP, so that I do not need a password
4. As a Customer, I want to request an OTP code, so that I can use OTP sign-in
5. As a Customer, I want to sign in with a social provider, so that I skip typing a password
6. As a Customer, I want social sign-in to redirect, call back and exchange a code, so that mobile and web flows both work
7. As a Customer, I want to log out, so that my token stops working
8. As a Customer, I want to ask for a password reset, so that I can recover my account
9. As a Customer, I want to verify the reset token, so that I know it is valid before choosing a password
10. As a Customer, I want to set a new password with the token, so that I can sign in again
11. As a Customer, I want to change my password while signed in, so that I keep my account safe
12. As a Customer, I want to update my contact (phone/email), so that my details stay correct
13. As a Customer, I want to see my own profile (`me`), so that the app shows who I am
14. As a Customer, I want to update my profile, so that my name and avatar stay current
15. As a Customer, I want to list, add, show, update and delete my Addresses, so that checkout is quick
16. As a Guest, I want my guest cart to merge when I log in, so that I keep my items
17. As an Admin, I want a separate admin login, so that customer tokens never open the admin area
18. As an Admin, I want to list and show Users with the same filters, ordering and pagination, so that I can find people
19. As an Admin, I want to create, update, delete, block, unblock, make or remove admin on Users, so that I manage accounts as I do today
20. As an Admin, I want to add and remove a Role on a User, so that access follows the person
21. As an Admin, I want to manage Roles and their Permissions, so that I control what other Admins can do
22. As an Admin with the right Permission, I want to read the Activity log, so that I can see who did what
23. As a client developer, I want every route to keep the same URL, method, status code and JSON shape, so that the existing apps keep working
24. As a client developer, I want the same throttle groups (`login`, `sensitive`, `otp`) on the same routes, so that abuse limits do not change
25. As the owner, I want a table of the 45 legacy routes compared with the new routes, so that I can see nothing was lost
26. As the owner, I want each ticket to list the legacy file and line ranges ported and every deviation, so that I can audit the port
27. As the owner, I want improvements recorded as Phase 2 and not built now, so that this port stays pure
28. As a developer, I want the four modules to talk through small public interfaces, so that Orders and others can use Users and Access later

## Implementation Decisions

- Four modules built with nwidart: Users, Auth, Access, Audit. Laravel 13, PHP 8.5, MySQL 8.4 (ADR 0001, ADR 0018).
- Roles and permissions: spatie/laravel-permission, guard `api`; avatar: spatie/laravel-medialibrary (ADR 0023).
- Tokens: Sanctum bearer tokens as in legacy (ADR 0002). Customer and Admin logins stay separate (ADR 0003).
- Database: legacy users schema and related tables carried over unchanged for parity (ADR 0019 changes are Phase 2).
- Route split (45): Users 17 (me, list, show, update, 8 admin management, 5 addresses), Auth 15, Access 12, Audit 1. Table in `routes.md`.
- Response shape: legacy bodies and status codes unchanged (ADR 0021 envelope is Phase 2). `parity.md` lists which ADRs are parity now, partly deferred, deferred.
- Legacy refs: each ticket doc names the legacy path and line ranges, read from the source at port time.
- Foundation ticket first (modules, schema, limiters, response helpers); then module tickets; then the parity gate ticket compares all 45 routes.

## Testing Decisions

- Owner decision 2026-12-02 4:12 PM: "all of them, every type". This overrides the single-seam proposal. Test types in use:
  1. HTTP feature tests through the real routes on real MySQL 8.4 (status, JSON body, database effect). Primary proof for every one of the 45 routes.
  2. Unit tests on internal classes (services, actions, resources, value rules).
  3. Validation tests (form requests: each rule, each error message key).
  4. Policy and permission tests (who may call what: guest, Customer, Admin, super admin, Role and Permission combinations).
  5. Integration tests with system boundaries mocked: SMS gateway, social provider, clock.
  6. Database and migration tests (schema matches legacy columns and keys).
  7. Parity gate test (route list of the new app equals the 45 legacy routes by method, URL, middleware).
- Per ticket, the ticket doc lists which of these types apply and why.
- A good test checks behavior, not private details; unit tests target public methods only.
- Per route: happy path, 401, 403, 404 and validation error where they apply.
- Prior art: none in legacy; CI (Pint, Larastan, Pest, secret scan) already runs on main.

## Out of Scope

- Any behavior change (Phase 2): phone+OTP registration, SMS-OTP reset, password policy, token lifetimes, lockout, Google-only social login, account deletion rules, guest order attachment, envelope, activity log on spatie/activitylog, unique-key changes.
- Other legacy areas (orders, products, WMS, cart beyond the login merge).
- Production data and real credentials; the repo holds none.

## Further Notes

- Owner direction 2026-12-02 3:19 PM: parity port, fix problems later. Standing rule 3:59 PM: read the legacy source at port time, line-by-line check before each module PR.
- ADRs: https://github.com/mohtareq1999mm-lab/meem-api-v2/tree/main/docs/adr
