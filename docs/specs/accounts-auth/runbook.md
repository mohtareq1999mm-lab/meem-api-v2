# Runbook: the Matt Pocock skills, stage by stage

Source of truth: `.agents/skills/` (pinned in `skills-lock.json`, repo mattpocock/skills). Every SKILL.md and reference file listed below was read in full on 2026-12-02 before this runbook was written. Flow map: `ask-matt`.

## Stages

| # | Stage | Skill | Inputs | Outputs (artifact) | Gate to leave the stage |
|---|---|---|---|---|---|
| 0 | Setup | setup-matt-pocock-skills | repo, tracker choice | `docs/agents/issue-tracker.md`, `triage-labels.md`, `domain.md`; labels on GitHub | Owner confirmed Q1 tracker, Q2 labels, Q3 docs layout. Labels exist on GitHub. |
| 1 | Grill | grill-with-docs = grilling + domain-modeling | the idea, legacy code | ADRs `docs/adr/0002-0023`, `GLOSSARY.md` | Frontier empty, owner confirmed shared understanding. Parity reading confirmed 2026-12-02. |
| 1a | Research | research | a question needing primary sources | cited markdown note | Used for the legacy read: primary source is the legacy repo file itself, read at port time. |
| 1b | Prototype | prototype | a design question that needs a runnable answer | throwaway branch `prototype/<name>` | Not needed so far: parity port has no open runnable question. Reopen if one appears. |
| 2 | Spec | to-spec | grilled thread, legacy code | spec issue (label `spec`, `ready-for-agent`) + `docs/specs/accounts-auth/spec.md` | Test seams agreed by the owner. Done 2026-12-02: all test types (feature, unit, validation, policy, integration with mocks, database, parity gate). |
| 3 | Tickets | to-tickets | the spec | one GitHub issue per tracer-bullet slice, native blocking edges, label `ready-for-agent` | Owner approves granularity and blocking edges. |
| 4 | Triage | triage | raw bugs/requests | not used for to-tickets output (already agent-ready) | Only for issues the owner did not create. |
| 5 | Implement | implement (one ticket per run) | one ticket | branch `<ticket>-<slug>`, commits, `docs/specs/accounts-auth/tickets/NN-slug.md` | Ticket's acceptance criteria all met. Full suite green once at the end. |
| 5a | TDD | tdd (called by implement) | ticket, agreed seam | red then green, one slice at a time; only the agreed test types | Every acceptance criterion has tests of the applicable agreed types. |
| 5b | Review | code-review (called by implement) | diff vs main, spec issue | Standards report + Spec report, side by side | All findings fixed or recorded. Plus the owner's rule: line-by-line check against the legacy file. |
| 6 | PR | pr (body template) | the branch | PR closing the ticket: Summary, Evidence (before/after test output), Merge Danger (door, blast radius) | CI green (secret scan, Pint+Larastan, Pest on MySQL 8.4). Merge only after green CI. |
| 7 | Diagnose | diagnosing-bugs | a bug that resists a glance | red-capable loop, regression test | Only when a bug appears. No theory before a red command exists. |
| 8 | Architecture | improve-codebase-architecture (+ codebase-design) | the merged module | HTML report in temp dir, candidates; grill on the one picked | After each module PR merges. Candidates only, no code until owner picks. |
| 9 | Retro | retro (+ writing-for-agents) | the session | environment changes: checks, standards, navigation pointers | After each module. |
| 10 | Phase boundary | ask-matt PHASE-BOUNDARIES | context state | continue / clear / handoff / subagent / compact | Decided at the boundary, in that order. |

## Rules that apply at every stage

1. Read the legacy source file itself at port time, not notes. Record file path and line ranges in the ticket doc, plus every deviation (owner rule, 2026-12-02).
2. Use `GLOSSARY.md` terms in specs, tickets, tests. Respect ADRs; flag conflicts instead of overriding.
3. Tests only at agreed seams; mock only at system boundaries (SMS, social login, time).
4. Parity first: behavior changes from the grill (ADRs marked DEFERRED in `parity.md`) are Phase 2, not built now.
5. One PR per ticket group, `Closes #N`. No direct push to main, no force-push to main.
6. Structure and package decisions are asked first, as a lettered question with a recommended pick.

## Skills read, and use in this project

Used: ask-matt, grilling, grill-with-docs, grill-me (alias of grilling, stateless, not used since a repo exists), domain-modeling, research, prototype, to-spec, to-tickets, triage, implement, implement-spec, tdd, code-review, pr, diagnosing-bugs, improve-codebase-architecture, codebase-design, retro, handoff, setup-matt-pocock-skills, writing-for-agents.

Read, not applicable to this build (reason): wayfinder (effort fits grilling plus parity port, not a foggy greenfield; reconsider for later modules such as Orders/WMS), implement-spec (sequential single-agent build, one ticket per run; could be used later for parallel modules), loop-me, to-questionnaire, wait-what, wizard (use only if a human-only step such as provisioning appears), chief-of-staff, claude-handoff, software-factory, setup-pre-commit and setup-ts-deep-modules (JS/TS tooling; PHP uses Pint, Larastan and CI instead), git-guardrails-claude-code, migrate-to-shoehorn, scaffold-exercises, teach, writing-beats, writing-fragments, writing-shape.
