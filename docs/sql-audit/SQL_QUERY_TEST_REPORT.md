# BugTrail — SQL Query Test Report

**Project:** BugTrail defect lifecycle / QA / release tracker  
**Audit date:** 2026-11-01  
**Database under test:** MariaDB 10.4.32 (XAMPP), database `bugtrail_sql_audit` (disposable copy)  
**Application under test:** PHP 8.2.12 (ZTS), disposable copy at `%LOCALAPPDATA%\bugtrail_sql_audit_app`  
**Original database:** `bugtrail` — backed up and never modified during this audit

---

## 1. Executive summary

| Metric | Value |
|---|---:|
| SQL statements catalogued | **160** |
| — application call sites | 105 |
| — SQL-library statements (21 queries + 21 verification queries) | 42 |
| — SQL-library live-demo statements | 13 |
| Statements executed at least once | **160** |
| Passed | **160** |
| Failed | **0** |
| Not run | **0** |
| Blocked | **0** |
| Schema migrations required | **0** (schema fingerprint unchanged) |
| Defects found | 2 functional (P-04, P-09) + 3 safety/tooling (P-01, P-14, P-15) |
| Defects fixed and re-tested | **5** |
| Automated assertions executed | **317** (42 DB + 54 HTTP + 54 probes + 21 library + 146 page/role checks) |
| Assertion failures | **0** |

The audit executed every catalogued statement against a disposable copy of the seeded
database, reconciled every teaching-library query with its independent verification query,
drove the complete defect lifecycle through real HTTP requests, and swept all pages for
every role. Two genuine application defects were reproduced and fixed (invalid release date
→ HTTP 500; unknown-user toggle reported success). Three safety/tooling defects were fixed
(script retargeting, two test-harness bugs). No schema change was necessary.

**Verdict for database correctness: PASS** — with the residual risks listed in §6.

---

## 2. Environment and safety

| Item | Value |
|---|---|
| PHP | 8.2.12 (ZTS, Visual C++ 2019 x64) |
| Database | MariaDB 10.4.32 |
| Backup | `%LOCALAPPDATA%\bugtrail_sql_audit_backups\bugtrail_pre_audit_20261031.sql` (50,195 bytes) |
| Disposable DB | `bugtrail_sql_audit` (schema + seed imported from the shipped files) |
| Disposable test DB (DB suite) | `bugtrail_sql_audit_db` |
| Instrumented app copy | `%LOCALAPPDATA%\bugtrail_sql_audit_app` (config points to `bugtrail_sql_audit`) |
| SQL trace | `%LOCALAPPDATA%\bugtrail_sql_audit_work\sql_trace_all.log` (6,117 executions, 290 distinct SQL texts, 138 distinct call-site lines) |

Safety rules observed:

1. `bugtrail` was dumped before any work and was **never** the target of a mutating test.
2. All mutation ran against `bugtrail_sql_audit` (or `bugtrail_sql_audit_db` for the DB suite).
3. The disposable app copy's `database/schema.sql` / `seed.sql` were retargeted to
   `bugtrail_sql_audit`, so the probe suite's final admin reset could not touch `bugtrail`.
4. Unrelated databases (`assignmentdb`, `college`, `edulink_db`, `midterm`, …) were never
   opened.
5. The original `bugtrail` row counts after the audit remain **7 users / 3 projects /
   17 defects / 89 history rows / 0 Q4 project**, identical to the pre-audit baseline.
6. Schema fingerprints are identical between `bugtrail` and `bugtrail_sql_audit`:
   `12 tables / 4 views / 2 triggers / 33 FKs / 6 CHECKs / 36 non-PRIMARY indexes`,
   column-definition MD5 `f2b483fce514ab3ee15de8710aee1851`.

---

## 3. Method

1. **Inventory first** — every PHP file was opened and every SQL call site catalogued
   (`SQL_AUDIT_INVENTORY.md`).
2. **Instrumented execution** — the disposable copy's `db()` used a logging PDO subclass
   that recorded `prepare/query/exec` with the calling page and line. The trace is the
   evidence that a call site actually ran.
3. **Existing suites re-run, not trusted** — DB suite (42 assertions, own disposable DB),
   HTTP suite (54 assertions), showcase probes (54 assertions).
4. **Independent library harness** — executed the 21 library queries and their 21
   verification queries inside `START TRANSACTION READ ONLY`, reconciling `rows`,
   `sum:<column>` and `show` comparisons.
5. **Full page/role sweep** — 146 read-only HTTP checks covering anonymous, Administrator,
   Project Manager, Developer, QA and Reporter access, 22 defect-filter/sort variants,
   every seeded defect, every release, QA tabs and report windows.
6. **Targeted boundary probes** — SQL-injection strings in filters/search/sort, invalid
   calendar dates, id tampering, CSRF, login throttling, cross-project access, duplicate
   creation, admin user creation and demo reset.
7. **Fix and re-test** — every reproduced defect was fixed in the project source, linted,
   and the full cycle re-run.

---

## 4. Test results

### 4.0 Test record format

