# BugTrail — Showcase Readiness Assessment

**Written**: 2026-10-28 (before showcase-prep execution) · **Showcase**: 3 November 2026
**Scope**: what works (with evidence), what is missing, what must be fixed, what can be deferred, and exactly which files this preparation will create or change.

## 1. What already works (evidence on record)

| Area | Evidence |
|---|---|
| App runs locally (login, all 10 pages, all 5 roles, role walls, CSRF 419, scoping) | `PROJECT_ANALYSIS.md` §6 — `tools/run_web_tests.php` **54/54 PASS** (2026-10-27) |
| Schema integrity (constraints, composite FKs, triggers, views, indexes, rollback) | `PROJECT_ANALYSIS.md` §6 — `tools/run_db_tests.php` **42/42 PASS** (2026-10-27) |
| SQL library: all 42 fixed statements run clean; reconciliation pills green | verified live 2026-10-27 |
| PHP syntax: all 21 files lint clean | `php -l` sweep 2026-10-27 |
| Database at pristine seed (7 users / 3 projects / 17 defects) | verified 2026-10-28 (start of this run) |
| Docs: README, WORKFLOW, DEMO_SCRIPT, TEST_CASES.md (63 cases), TEST_CASES.pdf (16 pp), FIX_REPORT, PROJECT_ANALYSIS | present; test booklet statuses all "Not Run" |

## 2. What is missing for the showcase

1. **A single verified SQL showcase script** the student can run statement-by-statement in phpMyAdmin and explain (structure, CRUD, JOINs, aggregates, subqueries, views, transactions, EXPLAIN, constraints, triggers, GRANT/REVOKE, workflow queries).
2. **Teacher-facing explanations** in simple English (concept → why → example → expected teacher question + answer).
3. **A timed 5–7 minute presentation script** with click-level steps and a no-internet fallback plan.
4. **Viva question bank** (30+ likely questions with correct answers).
5. **Honest test evidence**: TEST_CASES.md still says "not run" everywhere; the teacher requires executed evidence and a printed PDF.
6. **Setup/recovery guide** and a final pre-showcase checklist.

## 3. What must be fixed before showcasing (safety)

- `config/config.php` still has `'allow_reset' => true` — the wipe-all button must be disabled for the presentation build, with a documented CLI reseed procedure instead.
- No `.gitignore`; no version control (source lives in OneDrive, deployed copy in `htdocs`, synced by hand).
- Automated-suite safety must be re-verified after any change: DB suite must touch only `bugtrail_test`, web suite only the app DB with documented reseed-after.

## 4. What can safely be deferred (after 3 November)

- Least-privilege DB account switch (plan exists in `database/grants_demo.sql` and `PROJECT_ANALYSIS.md` §7; switching credentials the week of the demo is risk without benefit — keep root-on-localhost, show the grants demo in an isolated lab user).
- Attachments upload feature (table exists; UI deferred by PRD).
- Nightly backup automation (a manual dump procedure is included; scheduling is documented but not configured).
- Any refactoring, framework, router, frontend changes — explicitly out of scope.

## 5. Files this preparation will create

| Path | Purpose |
|---|---|
| `docs/showcase/01_SHOWCASE_SQL.sql` | verified teaching script, sections A–L |
| `docs/showcase/02_SQL_EXPLANATION_GUIDE.md` | teacher-friendly concept guide |
| `docs/showcase/03_PRESENTATION_SCRIPT.md` | 5–7 minute timed script + fallback |
| `docs/showcase/04_VIVA_QUESTIONS.md` | 30+ viva questions with answers |
| `docs/showcase/05_SETUP_AND_RECOVERY.md` | setup, safe reset, restore, troubleshooting |
| `docs/showcase/06_FINAL_CHECKLIST.md` | mandatory/optional pre-show checklist |
| `docs/showcase/00_FINAL_STATUS.md` | final report: files, tests, blockers, next steps |
| `docs/showcase/evidence/*.txt` | captured suite/probe outputs (real, dated) |
| `tools/run_showcase_probes.php` | repeatable HTTP probes named after TC ids |
| `.gitignore`, `config/config.example.php` | repo hygiene (git init itself left to the owner) |

## 6. Files that will be changed

| Path | Change |
|---|---|
| `config/config.php` | `allow_reset => false` (after the reset test is executed; backup kept) |
| `docs/TEST_CASES.md` | honest statuses: PASS only where actually executed (suite/probe/SQL evidence cited); others NOT RUN; then PDF regenerated |
| `docs/TEST_CASES.pdf` | regenerated from the updated Markdown via `node tools/make_test_pdf.js` |

**Nothing else in the application code changes.** No auto-deployment to `D:\xampp\htdocs\bugtrail` — a reviewed deploy procedure is provided at the end instead.
