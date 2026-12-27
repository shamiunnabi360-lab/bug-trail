# BugTrail — Final SQL Readiness Report

Date: 2026-11-01
Auditor stance: evidence-first. Every PASS below comes from a statement that was
executed against a real MariaDB instance; nothing is marked PASS because it
"looks correct".

## 1. Environment and evidence base

| Item | Value |
|---|---|
| Application | BugTrail (PHP 8.2.12, no framework) |
| Database server | MariaDB 10.4.32, InnoDB, utf8mb4 |
| Mode | `STRICT_TRANS_TABLES` forced per PDO connection |
| Original database | `bugtrail` — read-only for the audit; verified unchanged (7 users / 3 projects / 17 defects / 89 history / 13 members) |
| Pre-audit backup | `C:\Users\shami\AppData\Local\bugtrail_sql_audit_backups\bugtrail_pre_audit_20261031.sql` (50,195 bytes) |
| Disposable databases | `bugtrail_sql_audit` (app copy), `bugtrail_sql_audit_db` (DB suite) — both created by this audit |
| Unrelated databases | untouched (`assignmentdb`, `college`, `edulink_db`, …) |
| Schema identity | object counts and a column-definition MD5 are identical in `bugtrail` and `bugtrail_sql_audit` (`f2b483fce514ab3ee15de8710aee1851`) |

Executed evidence (logs in `docs/sql-audit/evidence/`):

| Suite | Result | Log |
|---|---:|---|
| Database suite (`tools/run_db_tests.php`) | **42 / 42** | `db_suite.log` |
| HTTP web suite (`tools/run_web_tests.php`) | **54 / 54** | `web_suite.log` |
| Showcase probes (`tools/run_showcase_probes.php`) | **54 / 54** | `probe_suite.log` |
| SQL library reconciliation | **21 / 21 queries + 21 / 21 independent verify queries** | `library_results.json` |
| Read-only page sweep (all roles, all pages) | **146 / 146** | `page_sweep.json` |
| Showcase script (Parts A + B; C/D by design) | clean run, state unchanged | `showcase_run.log` |
| SQL call-site coverage | 105 / 105 app call sites observed in traces | `trace_coverage.json` |

Total executed statements catalogued: **160** = 105 application call sites +
42 library statements (21 query + 21 verify) + 13 live-demo statements.
Total assertions recorded: **317**.

## 2. The ten questions

| # | Question | Verdict |
|---:|---|---|
| 1 | Does BugTrail's database schema correctly support its application? | **YES** |
| 2 | Are all SQL queries syntactically correct? | **YES** |
| 3 | Have all SQL queries been executed? | **YES** (160/160 executable; see scope note) |
| 4 | Do all queries produce correct results? | **YES** |
| 5 | Are all joins and relationships correct? | **YES** |
| 6 | Are transactions and constraints working? | **YES** |
| 7 | Are views and triggers working? | **YES** |
| 8 | Are SQL operations secure? | **YES** (application level; one deployment area NOT VERIFIED) |
| 9 | Are database-backed workflows working? | **YES** |
| 10 | Is BugTrail ready for a DBMS lab showcase? | **YES** (with the conditions in section 8) |

## 3. Answers with evidence

### Q1 — Schema supports the application: YES

- 12 base tables, 4 views, 2 triggers, 33 foreign keys (7 of them composite
  same-project keys), 6 CHECK constraints, 36 non-PRIMARY indexes. Confirmed
  from `information_schema` and `database/schema.sql`.
- Every feature in the UI maps to at least one verified statement: authentication,
  projects/members, components, releases, defects, triage, fixes, QA runs, test
  cases, comments, history, dashboard, reports, admin reset. Coverage matrix:
  `SQL_QUERY_TEST_REPORT.md` section 4.6 (118-row matrix).
- 105/105 application SQL call sites were observed in the instrumented trace
  while the full HTTP suite ran; none is dead or missing from the schema.

### Q2 — Syntax correctness: YES