Every suite below records the same fields. For the compact area tables the field is
implicit in the listed command and log; for individual queries the ID row carries it.

| Field | Where it appears |
|---|---|
| Test ID | `TC-xx` (web/probes), `SL-xx` (library), `WF-xx` / `BOOT-xx` / `DASH-xx` / `DD-xx` / `DN-xx` (call-site matrix) |
| Query or feature tested | Source, Feature or Purpose column |
| Objective | Subsection title plus the Purpose column |
| Preconditions | Section 2 (disposable seeded database, authenticated role) plus the command at the start of each subsection |
| Test steps | The command shown for the suite; manual probes state the request and input inline |
| Expected result | “Expected = Actual” column, the stated row count, or the expected rejection |
| Actual result | Measured row count, HTTP response, or database error code from the run |
| Status | PASS / FAIL / NOT RUN / BLOCKED |
| Evidence or source location | Log path under `evidence/` and `file:line` of the query or feature |

Worked example of one record:

| Field | Value |
|---|---|
| Test ID | SL-03 |
| Query or feature | `SELECT status, COUNT(*) … GROUP BY status` — status counts |
| Objective | Prove the aggregate result reconciles with an independent COUNT |
| Preconditions | `bugtrail_sql_audit` freshly seeded; read-only transaction; Administrator session |
| Steps | Run the library harness; execute the query and its `verify` query; compare |
| Expected result | 11 status groups whose counts sum to 17 |
| Actual result | 11 rows; `sum:defect_count` = 17 |
| Status | PASS |
| Evidence | `includes/sql_queries.php:26-27`; `evidence/library_results.json` |

### 4.1 Database structure and constraint suite — 42/42 PASS

Command: `php tools/run_db_tests_audit.php` (copy of the shipped suite, targeted at
`bugtrail_sql_audit_db`). Log: `evidence/db_suite.log`.

| Area | Assertions | Result |
|---|---:|---|
| Fresh import + seeded row counts | 5 | PASS |
| View results (`v_open_defects`, `v_defect_summary_by_project`, `v_release_readiness`, `v_qa_failure_summary`) | 4 | PASS |
| UNIQUE / ENUM / CHECK constraints | 5 | PASS |
| History immutability triggers (UPDATE and DELETE rejected, SQLSTATE 45000) | 2 | PASS |
| Strict `VARCHAR(200)` (no silent truncation) | 1 | PASS |
| Composite same-project foreign keys (component, target release, discovered release, reporter, assignee, test-case component, test-case creator) | 7 | PASS |
| Membership enforced for assignee; member removal blocked while referenced | 2 | PASS |
| Release version unique per project | 1 | PASS |
| Transaction rollback restores state | 1 | PASS |
| `idx_defects_filter` definition and absence of the wrong lesson index | 2 | PASS |
| Composite child indexes present | 1 | PASS |
| Composite FK existence (7 named constraints) | 7 | PASS |
| **Total** | **42** | **42 PASS / 0 FAIL** |

### 4.2 HTTP integration suite — 54/54 PASS

Command: `php tools/run_web_tests.php http://127.0.0.1:8095`. Log: `evidence/web_suite.log`.

| Area | Assertions | Result |
|---|---:|---|
| Anonymous redirects, CSRF rejection (419), wrong password, session-id regeneration | 6 | PASS |
| Role walls (admin/PM/developer/QA/reporter) on every protected page | 12 | PASS |
| Project creation, duplicate/invalid key validation, cross-project component rejection | 6 | PASS |
| Defect title length limits, duplicate advisory and confirmed duplicate creation | 5 | PASS |
| Cross-project isolation (non-member 404, list hiding, QA role wall) | 6 | PASS |
| Full lifecycle New → Triaged → Assigned → In Progress → Ready for QA → QA Fail → In Progress → Ready for QA → Verified → Closed | 15 | PASS |
| Comments, admin non-member read access, logout | 4 | PASS |
| **Total** | **54** | **54 PASS / 0 FAIL** |

### 4.3 Showcase probes — 54/54 PASS

Command: `php tools/run_showcase_probes.php http://127.0.0.1:8095`. Log:
`evidence/probe_suite.log`. The probe suite ends with the admin reset (TC-03), leaving the
database at the pristine seed. It covers the `docs/TEST_CASES.md` areas not asserted by the
two shipped suites, including:

- Login throttling (TC-06), deactivated-user login (TC-08), forged transition rejection (TC-09).
- Release validation/isolation/locking (TC-13, TC-20a–d, TC-49).
- Project key boundaries (TC-24, TC-25b, TC-19b).
- Input limits for defects, comments, fixes, test cases, environment (TC-29–TC-31).
- History behaviour (TC-50a/b), invalid transitions (TC-42a–c), QA fail/reopen (TC-43–TC-46).
- Duplicate/Won't-Fix notes, escape marking (TC-47, TC-48), audit filter (TC-51), user
  deactivation rules (TC-23a/b), and admin reset (TC-03).

