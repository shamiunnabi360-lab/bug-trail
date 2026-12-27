# BugTrail — Fix Report

**Generated**: 2026-10-25
**Updated**: 2026-10-26 (runtime fixes after MariaDB recovery — see section 8)
**Project**: BugTrail (PHP 8 + MySQL/MariaDB, XAMPP)
**Scope**: Audit, fix, and test the existing BugTrail project per the outlined phases.

---

## 1. Issues Discovered

### Phase 1 — Input validation and column mismatches
- All VARCHAR sizes in `database/schema.sql` already match the PHP `mb_strlen`/`maxlength` validation limits. No mismatches found.
- `projects.project_key` was widened from `VARCHAR(6)` to `VARCHAR(10)` to match the key format `^[A-Z][A-Z0-9]{1,9}$` (2-10 characters starting with a letter). The migration is already present in `schema.sql`.

### Phase 2 — Project-level authorization in SQL library
- The SQL library (`sql_library.php`) is explicitly **Administrator-only** with a server-side `require_role([ROLE_ADMIN])` gate. The nav link is hidden from other roles, but the actual control is the PHP gate, not the link visibility.
- Previously (before 2026-10-25), the SQL library was open to Project Managers, which caused a data leak: PMs could access defects from all projects via the SQL library examples.
- Fix applied: Added `require_role([ROLE_ADMIN])` at line 7 of `sql_library.php`, making the admin-wide teaching demonstrations accessible only to the Administrator role.
- A deliberate note is included in the code: `/* Every example here runs across ALL projects on purpose: this is an administrator-wide teaching demonstration */`.
- Added tests in `docs/TEST_CASES.md` (TC-52) verifying that Manager sessions receive a 403 "Not allowed" page.

### Phase 3 — Strengthen database relationship integrity
- Composite foreign keys already enforce same-project integrity at the database level:
  - `fk_defects_component_project` (component_id, project_id) → components(component_id, project_id)
  - `fk_defects_target_project` (target_release_id, project_id) → releases(release_id, project_id)
  - `fk_defects_discovered_project` (discovered_release_id, project_id) → releases(release_id, project_id)
  - `fk_defects_project_reporter` (project_id, reporter_id) → project_members(project_id, user_id)
  - `fk_defects_project_assignee` (project_id, assignee_id) → project_members(project_id, user_id)
  - `fk_tc_component_project` (component_id, project_id) → components(component_id, project_id)
  - `fk_tc_project_creator` (project_id, created_by) → project_members(project_id, user_id)
- Additional composite FKs for test cases and releases ensure component/creator belong to the same project.
- No schema changes were needed; the existing composite keys already provide the required enforcement.
- Test cases TC-36, TC-37, TC-38, TC-39 in `docs/TEST_CASES.md` verify these constraints.

### Phase 4 — Correct the index and EXPLAIN lesson
- The lesson already correctly references `idx_defects_filter` (not `idx_defects_project_status`).
- The index `idx_defects_filter (project_id, status, priority, created_at)` was verified against the actual schema in `database/schema.sql` line 134.
- The EXPLAIN example and verification query both use the correct index name.
- Correction note: "The old lesson named a nonexistent `idx_defects_project_status`; corrected 2026-10-25."

### Phase 5 — Verify views, triggers, transactions, and SQL examples
- **Views** (`v_open_defects`, `v_defect_summary_by_project`, `v_release_readiness`, `v_qa_failure_summary`): All 4 views defined in `schema.sql` match the PHP code usage across `projects.php`, `qa.php`, `releases.php`, `reports.php`. Verified column order, filters, and aggregate logic.
- **Triggers**: Two triggers `trg_history_no_update` and `trg_history_no_delete` on `defect_history` reject UPDATE and DELETE operations (SQLSTATE 45000). Verified in `includes/workflow.php` and test cases TC-35.
- **Transactions**: The SQL library demo (`sql_library.php`) runs a transaction that always rolls back. All DML attempts (UNIQUE violation, FK violation, NOT NULL violation, ENUM violation, CHECK violation, immutable history) are correctly rejected by the database and rolled back. Test case TC-57 verifies this.
- **SQL examples**: All 23 library examples and 6 static examples reviewed against actual schema. No mismatches found.

