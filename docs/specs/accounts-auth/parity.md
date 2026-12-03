# Parity plan — owner direction of 2026-12-02 (confirmation pending)

Owner direction (2026-12-02, via main): keep everything exactly as legacy works;
fix each problem later. What matters is the conversion into modules.

Rule applied below: **PARITY** = the decision matches legacy behavior, so it is
implemented now. **DEFERRED** = the decision changes legacy behavior, so it
moves to "Phase 2 improvements, deferred by his decision" and is NOT
implemented in the parity port. **STRUCTURAL** = not a legacy behavior change
(architecture, stack); kept as decided.

| ADR | Subject | Status |
|---|---|---|
| 0002 | Sanctum Bearer tokens | PARITY — legacy already authenticates with auth:sanctum |
| 0003 | Separate customer and admin login | PARITY — legacy already has /token and /admin-login |
| 0004 | Login methods: password, SMS OTP, Google only | PARTLY DEFERRED — password and OTP are parity; "Google only, Facebook dropped" is DEFERRED (legacy social routes accept multiple providers via {provider}, parity keeps that) |
| 0005 | OtpGateway interface, Twilio Verify | STRUCTURAL — gateway interface kept; provider implementation behind it does not change API parity |
| 0006 | OTP rules (6 digits, 5 min, 5 tries/15-min lock, always-success, fail-closed limiter, 7-day OTP token, static test OTP outside production) | DEFERRED — changes legacy OTP behavior; parity ports the legacy rules as-is |
| 0007 | Password min 6, no complexity, weak-password blocklist | PARTLY DEFERRED — legacy policy ported as-is; blocklist deferred if legacy lacks it |
| 0008 | Token lifetimes (customers 30 days, admins 12 h, no sliding) | DEFERRED — legacy token expiry ported as-is |
| 0009 | Devices: named tokens, logout this/all, device list, admin force-logout | PARTLY PARITY — legacy logout (this device) is parity; logout-all, device list, force-logout endpoints are DEFERRED (new routes, Phase 2) |
| 0010 | Registration: phone required, OTP-verified before first login, email optional | DEFERRED — legacy register ported as-is |
| 0011 | Reset by SMS OTP (or verified email) | DEFERRED — legacy forget/verify/reset flow ported as-is (routes exist in legacy) |
| 0012 | Super admin creates admins, role required, permissions only from roles, no conversion | PARTLY PARITY — admin-users/add route is parity; "permissions only from roles" is DEFERRED, so the 3 legacy direct user-permission routes STAY in the parity port |
| 0013 | No 2FA for admins | PARITY — legacy has no 2FA |
| 0014 | Admin lockout 5/15 + 10/min/IP, audit 12 months, force-disable | DEFERRED — new protection behavior; legacy throttle/lockout ported as-is |
| 0015 | Customer profile; points in a later Loyalty module | PARITY — matches legacy (legacy add-points is commented out) |
| 0016 | Self-delete with OTP, 30-day grace, then anonymize | DEFERRED — new routes and behavior (Phase 2) |
| 0017 | Guests: checkout without OTP, auto-attach orders at first login, cart merge at login | PARTLY PARITY — guest checkout without OTP and cart merge at login are legacy behavior (parity); auto-attach of guest orders at first login is NEW behavior, DEFERRED |
| 0018 | Four modules: Users, Auth, Access, Audit | STRUCTURAL — kept; this is the module conversion itself |
| 0019 | Uniqueness: phone/email unique among live accounts, reserved in grace, NULL after anonymize | PARTLY PARITY — legacy uniqueness ported as-is; grace/anonymize parts depend on 0016, DEFERRED |
| 0020 | Audit log on spatie/laravel-activitylog + redaction, retention job, triggers, super-admin read | PARTLY PARITY — legacy already exposes logs/activity; redaction, retention job, MySQL triggers and super-admin-only read are DEFERRED |
| 0021 | Response envelope {success, message, data, errors, code} | DEFERRED — parity keeps the legacy response shape |
| 0022 | /api/v1; lang header then profile then Arabic; named limiters + CI check | PARTLY PARITY — /api/v1 and named limiters are legacy (parity); the language fallback order change is DEFERRED (legacy lang middleware ported as-is) |
| 0027 | Role display names translated (spatie/laravel-translatable + codezero/laravel-unique-translation) | PARITY — legacy stores `roles.display_name` as translations and validates them with the same rule |

Not owner decisions, kept as before: Laravel 13 / PHP 8.5, MySQL 8.4, nwidart
modules, Pest, CI, Docker, monitoring stack, database design priority,
line-by-line module reads.

Note on commented-out legacy lines: `users/make-admin` and `add-points`
(Routes.php lines 390, 392) are commented out in legacy, so they are NOT live
routes. Parity keeps them absent. If he wants them active, that is a separate
explicit request.