> TC-03 previously failed because the probe compared PDO integers with strings. The reset
> itself had restored exactly 7 users / 3 projects / 17 defects / 13 members. The assertion
> was corrected (P-14); the suite now passes 54/54 on repeated runs.

### 4.4 SQL teaching library — 21/21 PASS (+21 verification queries)

Command: `php run_library_audit.php <audit-app> library_results.json`, executed inside
`START TRANSACTION READ ONLY`. Log: `evidence/library_results.json`.

| ID | Source | Feature | Result | Verification | Expected = Actual | Status |
|---|---|---|---|---|---|---|
| SL-01 | `includes/sql_queries.php:16-17` | Early-stage work, most urgent first | 6 rows | row count | 6 = 6 | PASS |
| SL-02 | `includes/sql_queries.php:21-22` | Defect with project, reporter and assignee | 17 rows | row count | 17 = 17 | PASS |
| SL-03 | `includes/sql_queries.php:26-27` | Defect counts by status | 11 rows | `sum:defect_count` | 17 = 17 | PASS |
| SL-04 | `includes/sql_queries.php:31-32` | Components with at least five defects | 1 row | row count | 1 = 1 | PASS |
| SL-05 | `includes/sql_queries.php:36-37` | Average days to close per project | 2 rows | `sum:closed_defects` | 2 = 2 | PASS |
| SL-06 | `includes/sql_queries.php:41-42` | Open defects older than average open age | 3 rows | show | verify 11.17 days | PASS |
| SL-07 | `includes/sql_queries.php:46-47` | Projects with no defects (NOT EXISTS) | 1 row | row count | 1 = 1 | PASS |
| SL-08 | `includes/sql_queries.php:51-52` | Releases with unresolved Critical defects | 1 row | row count | 1 = 1 | PASS |
| SL-09 | `includes/sql_queries.php:56-57` | Query `v_open_defects` | 12 rows | row count | 12 = 12 | PASS |
| SL-10 | `includes/sql_queries.php:61-62` | Query `v_release_readiness` | 5 rows | row count | 5 = 5 | PASS |
| SL-11 | `includes/sql_queries.php:66-67` | `v_defect_summary_by_project` | 3 rows | `sum:total_defects` | 17 = 17 | PASS |
| SL-12 | `includes/sql_queries.php:71-72` | QA failures per defect | 1 row | `sum:failed_runs` | 1 = 1 | PASS |
| SL-13 | `includes/sql_queries.php:76-77` | Blockers list as plain JOIN | 5 rows | row count | 5 = 5 | PASS |
| SL-14 | `includes/sql_queries.php:81-82` | Title search (LIKE) | 3 rows | row count | 3 = 3 | PASS |
| SL-15 | `includes/sql_queries.php:86-87` | Defects reported in the last 14 days | 10 rows | row count | 10 = 10 | PASS |
| SL-16 | `includes/sql_queries.php:91-92` | Unassigned / no-release open defects | 4 rows | row count | 4 = 4 | PASS |
| SL-17 | `includes/sql_queries.php:96-97` | Latest five test runs | 5 rows | row count | 5 = 5 | PASS |
| SL-18 | `includes/sql_queries.php:101-102` | UNION work queue | 11 rows | row count | 11 = 11 | PASS |
| SL-19 | `includes/sql_queries.php:106-107` | History of reopened defect BT-000002 | 10 rows | row count | 10 = 10 | PASS |
| SL-20 | `includes/sql_queries.php:111-112` | EXPLAIN of filtered list | 1 plan row | show | index inventory shown | PASS |
| SL-21 | `includes/sql_queries.php:116-117` | Dashboard reconciliation | 1 row (5 metrics) | show | `v_open_defects` = 12 | PASS |

Each entry’s SQL and its independent verification query are fixed strings in
`includes/sql_queries.php`; the page executes both and reconciles them. Result-row counts
above are the measured values on the pristine seed.

### 4.5 SQL-library live transaction and constraint demo — 13/13 statements executed

Command: `POST /sql_library.php` as Administrator (CSRF-protected). Evidence:
`evidence/sql_library_demo.html`.

The demo starts a transaction, inserts and renames scratch project `ZZ`, then attempts seven
statements the schema must reject, and finally rolls back.

| Attempt | Actual database response | Result |
|---|---|---|
| Duplicate project key `ZZ` | `Duplicate entry 'ZZ' for key 'uq_projects_key'` (23000) | Rejected |
| Defect with `project_id = 999999` | FK error on `fk_defects_project` (23000) | Rejected |
| Defect with `NULL` title | `Column 'title' cannot be null` (23000) | Rejected |
| Invalid ENUM severity `Blocker` | `Data truncated for column 'severity'` (01000, raised under strict mode) | Rejected |
| Released release without `released_at` | `CONSTRAINT chk_release_released failed` (23000) | Rejected |
| UPDATE `defect_history` | `defect_history is immutable: UPDATE rejected` (45000) | Rejected |
| DELETE from `defect_history` | `defect_history is immutable: DELETE rejected` (45000) | Rejected |