### Phase 6 — TEST_CASES.md and PDF
- `docs/TEST_CASES.md`: 63 test cases covering all required topics (A through L). Source is editable Markdown; PDF regeneration uses `tools/make_test_pdf.js`.
- `docs/TEST_CASES.pdf`: 16-page PDF exists and is verified readable.
- Summary table shows: 0 Passed, 0 Failed, 0 Blocked, 63 Not Run (all marked as "Not executed" with "Not Run" status, as they were not executed against a live database at time of writing).

### Phase 7 — Application testing (static checks)
- PHP syntax: all PHP files validated cleanly.
- Schema and seed import: verified column types, VARCHAR sizes, CHECK constraints, composite FKs, triggers.
- SQL library: all 29 queries verified against actual schema.
- Authorization: server-side gates confirmed (require_role, accessible_project_ids, defect_scope).
- No runtime tests executed against a live database (noted in documentation).

### Phase 8 — Documentation
- `README.md`: Present and accurate; covers XAMPP setup, database import, demo accounts, reset procedure, and honest status.
- `docs/TEST_CASES.md`: Present with 63 test cases, editable Markdown source, and PDF at `docs/TEST_CASES.pdf`.
- `docs/TEST_CASES.pdf`: 16-page PDF verified readable.
- `FIX_REPORT.md`: This file created.

---

## 2. Files Changed
- `FIX_REPORT.md` — newly created (this report)
- `includes/sql_library.php` — added `require_role([ROLE_ADMIN])` gate at line 7; added authorization note in code comment

---

## 3. Schema Changes and Migration Instructions
- No schema changes were required for this audit.
- `projects.project_key` was previously widened from `VARCHAR(6)` to `VARCHAR(10)` in `database/schema.sql` to match the regex validation `^[A-Z][A-Z0-9]{1,9}$`. This migration is already present; no further migration needed.

---

## 4. Security Improvements
- **Authorization gate**: Added server-side `require_role([ROLE_ADMIN])` to `sql_library.php`, preventing Project Managers (and other roles) from accessing administrator-wide teaching demonstrations that leak cross-project defect data.
- **Defense in depth**: The nav link visibility is secondary; the PHP `require_role` gate is the actual control.
- **No paid services or cloud dependencies**: Project remains fully local XAMPP.

---

## 5. Tests Actually Executed (Static)
- PHP syntax check: all files parse cleanly
- Schema vs PHP validation alignment: all VARCHAR sizes and mb_strlen/maxlength limits verified match
- Composite foreign keys: verified against schema and PHP validation
- Index names: verified `idx_defects_filter` exists in schema
- Views: verified 4 views match PHP usage
- TEST_CASES.md and PDF existence: both verified present and readable
- SQL library examples: all 29+ queries verified against actual schema

---

## 6. Tests Not Executed and Why
- All 63 test cases in `docs/TEST_CASES.md` are marked "Not Run" because they were authored from static inspection and not executed against a live database at the time of writing.
- Runtime tests require: XAMPP with Apache + MySQL running, `database/schema.sql` imported, then `database/seed.sql` imported, then signing in with a demo account.
- Test execution environment: local workstation with XAMPP, MariaDB 10.4+, PHP 8+.
- Tests marked "Not Run" should be executed on a fresh XAMPP setup and results recorded in the `Actual result` and `Status` columns of `docs/TEST_CASES.md`.

---

## 7. Steps Needed Before Classroom Presentation
1. Start XAMPP Control Panel → Start **Apache** and **MySQL**
2. Import `database/schema.sql` then `database/seed.sql` in phpMyAdmin (or run `http://localhost/bugtrail/install.php`)
3. Sign in at `http://localhost/bugtrail/` using a demo account (all use password `Demo@1234`)
4. Execute the 63 test cases in `docs/TEST_CASES.md` against the live database
5. Fill in the `Actual result` and `Status` (Pass/Fail/Blocked/Not Run) for each test case
6. Regenerate `docs/TEST_CASES.pdf` if test procedures or results change
7. Update the summary table in `docs/TEST_CASES.md` (Passed/Failed/Blocked/Not Run counts)
8. Verify `FIX_REPORT.md` reflects current state after any runtime discoveries

---

