# BugTrail — Handoff / Review Request

**Prepared**: 2026-10-27 · **Author**: project owner with an AI coding assistant
**Purpose**: give a reviewer full context on the project's current state and obtain feedback on the next steps listed in §9. No prior knowledge assumed.

---

## 1. What the project is

**BugTrail** — a defect lifecycle / QA / release tracking web app, built as a self-contained **classroom demonstrator**: PHP 8.2 (no framework, no Composer packages, no build step) + MariaDB 10.4 on XAMPP (Apache 2.4), Windows, fully offline. Server-rendered page-per-file PHP; the only JavaScript is 43 lines of progressive enhancement (confirm dialogs, double-submit guard). All demo accounts share one labelled password (`Demo@1234`); all demo data is marked "(DEMO)".

**Scale**: 21 PHP files / ~3,030 LOC, 1 stylesheet, 4 SQL files (schema 317, seed 250, migration 106, grants 33), docs incl. 63 manual test cases, plus two homegrown automated test suites (a DB suite and an HTTP integration suite).

**Key modules**:
- `includes/bootstrap.php` — config, strict-mode PDO, sessions, auth, project scoping, CSRF, escaping, error pages
- `includes/workflow.php` — the defect lifecycle state machine (role-gated transitions, justification notes required for terminal outcomes)
- 12 root pages (dashboard, defects, defect detail, report defect, projects, QA lab, releases, reports, admin, SQL library, login, install)
- `tools/run_db_tests.php` (42 assertions, disposable `bugtrail_test` DB) and `tools/run_web_tests.php` (54 assertions, drives real HTTP flows end-to-end)

## 2. Data model (the heart of the app)

12 InnoDB tables / 94 columns, utf8mb4: users, projects, project_members, components, releases, defects, defect_history, fix_attempts, test_cases, test_runs, comments, attachments.

- **33 foreign keys**, including 7 *composite* FKs that enforce "same-project" integrity **at the database level** (a defect's component, target/discovered release, reporter and assignee must belong to the defect's project even if the app is bypassed).
- **6 CHECK constraints** (e.g. a defect has `closed_at` iff it is in a terminal status; a Released release must have `released_at`).
- **2 triggers** make `defect_history` append-only (UPDATE/DELETE rejected) — immutable audit trail.
- 4 views (open defects, per-project summary, release readiness, QA failure summary) consumed directly by pages.
- 37 indexes, including `idx_defects_filter (project_id, status, priority, created_at)` used in an EXPLAIN teaching lesson.
- The app forces `STRICT_TRANS_TABLES` per connection, so column widths and NOT NULLs actually bind.

Lifecycle: New → Triaged → Assigned → In Progress → Ready for QA (only via a developer fix attempt) → Verified (only via a QA Pass) → Closed; plus Duplicate / Not Reproducible / Won't Fix (manager, note required) and Reopened paths. Every transition writes an immutable history row and uses an optimistic-concurrency guard (`UPDATE … WHERE status = <expected>` + rowCount check; the defect page re-reads under `SELECT … FOR UPDATE` inside a transaction).

## 3. Security posture (recently reviewed line-by-line)

- All user input via prepared statements; the only two raw `query()` calls run fixed strings; LIKE wildcards escaped; ORDER BY columns whitelisted.
- Output escaped with `htmlspecialchars`; no raw `$_GET`/`$_POST` echoes found.
- CSRF token verified on every state-changing POST; failures return **419**.
- bcrypt password hashing; `session_regenerate_id(true)` on login; login throttling; `is_active` re-checked every request; HttpOnly/SameSite=Lax cookies.
- Server-side role gates per page *and* per action; project scoping for every query; developers see only defects they reported or are assigned.
- Security headers (CSP `default-src 'self'`, nosniff, frame-options, referrer-policy).
- `.htaccess` denies web access to `config/`, `database/`, `includes/`, `logs/`, `tools/` and blocks `.sql/.md/.log/.bak/.ini` at the root.
- No `eval`/`exec`/`shell_exec`/`unserialize`/dynamic includes anywhere.

**Accepted residual risks for a local demo**: the app connects to MariaDB as `root` (a least-privilege `grants_demo.sql` exists but is not applied); one shared demo password; admin "reset demo data" button enabled (`allow_reset => true`).

## 4. Recent history — what happened and what was fixed

**2026-10-25 — MariaDB crash.** `my.ini` was overwritten and InnoDB would no longer start; the server was repaired from XAMPP's pristine system tables. Consequence: the `bugtrail` database survived only as the `users` table; **~14 other databases on the server are now empty shells** with ~126 `.ibd` files parked in `D:\xampp\mysql\_ibd_staging` (unrecoverable without original dumps, per the recovery report).

**2026-10-26/27 — full repair and hardening of BugTrail.** Database rebuilt from `schema.sql` + `seed.sql` (12 tables/4 views/2 triggers restored, full demo seed). Bugs found and fixed (each verified against the live stack):

