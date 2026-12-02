# Meem API v2

Clean rewrite of the Catch (Marvel-based) commerce API as a modular Laravel 13 application.

- PHP 8.5, Laravel 13, MySQL 8.4, modules with `nwidart/laravel-modules`
- Tests: Pest (unit, feature, integration, system, acceptance, exception)
- CI: GitHub Actions (secret scan, Pint, Larastan, Pest on MySQL 8.4)
- Local: `docker compose up` (app, queue, scheduler, MySQL 8.4, Redis)

## Quick start

```sh
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

## How work is organised

Work follows the engineering skills in `.agents/skills/` (grill, spec, tickets, implement, review, PR). See `AGENTS.md` and `docs/agents/`.
Each spec lives in `docs/specs/<spec-slug>/` with one file per ticket explaining what was done, why, and the alternatives.

## Rules

- No secrets, real data or demo credentials in the repo. Only `.env.example` with placeholders.
- Changes go through feature branches and pull requests. `main` is changed by merge only.