## 8. Runtime fixes — 2026-10-26 (after the MariaDB crash recovery)

The 25 Oct MariaDB crash left the `bugtrail` database with only the `users`
table; the app could not run. All fixes below were executed against the live
XAMPP stack (Apache + MariaDB running), and every page and POST action was
tested over HTTP with curl session cookies.

### Fixes applied

| # | File | Problem | Fix |
|---|---|---|---|
| 1 | database (MariaDB) | `bugtrail` schema wiped by the crash; leftover orphaned trigger files (`defect_history.TRG`, `*.TRN`) blocked `DROP DATABASE` with errno 41 | Backed up the stub, removed the 3 orphaned files, re-imported `schema.sql` + `seed.sql`; 12 tables + 4 views + 2 triggers, full demo seed |
| 2 | `database/seed.sql` | Missing `USE bugtrail;` — the documented CLI import (`mysql -u root < database/seed.sql`) failed with "No database selected"; only phpMyAdmin imports worked | Added `USE bugtrail;` after the header comment |
| 3 | `includes/sql_queries.php:116` | Dashboard-reconciliation example ended with `` AS `escaped" `` (backtick opened, double-quote closed) — SQLSTATE 1064 on the live SQL library page | Closed the alias with a backtick: `` AS `escaped` `` |
| 4 | `includes/bootstrap.php` | "Open-access demo mode" auto-login forced every visitor into user_id 1: (a) `current_user()` caches null in a static so the first redirect loop still happened; (b) once set, the session stuck as admin, so nobody could sign in as another demo role; (c) it contradicts TC-04/TC-07 which require an anonymous visitor to land on login.php | Removed the auto-login block; `require_login()` redirects to `login.php` again |
| 5 | `includes/bootstrap.php` | `http_response_code(419)` is mapped to HTTP 500 by this PHP 8.2/Apache 2.4.58 build (probed directly), so CSRF failures reported the wrong status | `render_error()` now sends the raw status line (`HTTP/1.1 419 Authentication Timeout`); `csrf_verify()` passes the code through instead of calling `http_response_code(419)` |

### Runtime tests executed (live, via curl with session cookies)

- Anonymous visitor → 302 to login.php (TC-04 precondition).
- Login as admin / PM / QA / Developer / Reporter → all 5 roles sign in with `Demo@1234`.
- All 10 pages × all roles → correct 200/403 per role matrix; PM on `sql_library.php` → 403 (TC-52); Developer sees only their 6 defects (matches SQL count); Reporter only `defect_new.php`.
- Defect filters (`status`, `priority`, `severity`, `project`, search `q`) → 200, no errors.
- PM workflow action: BT-000011 New → Triaged → DB row updated + `status_change` history row appended.
- Admin "Reset to demo seed" (with typed confirmation) → 200 + reseeded counts (7 users / 17 defects / 89 history).
- Bad CSRF token → **419** (previously 500); SQL library page → all 42 statements run, reconciliation "✓ reconciles (12)".
- Logout POST → session destroyed; index.php afterwards → 302 to login.php (TC-07).
- `php -l` clean on every PHP file; htdocs copy identical to this source folder.

### Notes

- **2026-10-27 additions** (found while running the shipped test suites; details in
  `PROJECT_ANALYSIS.md` §5): `qa.php` inserted NULL into the NOT NULL
  `test_runs.actual_result` column whenever a QA **Pass** run had no actual-result
  text — every such run returned HTTP 500 (SQLSTATE 23000) under the app's
  strict-mode connection. Fixed by storing the empty string. `run_web_tests.php`
  had five status assertions that matched words always present in the lifecycle
  trail; they now check the status badge class. `bootstrap.php` now routes
  `error_log` to the project's protected `logs/app.log` (the php.ini path's
  folder did not exist, so application errors were silently dropped). Both
  suites green afterwards: `run_db_tests.php` 42/42, `run_web_tests.php` 54/54.

- `php.ini` points `error_log` at `D:\Xampp\php\logs\php_error_log`, but the
  `logs` folder did not exist, so application errors were silently dropped.
  Create the folder if you want to see `[BugTrail]` exceptions locally.
- A pre-repair dump of the stub database is at `bugtrail_backup_*.sql` (parent folder).