- All 160 executable statements ran on MariaDB 10.4.32. The only failures were
  the **intentional** constraint/trigger probes in the DB suite and showcase
  Part C, each of which failed with the exact expected error code
  (1062, 1265, 1452, 1644, 4025), not with a syntax error.
- Static, copy-ready examples in `includes/sql_queries.php` were reviewed but
  are not executed by the application (see Q3 scope note).

### Q3 — All queries executed: YES (with an explicit scope note)

- 160/160 catalogued executable statements were executed: 42 DB-suite
  statements, 21 library queries with 21 independent verification queries,
  13 live-demo statements, plus the application call sites exercised by the
  HTTP suites and page sweep.
- Not executed, by design:
  - the 6 **static, copy-ready** examples in `includes/sql_queries.php`
    (`CREATE DATABASE`/`INSERT`/`UPDATE`/`DELETE`/transaction/GRANT); they are
    display-only text, not runtime queries;
  - `database/grants_demo.sql` (would create database users; see section 7);
  - the commented destructive examples in showcase Part D.
- No statement was labelled PASS without execution.

### Q4 — Correct results: YES

- Library reconciliation: every query's result was checked against an
  independent `verify` query (row count, SUM, or displayed value) — 21/21.
- Dashboard tiles matched direct COUNT queries (open 12, critical open 2,
  ready for QA 2, failed QA runs 1, reopened 1, escaped 2 on the demo seed).
- Aggregate totals reconcile: status counts sum to 17 defects; per-project
  summary sums to 17; release blockers (5) equal the view's
  `unresolved_high_critical` sum for Planned/In QA releases.
- Reporting semantics that are intentionally historical vs. current are
  documented (P-08): the dashboard closed trend uses `closed_at`, while
  history retains every closure event.

### Q5 — Joins and relationships: YES

- INNER/LEFT JOIN behaviour verified against row counts: 17 defects with all
  four unassigned rows preserved by the LEFT JOIN; 5 release blockers; 10
  history events for BT-000002; 1 QA-failure row.
- Composite FKs enforced at the database level and proven by rejection probes:
  - defect component from another project → `fk_defects_component_project`
    (1452);
  - reporter/assignee who is not a project member → `fk_defects_project_*`
    (1452);
  - test-case component from another project → `fk_tc_component_project`
    (1452).
- Cross-project access isolation: 146/146 page-sweep checks passed, including
  member/non-member and missing-project cases; no cross-project data leaked.

### Q6 — Transactions and constraints: YES

- `start transaction → insert/update → select → rollback` demonstrated for
  projects, defects and components; post-rollback state verified unchanged.
- The application uses `SELECT ... FOR UPDATE` and optimistic
  `UPDATE ... WHERE status = from` with `rowCount()` checks in the defect
  workflow; the workflow suite verified rejected invalid transitions and
  preserved row/history counts.
- All 6 CHECK constraints reject bad data: terminal status without
  `closed_at`, `Released` without `released_at`, escaped without a discovered
  release, invalid test result, invalid boolean flags.
- Known limit (P-02, accepted): Admin reset runs 12 `TRUNCATE`s (implicit
  commits) and is therefore not atomic. It is idempotent and re-runnable; a
  failure mid-reset can leave a partially seeded demo database. This is an
  operational risk, not a transactional-correctness failure of application
  write paths.

### Q7 — Views and triggers: YES

- All 4 views return reconciled results:
  `v_open_defects` (12), `v_release_readiness` (5 rows, 5 blockers),
  `v_defect_summary_by_project` (3 rows, 17 defects), `v_qa_failure_summary`
  (1 row).
- Both triggers reject tampering:
  `UPDATE defect_history` → ERROR 1644 “defect_history is immutable: UPDATE rejected”;
  `DELETE FROM defect_history` → ERROR 1644 “... DELETE rejected”.
- Known limit: `TRUNCATE TABLE defect_history` does **not** fire row triggers
  and is used by `seed.sql`. It is documented as a destructive operation in
  showcase Part D; it is not exposed through the UI.

### Q8 — SQL security: YES (application level); deployment area NOT VERIFIED

Verified:

- No SQL injection: every user-supplied value is bound through PDO prepared
  statements with `ATTR_EMULATE_PREPARES = false`; dynamic `IN (...)` lists use
  generated placeholders or integer casts; ORDER BY/filter choices are
  whitelisted; the SQL library is fixed strings, admin-only, and cannot accept
  user SQL.
- Authorization is enforced in SQL: role checks plus project scoping
  (`can_access_project`, membership joins) on every defect/project/release/QA
  page; 146/146 sweep checks confirmed isolation.
- CSRF tokens on all state-changing POSTs; output escaped; session
  regeneration on login; bcrypt password hashes.
- Duplicate e-mail, duplicate keys and cross-project references are rejected
  by UNIQUE/FK constraints, so direct SQL cannot silently create them.

Not verified / residual:

- `database/grants_demo.sql` (least-privilege DB account) was not executed;
  the app runs as XAMPP `root`. For a shared deployment, create a restricted
  user and test it.
- Login throttling is stored per session (P-05), so a new session resets the
  counter; this is application-level, not SQL, but relevant to “secure”.
- Concurrency races on check-then-insert (P-07) are not stress-tested.

### Q9 — Database-backed workflows: YES

End-to-end behaviour executed through the real UI over HTTP:

- Full lifecycle: New → Triaged → Assigned → In Progress → Ready for QA →
  Verified → Closed; each transition inserted the expected history row and
  updated the defect.
- Failed QA returned the defect to In Progress (`Ready for QA → In Progress`)
  with a `qa_result = Fail` history event and a failed `test_runs` row.
- Reopen from terminal status increments `reopen_count`, sets `closed_at`
  to NULL, and appends history; the earlier Closed event remains.
- Assignment/severity/priority/component/release changes append typed history
  rows only when the value actually changes.
- Comments insert with author and are visible; release readiness blocks
  release changes while unresolved High/Critical defects exist.
- Admin reset restores exactly 7 users / 3 projects / 17 defects / 13 members
  / 89 history rows (probe TC-03).

### Q10 — Ready for a DBMS lab showcase: YES, with conditions

The schema is rich enough to demonstrate every requested concept (DDL, keys,
constraints, indexes, joins, aggregates, subqueries, views, transactions,
triggers, prepared statements), the data is consistent, and the showcase
script is verified. Conditions:

1. Use the demo seed, not real data; take a backup before the session.
2. Do not claim concurrency or high-load results — they were not tested.
3. Do not demonstrate `TRUNCATE`/`DROP` as if they were protected; they bypass
   the immutability triggers by design.
4. Keep `allow_reset` at its demo value only while demonstrating reset; set it
   to `false` otherwise (P-03).
5. Present the known limitations in section 6 honestly if asked.

## 4. Verified strengths

- Normalised schema with real integrity: 33 FKs, 7 composite same-project FKs,
  6 CHECK constraints, 7 unique keys, 36 indexes.
- Immutable audit trail enforced by triggers, with history written for every
  meaningful change.
- Consistent “open” definition centralised in views; reporting reconciles with
  base tables.
- Parameterised SQL everywhere; no string-concatenated user input; no dynamic
  table/column names from request data.
- Lifecycle rules enforced in one place (`includes/workflow.php`) and backed by
  optimistic concurrency + `FOR UPDATE`.
- Reproducible seed data and a one-click reset suitable for demos.
- All SQL was executed against a real server; the original database and
  unrelated databases were left untouched.

## 5. Remaining defects