1. `seed.sql` was missing `USE bugtrail;` — the documented CLI import always failed ("No database selected").
2. SQL library: an example query ended with `` AS `escaped" `` (mismatched backtick/quote) → SQLSTATE 1064 on the page.
3. A "demo auto-login" hack force-signed every visitor in as admin (and was broken on first visit anyway); removed so the login gate works as documented.
4. CSRF failures returned HTTP 500 instead of 419 — this PHP/Apache build maps `http_response_code(419)` to 500; now sends the raw status line.
5. **QA "Pass" runs always failed with HTTP 500**: the code inserted NULL into the NOT NULL `test_runs.actual_result` column whenever the notes field was empty (only surfaced because the app enforces strict mode). Fixed; this was the app's most common happy-path QA action.
6. Five test-suite assertions matched status words that always appear in the lifecycle trail (false positives that masked bug 5); tightened to check status badge classes.
7. `projects.php`: PHP interpolated an *undefined* variable because a curly quote directly followed `$name` (bytes ≥ 0x80 are valid identifier bytes); flash showed an empty name. Fixed with `{$name}`; caught by the new error log on its first run.
8. Application errors were silently discarded (php.ini error-log folder didn't exist); `bootstrap.php` now logs to the project's protected `logs/app.log`.

## 5. Current verification status (all live, 2026-10-27)

- `tools/run_db_tests.php` → **42/42 PASS** (views reconcile; FK/UNIQUE/ENUM/CHECK rejects; trigger immutability; strict-mode truncation; savepoint rollback; index definitions).
- `tools/run_web_tests.php` → **54/54 PASS** (anon→login redirect; CSRF 419s; session regeneration; role walls for PM/Developer/Reporter; cross-project isolation incl. 404 on foreign defects; validation limits over HTTP; duplicate advisory; full lifecycle New→…→Closed through real POSTs).
- All 42 SQL-library statements run clean; `php -l` clean on all 21 files; source and deployed copies (`D:\xampp\htdocs\bugtrail`) verified identical.
- Demo DB restored to pristine seed state (7 users / 3 projects / 17 defects / 90 history rows).
- `docs/TEST_CASES.md` (63 manual cases) still says "Not Run" everywhere — much of it is now de-facto covered by the automated suites, but the document is unfilled and its PDF is stale.

## 6. Known gaps / limitations

- `attachments` table exists but **file upload UI is not implemented** (deferred per the original PRD).
- The two copies of the code (OneDrive "source" and `htdocs` deploy) are kept in sync manually — no git.
- **No backups of anything** (code or databases) — the crash showed the cost.
- `install.php` is localhost-only and refuses to run when users exist; it has no automated test (by design it can't run once installed).
- MariaDB 10.4 / PHP 8.2 on XAMPP is the whole environment; nothing is portable-tested beyond that.

## 7. Environment facts

- XAMPP at `D:\xampp` (Apache 2.4.58, PHP 8.2.12, MariaDB 10.4.32), app at `http://localhost/bugtrail/`.
- Source of truth: `C:\Users\shami\OneDrive\Documents\Default Project\bugtrail\bugtrail` (mirrored to htdocs).
- Reports in the repo: `PROJECT_ANALYSIS.md` (full analysis), `FIX_REPORT.md` (fix log), `MARIADB-RECOVERY-REPORT.md` (crash forensics, one level up).

## 8. Planned next steps (owner's list, roughly prioritized)

- **F1** Nightly `mysqldump --all-databases` via Windows Task Scheduler + back up `my.ini`.
- **F2** `git init` the source folder + a one-line deploy-to-htdocs step.
- **F3** Switch the app from `root` to the least-privilege `bt_app` account from `grants_demo.sql`.
- **F4** Before classroom use: `allow_reset => false`; fill in / re-scope `docs/TEST_CASES.md`; regenerate its PDF.
- **F5** Implement the attachments upload feature (with MIME allow-list, size caps, randomized names outside web root).
- **F6** Decide the fate of the 14 crash-orphaned databases (hunt for old dumps or drop them) and clear `_ibd_staging`.

## 9. Feedback requested (please answer point by point)

1. **Prioritization**: Given §2–§6, is the F1–F6 ordering right? Would you insert anything above F1 (backups) or drop anything as not worth it for a single-user classroom tool?
2. **Backups design (F1)**: For a local XAMPP box, is a nightly `mysqldump --all-databases` + 7-day rotation to a second drive sufficient? Any gotchas with MariaDB 10.4 dumps (views/definers, triggers) we should handle in the restore procedure?
3. **Least privilege (F3)**: The reset button needs TRUNCATE/DROP. Is it better to (a) grant `bt_app` DROP permanently, (b) keep root for admin-only operations and split the app into two DB users, or (c) drop the reset button entirely and re-seed via CLI? What would you do for a classroom tool?
4. **Git + dual-copy deploy (F2)**: Simplest robust setup on Windows with OneDrive in the picture — git repo in the source folder with htdocs ignored, or git repo directly in htdocs and OneDrive dropped? Is a robocopy/xcopy deploy script acceptable, or should it be a `git --work-tree` checkout?
5. **Attachments (F5)**: Worth implementing at all for this scope? If yes, what's the minimum viable secure design for PHP 8.2/XAMPP (storage location, validation, serving)?
6. **Test strategy**: The 63 manual cases largely duplicate what the two automated suites now cover. Should we (a) mark them covered and keep only unique cases, (b) keep the manual doc as a teaching artifact and fill it in, or (c) restructure TEST_CASES.md to reference the automated suites?
7. **Code health**: Given the module list and lifecycle engine in §1–2 — any structural changes worth making now (e.g., splitting bootstrap.php, adding a router, PSR-style autoload), or would that be over-engineering for a classroom demo?
8. **Blind spots**: Anything in §2–§4 that looks like a latent risk we haven't flagged (e.g., ENUM-based ordering, DATETIME vs timezone handling, session handling on shared hosting, the SQL library executing fixed queries as root)?
