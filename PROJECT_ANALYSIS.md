# BugTrail — Project Analysis Report

**Date**: 2026-10-27
**Scope**: full codebase review, live database inspection, and execution of the project's two shipped test suites against a running XAMPP stack (Apache 2.4.58, PHP 8.2.12, MariaDB 10.4.32).
**Companion documents**: `README.md` (setup), `FIX_REPORT.md` (fix log, incl. §8 runtime fixes), `docs/TEST_CASES.md` (63 manual cases), `docs/WORKFLOW.md`, `docs/DEMO_SCRIPT.md`.

---

## 1. Executive summary

BugTrail is a dependency-free, server-rendered defect lifecycle / QA / release tracker (PHP 8 + MariaDB on XAMPP). The codebase is **in very good shape for its purpose**: every SQL statement is prepared, every POST is CSRF-gated, every page carries a server-side role check, and the data model enforces its business rules (same-project integrity, immutable audit history, terminal-state consistency) at the database level rather than trusting the application.

Both shipped test suites now pass against the live stack: **`tools/run_db_tests.php` 42/42** and **`tools/run_web_tests.php` 54/54**. The web suite run surfaced one real application bug (QA Pass runs failed with HTTP 500 — §5.1) which is now fixed.

The main risks are **outside the code**: no backups, no version control, and the app connecting to MariaDB as `root`. The 25 Oct MariaDB crash showed exactly what those cost.

| Area | Verdict |
|---|---|
| Security (SQLi / XSS / CSRF / authz) | Strong — no injection surface found in review |
| Data integrity | Excellent — DB-level enforcement, 42/42 constraint tests pass |
| Code quality | High — consistent idiom, strict types, transactions, no dead code found |
| Tests | Two automated suites (96 assertions) green; 63 manual cases documented but unfilled |
| Docs | Good and mostly accurate; honest "Honest status" section in README |
| Operations (backups, VCS, deploy) | **Weak — highest-priority follow-ups** |

---

## 2. Inventory

| Kind | Files | Lines |
|---|---:|---:|
| PHP (pages 12, includes 5, config/tools 4) | 21 | 3,034 |
| JavaScript (progressive enhancement only) | 1 | 43 |
| CSS (single stylesheet) | 1 | 186 |
| SQL (schema 317, seed 250, migration 106, grants 33) | 4 | 706 |
| Docs (TEST_CASES 652, WORKFLOW 15, DEMO_SCRIPT 5) | 3 (+2 reports) | 672+ |

Largest files: `defect.php` (355), `includes/bootstrap.php` (340), `tools/run_web_tests.php` (295), `qa.php` (218), `tools/run_db_tests.php` (194).