| ID | Severity | Defect | Status / impact |
|---|---|---|---|
| P-01 | High | Install/reset used hard-coded `bugtrail` name | **Fixed**; retargets to `config.db.name` |
| P-04 | Medium | Impossible date → HTTP 500 | **Fixed**; validated with `DateTimeImmutable` |
| P-09 | Low | Toggle non-existent user reported success | **Fixed**; `rowCount()` guard |
| P-14 | Low | Probe int-vs-string assertion | **Fixed** (test tooling) |
| P-15 | Low | Test DB rename rewrote demo e-mails | **Fixed** (test tooling) |
| P-02 | Medium | Admin reset not atomic (TRUNCATE commits) | Accepted; idempotent, demo-only |
| P-03 | Medium | `allow_reset => true` by default | Accepted; change outside demos |
| P-05 | Low | Login throttle per session | Accepted; app-level |
| P-06 | Low | `test_runs` can mix projects via direct SQL | Accepted; app validates, schema gap |
| P-07 | Low | Check-then-insert races → duplicate-key 500 | Accepted; UNIQUE protects data |
| P-08 | Low | “Closed” trend ignores reopen history | Accepted; reporting semantic |
| P-10 | Low | Membership removal has no owner guard | Accepted; product decision |
| P-11 | Low | Test cases cannot be edited/deactivated | Gap; out of SQL-fix scope |
| P-12 | Low | `attachments` table unused | Gap; documented as deferred |
| P-13 | Low | Some historical docs still stale | Partial; README updated, old test-case table superseded |

No open High-severity SQL defect remains.

## 6. Unverified areas

| Area | Why not verified |
|---|---|
| Concurrency / parallel sessions | No load or race harness was run. Races around check-then-insert (P-07) and `FOR UPDATE` contention remain theoretical. |
| `database/grants_demo.sql` | Executing it creates database users; not run against the audit server. Least-privilege operation is therefore unproven. |
| Browser JavaScript / UX | Suites use HTTP requests (cURL), not a browser. JS behaviours (modals, confirmations, client-side validation) were not exercised. |
| MySQL 8.0.16+ | Only MariaDB 10.4.32 was available. The schema claims MySQL 8 compatibility; syntax is standard, but it was not executed there. |
| Time-dependent reports | `BETWEEN NOW()-14 days`, average open age and dashboard trends depend on the clock; verified at one point in time, not frozen. |
| Attachments upload | No UI exists (P-12), so there is no query to execute. |
| Email/password reset delivery | No mail path is part of the SQL scope. |

## 7. Critical fixes before the showcase

No code or schema fix is required to run the showcase. The high-severity issues
found (P-01) and the visible failures (P-04, P-09) are fixed and re-tested.

Before the session, do these operational checks:

1. Confirm `config/config.php` `db.name` points at the database you intend to
   demo; reset/install now honour it.
2. Take a fresh backup (`mysqldump`) and keep it outside the web root.
3. Re-run `tools/run_db_tests.php` and `tools/run_web_tests.php`; expect
   42/42 and 54/54 on a freshly seeded database.
4. Decide whether to leave `allow_reset` enabled; if the demo does not include
   reset, set it to `false`.
5. Rehearse the showcase in the order of `BUGTRAIL_SQL_SHOWCASE.sql`; remember
   that Parts C and D are expected-to-fail / do-not-run examples.

## 8. Evidence index

| Artefact | Location |
|---|---|
| Inventory, objects, problems | `docs/sql-audit/SQL_AUDIT_INVENTORY.md` |
| Test report (317 assertions, 160 statements) | `docs/sql-audit/SQL_QUERY_TEST_REPORT.md` |
| Teacher walkthrough | `docs/sql-audit/TEACHER_SQL_EXPLANATION_GUIDE.md` |
| Verified demo queries | `docs/sql-audit/BUGTRAIL_SQL_SHOWCASE.sql` |
| Fixes and migration status | `docs/sql-audit/SQL_FIXES_AND_MIGRATIONS.md` |
| Suite logs and JSON results | `docs/sql-audit/evidence/` |
| Schema fingerprint | `docs/sql-audit/evidence/schema_fingerprint.txt` |
| SQL trace (105 call sites) | `docs/sql-audit/evidence/trace_coverage.json` |

## 9. Final statement

BugTrail's SQL implementation is **correct, consistent and demonstrable** on
the tested environment. The schema, constraints, views and triggers behave as
designed; all executable statements were run; the five confirmed defects were
fixed and re-tested; the original database and unrelated databases were not
modified. The remaining items are documented, low-to-medium operational risks
and clearly labelled unverified areas — not hidden failures.

Verdict: **ready for the DBMS lab showcase**, provided the conditions in
section 3 (Q10) are followed and no claims are made about the unverified areas
in section 6.
