# T12: Parity gate: all 45 legacy routes present and identical (issue #17)

Status: implemented.

## What
`tests/Feature/Parity/RouteParityTest.php` is the gate. It fails if any of the 45 legacy Accounts routes is missing,
renamed or extra, and it fails if the route table in `docs/specs/accounts-auth/routes.md` drifts from the code.

Three assertions:
1. The registered `api/v1/*` routes equal the fixture exactly (method, URI, owning module), count 45.
2. The per-module counts are the agreed ones: Users 17, Auth 15, Access 12, Audit 1.
3. Every method + URL row in `docs/specs/accounts-auth/routes.md` equals the fixture, so the documented table cannot
   silently diverge from the code.

The fixture is a constant in the test file, generated from the legacy `packages/marvel/src/Rest/Routes.php` trace
that `routes.md` already records ticket by ticket.

## Result
- Routes: **45 of 45**. Per module: Users 17, Auth 15, Access 12, Audit 1.
- Full suite: **245 passed / 880 assertions** (`DB_CONNECTION=sqlite DB_DATABASE=:memory: vendor/bin/pest`).
- Larastan level 5: no errors. Pint: clean.

## Tickets that built the 45 routes
| Ticket | Routes | PR |
|---|---|---|
| T1b/T1c/T2 (shared kernel, user model, users me/list/show/update) | 4 | #19/#21/#7 |
| T3 admin user management | 6 | #8 |
| T4 addresses | 5 | #9 |
| T5 roles and permissions | 12 | #10 |
| guard change (api-only auth) | — | #28 |
| T6 register/login/logout | 3 | #11 |
| T7 admin login | 1 | #12 |
| T8 password reset and change password | 4 | #13 |
| T9 OTP login and update contact | 3 | #14 |
| T10 social login | 4 | #15 |
| T11 activity log | 1 | #16 |
| T12 parity gate | 0 (test only) | #17 |

## Test types used across the port
Feature tests on the real routes for every ticket; validation tests wherever a FormRequest or inline validate
exists; policy/permission tests for the admin surfaces (403/401); integration tests with mocked external systems
(SMS gateway, Socialite, mail, notifications); database assertions on the tables each ticket writes; and this parity
gate. Unit tests are used where the ported class is a value object (`Result`).

## Legacy sources read
`packages/marvel/src/Rest/Routes.php` (whole file), plus the per-ticket source tables in tickets 01b-11. Every
deviation is numbered (S1-S52) in those ticket documents and every ADR (0001-0033) records the decision behind it.
