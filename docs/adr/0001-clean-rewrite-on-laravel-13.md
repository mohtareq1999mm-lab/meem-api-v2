# 0001: Clean rewrite on Laravel 13 with MySQL 8.4 and nwidart modules

Date: 2026-12-02. Decided by the owner in conversation (not copied from any repo document).

Decision: rewrite the Catch API cleanly. No `marvel` package, no GraphQL. PHP 8.5, Laravel 13, MySQL 8.4, `nwidart/laravel-modules`, Pest with all test types, GitHub Actions CI, Docker compose, monitoring (Nightwatch, Sentry errors only, Pulse, Health, Horizon).
Why: the legacy project mixes an old multivendor package with custom code, has no CI, and rate limiting off by default.
Consequence: every legacy behaviour is ported deliberately, module by module, after a line-by-line read of the old code.
