# Agent guide

Laravel 13 / PHP 8.5 / MySQL 8.4 modular API. Read `README.md` first.

## Rules
- Never commit secrets, `.env`, real data or demo credentials. Only `.env.example` with placeholders.
- Never commit to `main`. Use a feature branch and a pull request.
- Ask the owner before structural, package or pattern decisions: give two options and a pick.
- Document each ticket in `docs/specs/<spec>/` (what, why, alternatives).
- Test first (`tdd` skill), review after each step (`code-review` skill), then open the PR (`pr` skill).

## Agent skills
Skills live in `.agents/skills/` (full reference of the Matt Pocock set plus Laravel skills). Repo configuration for them:
- Issue tracker: `docs/agents/issue-tracker.md`
- Triage labels: `docs/agents/triage-labels.md`
- Domain docs: `docs/agents/domain.md` (`GLOSSARY.md`, `docs/adr/`)