**Architecture**: page-per-file PHP with a shared `includes/bootstrap.php` (config, strict-mode PDO, session, auth, project scoping, CSRF, escaping, error pages), `includes/layout.php` (nav/chrome), `includes/workflow.php` (lifecycle state machine), `includes/sqlrunner.php` (script splitting for seed/reset), `includes/sql_queries.php` (the SQL library's fixed examples). No framework, no Composer packages, no build step. The 43-line `app.js` only adds confirm dialogs, double-submit protection and copy-to-clipboard — the app works without JavaScript.

**Deployment**: canonical source in `...\OneDrive\Documents\Default Project\bugtrail\bugtrail`, served from `D:\xampp\htdocs\bugtrail`. The two copies are identical after this review (verified with `diff -rq`).

---

## 3. Database design (live-verified)

Schema object counts in the live `bugtrail` database:

| Object | Count | Notes |
|---|---:|---|
| Tables | 12 | users, projects, project_members, components, releases, defects, defect_history, fix_attempts, test_cases, test_runs, comments, attachments |
| Columns | 94 | all InnoDB, utf8mb4 / utf8mb4_unicode_ci |
| Views | 4 | v_open_defects, v_defect_summary_by_project, v_release_readiness, v_qa_failure_summary — all four consumed by pages |
| Foreign keys | 33 | incl. 7 **composite same-project FKs** (component/target/discovered release/reporter/assignee + test-case pair) |
| CHECK constraints | 6 | closed⇄closed_at consistency, Released⇄released_at, escape⇒discovered_release, is_active/is_active flags, test result domain |
| Triggers | 2 | reject UPDATE and DELETE on defect_history (audit trail is immutable) |
| Indexes | 37 | incl. `idx_defects_filter (project_id, status, priority, created_at)` used in the EXPLAIN lesson |

Design highlights worth keeping when extending:

- **Same-project integrity is in the database, not just the UI**: a defect cannot reference a component/release/reporter/assignee from another project even if someone bypasses the app. Seven dedicated composite FKs cover it; the test suite proves each one rejects cross-project data.
- **The lifecycle is a real state machine** (`includes/workflow.php`): every move is role-gated, some moves are only reachable via a fix attempt ('fix') or a QA run ('qa'), terminal outcomes require a justification note, and the UPDATE carries `WHERE status = <expected>` with a rowCount check — a clean optimistic-concurrency guard (defect.php additionally re-reads under `FOR UPDATE` inside a transaction).
- **Strict mode is forced per connection** (bootstrap `db()` prepends `STRICT_TRANS_TABLES`), which makes column widths and NOT NULLs actually bind — and is what exposed the `test_runs.actual_result` bug (§5.1).
- ENUM ordering is used deliberately so `ORDER BY status/severity` follows lifecycle/severity order.

Seed data (after reset): 7 users, 3 projects, 13 memberships, 6 components, 5 releases, 17 defects, 90 history rows, 7 fix attempts, 7 test cases, 6 test runs, 5 comments — sized so every dashboard tile and report is populated.

---

## 4. Security review

Checked by reading every file and by grep sweeps; nothing hostile found.

- **SQL injection**: every user-supplied value goes through prepared statements. The only two `db()->query()` calls (`sql_library.php`) run fixed string literals. Search input escapes `%`/`_`/`\` before LIKE; ORDER BY / column names come from a whitelist array; history filters regex-validate format before use.
- **XSS**: output consistently wrapped in `e()` (`htmlspecialchars` with `ENT_QUOTES`); no raw `$_GET`/`$_POST` echo found. SQL-library result cells are escaped.
- **CSRF**: `csrf_verify()` runs at the top of every state-changing POST handler (login, defect actions, QA runs, projects, releases, admin, logout, install). Tampered/missing tokens return **419**.
- **Auth & sessions**: bcrypt via `password_hash`/`password_verify`, `session_regenerate_id(true)` on login, 5-failure/30 s throttle, `is_active` re-checked on every request, `use_strict_mode`, HttpOnly/SameSite=Lax cookie, secure flag when HTTPS.
- **Authorization**: `require_role()` gate per page *and* per action; project access via `accessible_project_ids()`; developers additionally scoped to assigned-or-reported defects (`defect_scope()`). Cross-project access is enforced down to `fetch_defect_for()` (non-members get 404, proven by the web suite) and by the composite FKs even if PHP were bypassed.
- **Response headers**: `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: same-origin`, CSP `default-src 'self'` (with `unsafe-inline` styles and `data:` images — acceptable for a local app).
- **File hygiene**: `.htaccess` in `config/`, `database/`, `includes/`, `logs/`, `tools/` = `Require all denied`; root `.htaccess` blocks directory listings and serves nothing for `.sql .md .log .bak .ini`.
- **Installer**: `install.php` only accepts `127.0.0.1`/`::1` and refuses to run once users exist.
- **No** `eval`/`exec`/`shell_exec`/`system`/`passthru`/`proc_open`/`unserialize`, no md5/sha1 password use, no dynamic includes.

Residual items (accepted for a local demo, listed in §7): app connects as `root`, one shared demo password, `allow_reset = true`.

---

## 5. Bugs found and fixed during this review

### 5.1 QA "Pass" run → HTTP 500 (application bug — fixed)

`qa.php` inserted `actual_result` as `NULL` whenever the actual-result textarea was empty (`$actual ?: null`), but `test_runs.actual_result` is `TEXT NOT NULL`. Under the app's strict-mode connection, **recording a Pass run without notes always failed with SQLSTATE 23000 and a 500 page** — the most common happy-path action in the QA flow. (Fail/Blocked runs were unaffected because the form requires actual-result text for them; the bug was invisible on non-strict servers, which is why it survived.)

Fix: store the string as-is (empty string is valid for a Pass). Verified: the shipped web suite went 52/54 → **54/54**.

### 5.2 Web-suite status assertions could false-positive (test bug — fixed)

Five `run_web_tests.php` assertions checked `str_contains($body, 'Verified')` etc. — but every defect page renders the full lifecycle trail, so those words are always present. This masked the §5.1 failure (the suite showed "defect status Verified" as PASS while the POST had 500'd). Fixed: assertions now check the status badge class (`badge st-verified`, `st-closed`, `st-assigned`, `st-ready-for-qa`, `st-in-progress`).

### 5.3 PHP interpolated an undefined variable in the component flash (cosmetic — fixed)

`projects.php` flashed `"Component “$name” added."` — in PHP's byte-level string interpolation, the curly closing quote (bytes ≥ 0x80) is treated as part of the variable name, so PHP looked up `$name”`, found nothing, emitted a warning and rendered the flash **with an empty name**. The new `logs/app.log` (§5.4) caught the warning on the first run. Fix: braced interpolation `"{$name}"`; verified the flash now shows the component name.

### 5.4 Application errors were silently discarded (environment/observability — fixed)

`php.ini` pointed `error_log` at `D:\Xampp\php\logs\php_error_log`, but the `logs` folder did not exist, so every `[BugTrail]` exception vanished. Fix: `bootstrap.php` now sets `error_log` to the project's own (`.htaccess`-protected) `logs/app.log`; the missing PHP folder was also created.

*(Fixes from the previous session — seed.sql `USE`, SQL-library alias typo, auto-login removal, 419 status mapping — are recorded in `FIX_REPORT.md` §8 and not repeated here.)*

---

## 6. Test execution results (live, this review)

| Suite | Result | What it covers |
|---|---|---|
| `tools/run_db_tests.php` | **42/42 PASS** | schema+seed import into disposable `bugtrail_test`; all 4 views reconcile; FK/UNIQUE/ENUM/CHECK rejects; trigger-enforced history immutability; strict-mode VARCHAR truncation; composite same-project FKs (7 cases); savepoint rollback; index definitions |
| `tools/run_web_tests.php` | **54/54 PASS** | anonymous→login redirect; CSRF 419s; session regeneration on login; role walls for PM/Developer/Reporter; cross-project isolation (404 on foreign defect, list filtering); validation limits over HTTP; duplicate-advisory flow; full lifecycle New→Triaged→Assigned→In Progress→Ready for QA→(Fail→In Progress→fix→Pass)→Verified→Closed; admin member management; logout |
| SQL library (42 statements) | all run clean | every fixed example + verification query against the live DB |
| `php -l` (21 files) | clean | syntax |

Notes: the web suite **mutates** the demo database (creates project Q4, probe defects) and must be run against a freshly seeded DB — reseed before *and* after (`mysql -u root bugtrail < database/seed.sql`). After the run the demo DB was restored to pristine seed state. The disposable `bugtrail_test` database now holds the DB suite's seed copy by design.

`docs/TEST_CASES.md` still lists its 63 manual cases as "Not Run" — much of that ground is now covered by the two automated suites, but the document itself remains to be filled in (follow-up F6).

---

## 7. Limitations, risks and prioritized follow-ups

**F1 — Automated backups (highest value).** The 25 Oct crash was only survivable for BugTrail because its schema/seed are re-runnable; every other database on the server lost its data. Schedule a nightly `mysqldump --all-databases` via Windows Task Scheduler and back up `D:\xampp\mysql\bin\my.ini` (the crash began with that file being overwritten).

**F2 — Version control.** The source lives in OneDrive with no git history; the OneDrive↔htdocs divergence fixed earlier this week is what git prevents. `git init` in the project folder + a one-line copy-to-htdocs deploy step.

**F3 — Least-privilege DB account.** The app connects as `root`; `database/grants_demo.sql` already contains the recipe (`bt_app` with SELECT/INSERT/UPDATE/DELETE [+DROP only for the reset button] and read-only `bt_report`). Switching `config/config.php` to `bt_app` is a five-minute change that removes the largest single risk.

**F4 — Production posture flags.** Set `'allow_reset' => false` before any classroom session (the wipe-all button needs a typed confirmation, but it is still one fat-finger away); keep `debug => false` (already default).

**F5 — Attachments feature.** The `attachments` table exists (per PRD §14) but there is no upload UI. If implemented, it will need MIME/extension allow-listing, size caps, randomized stored names outside the web root, and `.htaccess` protection of the storage folder — the rest of the codebase sets a high bar; match it.

**F6 — Fill in `docs/TEST_CASES.md`.** 63 cases marked "Not Run"; many are now de-facto covered by the automated suites. Mark those as covered/passed and regenerate the PDF (`tools/make_test_pdf.js`) so the pre-presentation checklist is complete.

**F7 — Minor code notes (no action required).**
- `defect_new.php` calls `in_clause()` twice in one expression — harmless (pure function) but slightly wasteful; destructure once instead.
- The one shared demo password is by design; rotate it if the app ever leaves localhost.
- `install.php` has no automated test (it refuses to run once installed, which is why the suite can't drive it); TC-01/TC-02 cover its imports manually.
- `bugtrail_test` should be treated as disposable — anything created there by hand will be dropped on the next suite run.

**F8 — Environment notes.** MariaDB 10.4.32 enforces CHECK constraints correctly (suite-verified). XAMPP PHP `error_log` now dual-covered: project `logs/app.log` via bootstrap, plus the recreated `D:\Xampp\php\logs` folder.

---

## 8. Verdict

For its stated purpose — a self-contained, internet-free classroom demonstrator of a database-driven defect tracker — BugTrail is **production-quality code inside its scope**: correct authorization architecture, database-level integrity enforcement, immutable audit history, transactional writes with concurrency guards, and a genuinely useful two-suite test harness (96 automated assertions, all green). The defects found in this review were single-line issues surfaced precisely because the tooling works; both are fixed and re-verified. The outstanding work is operational (F1–F3), not architectural.