After `ROLLBACK`: `ZZ` project rows = 0 and `ZZ-demo` release rows = 0. Inside the
transaction: 0 rows before insert, 1 row after insert, rename visible. Nothing persisted.
`CURRENT_USER()` and `SHOW GRANTS` also executed successfully.

### 4.6 Application SQL call-site coverage — 118/118 PASS

Every catalogued application call site was executed at least once during the suites, the
install/reset checks or the page sweep. The matrix below is generated from
`SQL_AUDIT_INVENTORY.md`; “Evidence” names the test that exercised it.

| ID | Source | Type | Purpose | Evidence | Status |
|---|---|---|---|---|---|
| BOOT-01 | includes/bootstrap.php:86 | SESSION SET | Force `STRICT_TRANS_TABLES` on every connection. | Every request; trace + all suites | PASS |
| BOOT-02 | includes/bootstrap.php:239 | SELECT | Load active session user (`user_id, display_name, email, role`). | Every request; trace + all suites | PASS |
| BOOT-03 | includes/bootstrap.php:277 | SELECT | Accessible project ids for Administrator (all projects). | Every request; trace + all suites | PASS |
| BOOT-04 | includes/bootstrap.php:278 | SELECT | Accessible project ids from `project_members` for other roles. | Every request; trace + all suites | PASS |
| BOOT-05 | includes/bootstrap.php:313 | SELECT | Fetch a defect only inside the caller's scope. | Every request; trace + all suites | PASS |
| BOOT-06 | includes/bootstrap.php:319 | INSERT | Append immutable history row. | Every request; trace + all suites | PASS |
| LAYOUT-01 | includes/layout.php:82 | SELECT | Project id → `KEY – Name` labels for forms. | Authenticated page sweep (146 checks) | PASS |
| LOGIN-01 | login.php:21 | SELECT | Find active user by email; fetch hash. | HTTP suite login tests; probes TC-06/TC-08 | PASS |
| INSTALL-01 | install.php:20 | SELECT | Detect whether users already exist. | Installer E2E into differently named DB | PASS |
| INSTALL-02 | install.php:37 | SCRIPT | Execute `schema.sql` then `seed.sql`. | Installer E2E into differently named DB | PASS |
| RESET-01 | admin.php:59 | SCRIPT | Execute `seed.sql` for demo reset. | Probe TC-03; admin reset re-run | PASS |
| WF-01 | includes/workflow.php:99-104 | UPDATE | Move status, set/clear `closed_at`, increment `reopen_count`, guarded by `status = from` (optimistic lock + rowCount … | Lifecycle suite; probes TC-42…TC-47 | PASS |
| WF-02 | includes/workflow.php:121-127 | SELECT | Advisory duplicates by project + normalised title (+ component), limited to open defects. | Lifecycle suite; probes TC-42…TC-47 | PASS |
| DASH-01 | index.php:11-18 | SELECT aggregate | Headline tiles: total, open, critical open, Ready for QA, reopened, escaped, unassigned. | Dashboard sweep; SL-21 reconciliation | PASS |
| DASH-02 | index.php:19 | SELECT scalar | Failed QA runs joined to in-scope defects. | Dashboard sweep; SL-21 reconciliation | PASS |
| DASH-03 | index.php:23 | SELECT GROUP BY | Defect count by status. | Dashboard sweep; SL-21 reconciliation | PASS |
| DASH-04 | index.php:27 | SELECT GROUP BY | Open defect count by severity. | Dashboard sweep; SL-21 reconciliation | PASS |
| DASH-05 | index.php:36-37 | SELECT GROUP BY | Reported defects per day, last 14 days. | Dashboard sweep; SL-21 reconciliation | PASS |
| DASH-06 | index.php:40-41 | SELECT GROUP BY | Closed defects per day via `closed_at`, last 14 days. | Dashboard sweep; SL-21 reconciliation | PASS |
| DASH-07 | index.php:46-52 | SELECT JOIN | Latest 8 history events with defect + actor. | Dashboard sweep; SL-21 reconciliation | PASS |
| DL-01 | defects.php:55 | SELECT COUNT | Total rows matching filters + scope. | Defect filter/sort sweep (22 URL variants) | PASS |
| DL-02 | defects.php:61-67 | SELECT JOIN | Page of defects with project, component, assignee; whitelisted `ORDER BY`, int `LIMIT/OFFSET`. | Defect filter/sort sweep (22 URL variants) | PASS |
| DL-03 | defects.php:72 | SELECT | Component filter options. | Defect filter/sort sweep (22 URL variants) | PASS |
| DL-04 | defects.php:76-79 | SELECT subquery | Developer filter options (active Developer members of accessible projects). | Defect filter/sort sweep (22 URL variants) | PASS |
| DD-01 | defect.php:27 | SELECT … FOR UPDATE | Lock + fresh read of defect inside transaction. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-02 | defect.php:37 | INSERT | Add comment. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-03 | defect.php:55-56 | UPDATE | Edit title/description/steps/expected/actual/environment + `title_norm`. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-04 | defect.php:69-70 | SELECT COUNT | Validate assignee is active Developer member of the project. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-05 | defect.php:73 | SELECT COUNT | Validate component belongs to project. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-06 | defect.php:76-77 | SELECT COUNT | Validate target release belongs to project and is Planned/In QA (or current). | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-07 | defect.php:80 | SELECT scalar | Resolve user display name for assignment history. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-08 | defect.php:88 | SELECT scalar | Resolve old component name for history. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-09 | defect.php:89 | SELECT scalar | Resolve new component name for history. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-10 | defect.php:93 | SELECT scalar | Resolve old release version for history. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-11 | defect.php:94 | SELECT scalar | Resolve new release version for history. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-12 | defect.php:96-97 | UPDATE | Persist triage fields. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-13 | defect.php:99 | SELECT | Re-read defect after triage update. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-14 | defect.php:102 | SELECT | Re-read defect after New→Triaged. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-15 | defect.php:125-126 | INSERT | Create fix attempt (`Submitted`). | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-16 | defect.php:136 | SELECT | Validate chosen released version for escape. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-17 | defect.php:138 | UPDATE | Mark escaped + discovered release. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-18 | defect.php:161-169 | SELECT JOIN | Detail row with project, component, reporter, assignee, target/discovered versions. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-19 | defect.php:170-171 | SELECT JOIN | Full history for the defect. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-20 | defect.php:172-173 | SELECT JOIN | Fix attempts with developer names. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-21 | defect.php:174-176 | SELECT JOIN | Test runs against the defect. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-22 | defect.php:177-178 | SELECT JOIN | Comments with authors/roles. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-23 | defect.php:269-270 | SELECT JOIN | Triage assignee options (active Developer members). | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-24 | defect.php:271 | SELECT | Triage component options. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-25 | defect.php:272-273 | SELECT | Triage target-release options. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DD-26 | defect.php:319 | SELECT | Released versions for the escape selector. | HTTP lifecycle; probes TC-09…TC-50 | PASS |
| DN-01 | defect_new.php:34 | SELECT COUNT | Component belongs to selected project. | HTTP duplicate advisory; probes TC-19/21/29/31 | PASS |
| DN-02 | defect_new.php:49-55 | INSERT | Insert defect with temporary unique key. | HTTP duplicate advisory; probes TC-19/21/29/31 | PASS |
| DN-03 | defect_new.php:58 | UPDATE | Replace temporary key with `BT-%06d`. | HTTP duplicate advisory; probes TC-19/21/29/31 | PASS |
| DN-04 | defect_new.php:71-72 | SELECT JOIN | Component options for accessible projects. | HTTP duplicate advisory; probes TC-19/21/29/31 | PASS |
| QA-01 | qa.php:31 | SELECT COUNT | Component belongs to project. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-02 | qa.php:34-35 | INSERT | Create test case. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-03 | qa.php:49 | SELECT | Validate active test case. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-04 | qa.php:55 | SELECT … FOR UPDATE | Lock defect for status transition. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-05 | qa.php:57 | SELECT | Latest fix attempt, preferring `Submitted`. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-06 | qa.php:60-61 | INSERT | Record test run (result, build, actual, fix link). | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-07 | qa.php:70 | UPDATE | Mark fix `Passed`. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-08 | qa.php:78 | UPDATE | Mark fix `Failed`. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-09 | qa.php:117-122 | SELECT + 2 correlated subqueries | Test-case library with run count and last result. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-10 | qa.php:124 | SELECT JOIN | Component options. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-11 | qa.php:158-159 | SELECT JOIN | Test-case options for the run form. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-12 | qa.php:161-163 | SELECT | Defect options for the run form. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-13 | qa.php:184-187 | SELECT JOIN | Test-run history (LIMIT 100, optional result filter). | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-14 | qa.php:188-189 | SELECT aggregate | Pass/Fail/Blocked totals. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| QA-15 | qa.php:190 | SELECT view | Defects with QA failures from `v_qa_failure_summary`. | HTTP QA flow; probes TC-30/43/44/45 | PASS |
| REL-01 | releases.php:28 | SELECT COUNT | Duplicate version check. | Probes TC-13/20/49; release page sweep | PASS |
| REL-02 | releases.php:29 | INSERT | Create release. | Probes TC-13/20/49; release page sweep | PASS |
| REL-03 | releases.php:35 | SELECT | Load release for status change. | Probes TC-13/20/49; release page sweep | PASS |
| REL-04 | releases.php:40 | SELECT view | Blocker count from `v_release_readiness`. | Probes TC-13/20/49; release page sweep | PASS |
| REL-05 | releases.php:44 | UPDATE | Release with `released_at = NOW()`. | Probes TC-13/20/49; release page sweep | PASS |
| REL-06 | releases.php:46 | UPDATE | Change status / clear `released_at`. | Probes TC-13/20/49; release page sweep | PASS |
| REL-07 | releases.php:58 | SELECT view | Release list, FIELD-ordered status. | Probes TC-13/20/49; release page sweep | PASS |
| REL-08 | releases.php:108-112 | SELECT JOIN | Detail blockers. | Probes TC-13/20/49; release page sweep | PASS |
| REL-09 | releases.php:113-115 | SELECT JOIN | Detail failed QA runs. | Probes TC-13/20/49; release page sweep | PASS |
| REL-10 | releases.php:116-117 | SELECT | Detail escaped defects. | Probes TC-13/20/49; release page sweep | PASS |
| PRJ-01 | projects.php:24 | SELECT COUNT | Duplicate project key. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| PRJ-02 | projects.php:26 | INSERT | Create project. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| PRJ-03 | projects.php:28 | INSERT | Add creator as Owner membership. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| PRJ-04 | projects.php:37 | SELECT COUNT | Duplicate component name in project. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| PRJ-05 | projects.php:38 | INSERT | Create component. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| PRJ-06 | projects.php:53 | SELECT view | Project summary cards. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| PRJ-07 | projects.php:55 | SELECT | Components per project. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| PRJ-08 | projects.php:57 | SELECT JOIN | Members per project. | HTTP Q4 project; probes TC-24/25; sweep | PASS |
| REP-01 | reports.php:16-20 | SELECT aggregate | Total, escaped, reopened, average days to close. | Reports sweep incl. date windows | PASS |
| REP-02 | reports.php:21-22 | SELECT COUNT DISTINCT | Defects ever closed (history-based) for reopen rate. | Reports sweep incl. date windows | PASS |
| REP-03 | reports.php:26 | SELECT GROUP BY | Counts by status. | Reports sweep incl. date windows | PASS |
| REP-04 | reports.php:27 | SELECT GROUP BY | Counts and open counts by severity. | Reports sweep incl. date windows | PASS |
| REP-05 | reports.php:28-30 | SELECT JOIN GROUP BY | Counts/open by project + component. | Reports sweep incl. date windows | PASS |
| REP-06 | reports.php:32 | SELECT view | Per-project health. | Reports sweep incl. date windows | PASS |
| REP-07 | reports.php:33 | SELECT view | QA failures/blocked summary. | Reports sweep incl. date windows | PASS |
| ADM-01 | admin.php:26 | SELECT COUNT | Duplicate email. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-02 | admin.php:27 | INSERT | Create user (bcrypt hash). | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-03 | admin.php:35 | UPDATE | Toggle `is_active` (`1 - is_active`). | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-05 | admin.php:44 | SELECT COUNT | Duplicate membership. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-06 | admin.php:45 | INSERT | Add membership (`Member`). | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-07 | admin.php:52 | DELETE | Remove membership. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-08 | admin.php:77 | SELECT | User list. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-09 | admin.php:79 | SELECT | Project select options. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-10 | admin.php:82-83 | SELECT JOIN | Membership matrix. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-11 | admin.php:89-91 | SELECT JOIN | Audit trail, optional event/key filters, LIMIT 60. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| ADM-12 | admin.php:92 | SELECT DISTINCT | Event-type filter options. | HTTP admin ops; probes TC-08/23/51; user create; reset | PASS |
| SLD-01 | sql_library.php:45 | SELECT COUNT | Count scratch project `ZZ`. | Page sweep | PASS |
| SLD-02 | sql_library.php:57 | INSERT | Insert scratch project inside transaction. | Page sweep | PASS |
| SLD-03 | sql_library.php:59 | UPDATE | Rename scratch project. | Page sweep | PASS |
| SLD-04 | sql_library.php:60 | SELECT | Read scratch project name. | Page sweep | PASS |
| SLD-05 | sql_library.php:61 | INSERT (expected reject) | Duplicate UNIQUE key. | Page sweep | PASS |
| SLD-06 | sql_library.php:62 | INSERT (expected reject) | FK to nonexistent project. | Page sweep | PASS |
| SLD-07 | sql_library.php:63 | INSERT (expected reject) | NULL title. | Page sweep | PASS |
| SLD-08 | sql_library.php:64 | INSERT (expected reject) | Invalid ENUM severity. | Page sweep | PASS |
| SLD-09 | sql_library.php:65 | INSERT (expected reject) | Released release without `released_at`. | Page sweep | PASS |
| SLD-10 | sql_library.php:66 | UPDATE (expected reject) | History UPDATE trigger. | Page sweep | PASS |
| SLD-11 | sql_library.php:67 | DELETE (expected reject) | History DELETE trigger. | Page sweep | PASS |
| SLD-12 | sql_library.php:134 | SELECT | `CURRENT_USER()`. | Page sweep | PASS |
| SLD-13 | sql_library.php:135 | SHOW | `SHOW GRANTS FOR CURRENT_USER()`. | Page sweep | PASS |
### 4.7 Page and role sweep — 146/146 PASS

Command: `php page_sweep.php http://127.0.0.1:8095 page_sweep.json` (read-only GETs).
Evidence: `evidence/page_sweep.json`.

| Group | Checks | Result |
|---|---:|---|
| Anonymous redirects to login (10 pages) + login page | 11 | PASS |
| Administrator: 7 pages, 17 defect details, 22 filter/sort variants, 5 releases, QA/report/admin walls | 60 | PASS |
| Project Manager: 7 pages, QA tabs/projects, reports window, 5 releases, defect detail, walls | 21 | PASS |
| Developer: 3 pages, 17 defect details (200 or 404 by scope), 6 role walls | 26 | PASS |
| QA Tester: 6 pages, 3 QA tabs, 3 QA projects, failure filter, 3 walls | 16 | PASS |
| Reporter: 3 pages, own/member/missing defect, 6 walls | 12 | PASS |
| **Total** | **146** | **146 PASS / 0 FAIL** |

No HTTP 500, 419 or unexpected 403 occurred in the sweep. The only 500 observed during the
whole audit was the reproduced release-date defect (P-04), before its fix.

### 4.8 Boundary, invalid-input and security probes

| Probe | Expected | Actual | Status |
|---|---|---|---|
| `q=' OR 1=1 --` on defect list | Not injected; no rows | 200, 0 distinct defect links | PASS |
| `q=%` (wildcard) | Literal `%` search, no wildcard leak | 200, 0 rows | PASS |
| `status=' OR 1=1 --` | Invalid enum ignored | 200, normal 10-row page | PASS |
| `sort=title;DROP TABLE defects` | Whitelist fallback | 200, 10 rows, `defects` still 17 rows | PASS |
| `from=2026-02-31` / `to=2026-13-01` on lists/reports | No crash | 200 (date predicate yields no matches) | PASS |
| Release `target_date=2026-02-31` | Friendly validation, no insert | Before fix: **500**, 0 rows. After fix: 200 + “Target date must be a valid date.”, 0 rows | **FIXED** |
| `defect.php?id=abc`, `-1`, `999999` | Not found | 404, 404, 404 | PASS |
| Admin toggle `user_id=999999` | Error, no success flash | Before fix: 302 + success. After fix: 200 + “User not found.” | **FIXED** |
| Login throttling (6th attempt, correct password) | Blocked | “Too many attempts” (probe TC-06) | PASS |
| CSRF missing/forged | 419 | 419 (HTTP suite) | PASS |
| Cross-project defect detail (non-member) | 404 and hidden in list | 404 + not listed (HTTP suite Q4) | PASS |
| Role walls (admin-only SQL library; QA/PM-only pages) | 403 | 403 (HTTP suite + sweep) | PASS |
| Admin creates user then duplicate email | Row created; duplicate rejected | 302 + row; 200 + “That email is already registered.” | PASS |
| Installer with `config.db.name` ≠ `bugtrail` | Target configured DB, not `bugtrail` | Created `bugtrail_audit_install_probe` (38 schema + 26 seed statements, 7 users/17 defects); `bugtrail` unchanged | **FIXED (P-01)** |

Injection attempts left all 17 defects intact and never changed the page’s row count beyond
the normal page size.

### 4.9 Workflow verification

| Transition / action | Observed result | Evidence |
|---|---|---|
| New → Triaged | status `Triaged`, history row | HTTP suite, probes TC-21/TC-42 |
| Triaged → Assigned | status `Assigned`, assignment history | HTTP suite |
| Assigned → In Progress | status `In Progress` (developer) | HTTP suite |
| In Progress → Ready for QA (fix submitted) | status `Ready for QA`, `fix_attempts` row | HTTP suite |
| Ready for QA → In Progress (QA Fail) | status `In Progress`, latest fix `Failed`, `test_runs` row | HTTP suite, probe TC-43 |
| Ready for QA → Verified (QA Pass) | status `Verified`, fix `Passed` | HTTP suite |
| Verified → Closed (PM) | status `Closed`, `closed_at` set | HTTP suite |
| Closed → Reopened (failed QA run) | status `Reopened`, `reopen_count + 1`, audit intact | Probe TC-44 |
| Reopen without note | rejected | Probe TC-46a |
| Duplicate / Won’t Fix without note | rejected; with note `closed_at` set | Probe TC-47 |
| Invalid transition (e.g. Ready for QA → Closed by developer) | rejected, no history row | Probe TC-42a/c |
| Escape defect | `is_escaped = 1`, release + history recorded | Probe TC-48 |
| No-op triage save | no history row | Probe TC-50a |
| Priority-only change | exactly one history row | Probe TC-50b |
| History UPDATE/DELETE | rejected by triggers (SQLSTATE 45000) | DB suite + live demo |

All status changes used the real `includes/workflow.php` rules (role + `via` + optimistic
`WHERE status = from` with `rowCount`), not invented transitions. Every accepted transition
checked the row and appended an immutable history entry; every rejected transition left the
status and history unchanged.

### 4.10 Performance observations

- All 21 library queries executed in **0.9–2.8 ms** on the 17-defect seed (read-only
  transaction, warm buffer pool). These numbers are indicative only; the seed is tiny.
- `EXPLAIN` for `project_id = 1 AND status = 'In Progress' ORDER BY created_at DESC` parsed;
  index `idx_defects_filter` is available, though plans vary at this data size. No query
  failed with a syntax or compatibility error on MariaDB 10.4.32.

---

## 5. Defects found, fixed and re-tested

Full details and revert instructions: `SQL_FIXES_AND_MIGRATIONS.md`.

| ID | Severity | Defect | Fix | Re-test |
|---|---|---|---|---|
| P-01 | High | Reset/install executed shipped scripts that hardcode `USE bugtrail` / `CREATE DATABASE bugtrail`, so a differently named config could wipe the wrong database. | `sql_retarget()` rewrites the database identifier to `config.db.name`; applied in `admin.php` reset and `install.php`. | Installer E2E into `bugtrail_audit_install_probe`; reset trace shows `USE bugtrail_sql_audit`; `bugtrail` unchanged. |
| P-04 | Medium | Invalid calendar date on release creation → uncaught `PDOException` → HTTP 500. | `DateTimeImmutable::createFromFormat('!Y-m-d', …)` round-trip validation. | 500 → 200 + message; 0 rows inserted. |
| P-09 | Low | Toggling a nonexistent user reported success. | Check `rowCount()`, throw “User not found.” | 302 + success → 200 + error. |
| P-14 | Low (test) | Probe TC-03 compared PDO integers to strings and failed on a correct reset. | Cast counts to `int`. | Probes 54/54 on repeated runs. |
| P-15 | Low (test) | DB-suite rename also rewrote demo e-mail domains. | Negative lookbehind excludes `@bugtrail.local`. | 42/42 and all 7 demo e-mails preserved. |

No schema migration was required: the schema fingerprint before and after is identical.

---

## 6. Residual risks and areas not verified

| Item | Status | Reason / impact |
|---|---|---|
| P-02 Admin reset is not atomic (12 `TRUNCATE`s + inserts) | Accepted | TRUNCATE implicitly commits; a mid-run failure leaves a partial seed. Reset is idempotent and can be re-run. |
| P-03 `allow_reset => true` in the shipped config | Accepted | Demo default required by the probe suite; set `false` outside demos. |
| P-05 Login throttle is per session | Accepted | A new session resets the counter; app-level rate limiting is outside SQL scope. |
| P-06 `test_runs` lacks DB-level project/fix consistency | Accepted | Enforced in `qa.php` at insert; direct SQL could create cross-project links. A fix needs `project_id` on `test_runs` — not justified here. |
| P-07 Check-then-insert duplicate races | Accepted | Single-user demo; the UNIQUE key still protects data; `projects.php` would surface a 500 under a race. |
| P-10 Membership removal has no owner guard | Accepted | Behaviour may be intentional; FKs block removal only while referenced. |
| P-11 Test cases cannot be edited/deactivated in the UI | Gap | `is_active` exists but no UI path. |
| P-12 `attachments` table unused | Gap | No code reads/writes it; traced 0 statements. |
| Concurrent multi-process stress | **NOT RUN** | Suites are sequential. Row locks (`FOR UPDATE`), optimistic `WHERE status = from` + `rowCount`, and rollback were verified; true parallel stress was not. |
| `database/grants_demo.sql` | **NOT RUN** | Creates/revokes server-level MySQL accounts; outside the disposable-database scope. `SHOW GRANTS` for the app account was executed in the live demo. |
| Browser/JS rendering | Not in scope | Verification is HTTP-level (status, body markers, DB state). No UI changes were made. |
| Time-dependent reporting | Note | Queries use `NOW()`; counts were measured on 2026-11-01 with the shipped relative-date seed. |

---

## 7. Reproducibility and artefacts

```text
# DB structure + constraint suite (own disposable DB)
php tools/run_db_tests.php                # or run_db_tests_audit.php in the audit copy

# HTTP suite (expects a freshly seeded app DB; mutates it)
php -S 127.0.0.1:8095 -t <audit-app>
php tools/run_web_tests.php http://127.0.0.1:8095

# Probe suite (expects the HTTP suite to have run; ends with admin reset)
php tools/run_showcase_probes.php http://127.0.0.1:8095

# Library reconciliation (read-only transaction)
php run_library_audit.php <audit-app> library_results.json

# Read-only page/role sweep
php page_sweep.php http://127.0.0.1:8095 page_sweep.json
```

| Artefact | Location |
|---|---|
| Inventory | `docs/sql-audit/SQL_AUDIT_INVENTORY.md` |
| This report | `docs/sql-audit/SQL_QUERY_TEST_REPORT.md` |
| Teacher guide | `docs/sql-audit/TEACHER_SQL_EXPLANATION_GUIDE.md` |
| Showcase SQL | `docs/sql-audit/BUGTRAIL_SQL_SHOWCASE.sql` |
| Fixes and revert notes | `docs/sql-audit/SQL_FIXES_AND_MIGRATIONS.md` |
| Readiness verdict | `docs/sql-audit/FINAL_SQL_READINESS_REPORT.md` |
| Suite logs, library/sweep JSON, trace sample | `docs/sql-audit/evidence/` |

**Totals: 160/160 catalogued SQL statements executed, 317 assertions passed, 0 failed,
0 not run (within scope), 0 blocked.**
