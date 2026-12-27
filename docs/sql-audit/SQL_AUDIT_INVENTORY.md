# BugTrail — SQL Audit Inventory

**Audit date:** 2026-10-31
**Auditor role:** Database / SQL audit (independent verification against source + live MariaDB)
**Project root:** `C:\Users\shami\OneDrive\Documents\Default Project\bugtrail\bugtrail`
**Deployed copy:** `D:\xampp\htdocs\bugtrail` (application files only; audit artefacts are source-only)
**Runtime:** PHP 8.2.12 (ZTS), MariaDB 10.4.32, Apache 2.4.58, Windows / XAMPP
**Database engine:** InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`

> **Status of this document.** This is the *inventory* stage. It records what exists in the
> repository and what was observed in the live schema. Execution results, pass/fail
> verdicts and fixes are recorded in `SQL_QUERY_TEST_REPORT.md` and
> `SQL_FIXES_AND_MIGRATIONS.md`. Nothing in this document should be read as a test result
> unless it is explicitly marked **VERIFIED**.

---

## 0. Method and safety

1. Every PHP file was opened and every SQL call site was located by searching for
   `q_all(`, `q_one(`, `q_val(`, `->prepare(`, `->query(`, `->exec(` and the SQL keywords.
2. `database/schema.sql` was read in full and cross-checked against
   `information_schema` in the live `bugtrail` database (object counts below).
3. The existing `bugtrail` database was backed up **outside the web root** before any
   execution:
   `C:\Users\shami\AppData\Local\bugtrail_sql_audit_backups\bugtrail_pre_audit_20261031.sql`
   (50,195 bytes).
4. No destructive statement was run against `bugtrail`. All execution uses a separate
   disposable database (`bugtrail_sql_audit`) and a disposable app copy whose config points
   at that database. Unrelated databases (`assignmentdb`, `college`, `edulink_db`, …) are
   never touched.
5. Existing test suites were read but their historical pass counts are **not** accepted as
   evidence. They are re-run in the execution phase.

---

## 1. Inventory summary

| Item | Count | Source of truth |
|---|---:|---|
| Base tables | 12 | `database/schema.sql` + `information_schema.tables` |
| Views | 4 | `database/schema.sql` + `information_schema.views` |
| Triggers | 2 | `database/schema.sql` + `information_schema.triggers` |
| Foreign-key constraints | 33 | `information_schema.key_column_usage` |
| CHECK constraints | 6 | `information_schema.check_constraints` |
| Unique keys (incl. composite) | 7 | `information_schema.statistics` |
| Explicit secondary indexes | 18 | `database/schema.sql` |
| Auto-created FK indexes | 11 | `information_schema.statistics` |
| Total non-PRIMARY indexes | 36 | `information_schema.statistics` |
| PHP files containing SQL | 17 app files + 1 executor + 3 test tools | repository search |
| SQL-library entries | 21 (each with SQL + independent verify query = 42 statements) | `includes/sql_queries.php` |
| Static copy-ready SQL examples | 6 (not executed by the app) | `includes/sql_queries.php` |
| Executable SQL statements catalogued | **160** = 105 app call sites + 42 library statements (21 SQL + 21 verification) + 13 live-demo statements | sections 4.1–4.13 |
| Schema DDL statements | 38 | `sql_split(database/schema.sql)` |
| Seed DML statements | 26 (1 USE + 2 `FOREIGN_KEY_CHECKS` + 12 TRUNCATE + 11 INSERT) | `sql_split(database/seed.sql)` |

**Live baseline row counts (`bugtrail`, read-only query on 2026-10-31):**

| Table | Rows |
|---|---:|
| users | 7 |
| projects | 3 |
| project_members | 13 |
| components | 6 |
| releases | 5 |
| defects | 17 |
| defect_history | **89** |
| fix_attempts | 7 |
| test_cases | 7 |
| test_runs | 6 |
| comments | 5 |
| attachments | 0 |

> Older project notes claim "90 history rows"; the live value is **89**. All later
> reports use the measured value.

---

## 2. Database object inventory

### 2.1 Tables (12)

#### `users`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `user_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `display_name` | VARCHAR(80) | NO | |
| `email` | VARCHAR(120) | NO | UNIQUE `uq_users_email` |
| `password_hash` | VARCHAR(255) | NO | bcrypt via `password_hash()` |
| `role` | ENUM('Reporter','Developer','QA Tester','Project Manager','Administrator') | NO | |
| `is_active` | TINYINT(1) | NO | DEFAULT 1, CHECK `chk_users_active` |
| `created_at` | DATETIME | NO | DEFAULT CURRENT_TIMESTAMP |

#### `projects`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `project_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `project_key` | VARCHAR(10) | NO | UNIQUE `uq_projects_key` |
| `name` | VARCHAR(100) | NO | |
| `description` | TEXT | YES | |
| `created_by` | INT UNSIGNED | NO | FK → `users.user_id` |
| `created_at` | DATETIME | NO | DEFAULT CURRENT_TIMESTAMP |

#### `project_members`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `project_id` | INT UNSIGNED | NO | PK part, FK → `projects` |
| `user_id` | INT UNSIGNED | NO | PK part, FK → `users` |
| `project_role` | VARCHAR(30) | NO | DEFAULT `'Member'` |

#### `components`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `component_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `project_id` | INT UNSIGNED | NO | FK → `projects` |
| `name` | VARCHAR(80) | NO | |

Unique keys: `uq_components_project_name (project_id, name)`,
`uq_components_id_project (component_id, project_id)` (target of composite FKs).

#### `releases`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `release_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `project_id` | INT UNSIGNED | NO | FK → `projects` |
| `version` | VARCHAR(30) | NO | |
| `target_date` | DATE | YES | |
| `released_at` | DATETIME | YES | |
| `status` | ENUM('Planned','In QA','Released','Cancelled') | NO | DEFAULT `'Planned'` |

Unique keys: `uq_releases_project_version (project_id, version)`,
`uq_releases_id_project (release_id, project_id)`.
CHECK `chk_release_released` couples `status='Released'` with non-NULL `released_at`.

#### `defects` (23 columns)
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `defect_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `defect_key` | VARCHAR(12) | NO | UNIQUE `uq_defects_key` |
| `project_id` | INT UNSIGNED | NO | FK → `projects` |
| `component_id` | INT UNSIGNED | YES | composite FK to component's project |
| `reporter_id` | INT UNSIGNED | NO | FK → `users`; composite FK to membership |
| `assignee_id` | INT UNSIGNED | YES | FK → `users`; composite FK to membership |
| `title` | VARCHAR(200) | NO | |
| `title_norm` | VARCHAR(200) | NO | normalised title for duplicate advisory |
| `description` | TEXT | NO | |
| `reproduction_steps` | TEXT | YES | |
| `expected_result` | TEXT | YES | |
| `actual_result` | TEXT | YES | |
| `environment` | VARCHAR(200) | YES | |
| `severity` | ENUM('Low','Medium','High','Critical') | NO | DEFAULT `'Medium'` |
| `priority` | ENUM('Low','Medium','High','Urgent') | NO | DEFAULT `'Medium'` |
| `status` | ENUM('New','Triaged','Assigned','In Progress','Ready for QA','Verified','Closed','Reopened','Duplicate','Not Reproducible',"Won't Fix") | NO | DEFAULT `'New'` |
| `target_release_id` | INT UNSIGNED | YES | composite FK to release's project |
| `is_escaped` | TINYINT(1) | NO | DEFAULT 0 |
| `discovered_release_id` | INT UNSIGNED | YES | composite FK to release's project |
| `created_at` | DATETIME | NO | DEFAULT CURRENT_TIMESTAMP |
| `updated_at` | DATETIME | NO | DEFAULT/ON UPDATE CURRENT_TIMESTAMP |
| `closed_at` | DATETIME | YES | CHECK-coupled to terminal status |
| `reopen_count` | INT UNSIGNED | NO | DEFAULT 0 |

CHECK `chk_defect_closed`: terminal statuses ⇔ `closed_at IS NOT NULL`.
CHECK `chk_defect_escaped`: `is_escaped IN (0,1)` and escaped ⇒ `discovered_release_id IS NOT NULL`.

#### `defect_history` (append-only audit)
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `history_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `defect_id` | INT UNSIGNED | NO | FK → `defects` |
| `actor_id` | INT UNSIGNED | NO | FK → `users` |
| `event_type` | VARCHAR(30) | NO | created, status_change, assignment, priority_change, severity_change, component_change, release_change, fix_submitted, qa_result, escaped, edited, note … |
| `old_value` | VARCHAR(255) | YES | |
| `new_value` | VARCHAR(255) | YES | |
| `note` | TEXT | YES | |
| `created_at` | DATETIME | NO | DEFAULT CURRENT_TIMESTAMP |

Indexes: `idx_history_defect (defect_id, created_at)`, `idx_history_type (event_type, created_at)`.
Triggers reject UPDATE and DELETE (see 2.3).

#### `fix_attempts`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `fix_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `defect_id` | INT UNSIGNED | NO | FK → `defects` |
| `developer_id` | INT UNSIGNED | NO | FK → `users` |
| `summary` | TEXT | NO | |
| `version_reference` | VARCHAR(60) | NO | |
| `submitted_at` | DATETIME | NO | DEFAULT CURRENT_TIMESTAMP |
| `status` | ENUM('Submitted','Passed','Failed') | NO | DEFAULT `'Submitted'` |

Index: `idx_fix_defect (defect_id, submitted_at)`.

#### `test_cases`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `test_case_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `project_id` | INT UNSIGNED | NO | FK → `projects` |
| `component_id` | INT UNSIGNED | YES | composite FK to component's project |
| `title` | VARCHAR(200) | NO | |
| `preconditions` | TEXT | YES | |
| `steps` | TEXT | NO | |
| `expected_result` | TEXT | NO | |
| `reference_link` | VARCHAR(255) | YES | |
| `created_by` | INT UNSIGNED | NO | FK → `users`; composite FK to membership |
| `is_active` | TINYINT(1) | NO | DEFAULT 1, CHECK `chk_tc_active` |

Indexes: `idx_tc_project (project_id, is_active)`, `idx_tc_component (component_id, project_id)`, `idx_tc_project_creator (project_id, created_by)`.

#### `test_runs`
| Column | Type | Null | Default / notes |
|---|---|---|---|
| `test_run_id` | INT UNSIGNED | NO | AUTO_INCREMENT, PK |
| `test_case_id` | INT UNSIGNED | NO | FK → `test_cases` |
| `defect_id` | INT UNSIGNED | YES | FK → `defects` |
| `fix_id` | INT UNSIGNED | YES | FK → `fix_attempts` |
| `tester_id` | INT UNSIGNED | NO | FK → `users` |
| `result` | VARCHAR(10) | NO | CHECK `chk_runs_result IN ('Pass','Fail','Blocked')` |
| `actual_result` | TEXT | NO | |
| `build_reference` | VARCHAR(60) | NO | |
| `executed_at` | DATETIME | NO | DEFAULT CURRENT_TIMESTAMP |

Indexes: `idx_runs_defect (defect_id, result)`, `idx_runs_case (test_case_id, executed_at)`.

#### `comments`
`comment_id` PK, `defect_id` FK, `author_id` FK, `body` TEXT, `created_at`.
Index `idx_comments_defect (defect_id, created_at)`.

#### `attachments`
`attachment_id` PK, `defect_id` FK, `uploaded_by` FK, `original_name`, `stored_path`,
`mime_type`, `created_at`. **No application code reads or writes this table** (upload UI deferred).

### 2.2 Views (4)

| View | Rows (seed) | Definition (verified in `schema.sql`) |
|---|---:|---|
| `v_open_defects` | 9 | `defects` rows whose status is not `Closed` / `Duplicate` / `Not Reproducible` / `Won't Fix`; projects 11 columns. |
| `v_defect_summary_by_project` | 3 | One row per project (LEFT JOIN defects) with `total_defects`, `open_defects`, `closed_defects`, `critical_open`, `escaped_defects`, `reopened_defects`; COALESCE prevents NULL sums for defect-free projects. |
| `v_release_readiness` | 5 | One row per release (JOIN projects) with `targeted_defects`, `unresolved_high_critical` (High/Critical not Verified/Closed/terminal), `failed_qa_runs` (failed runs on unresolved defects targeting the release), `escaped_defects`. |
| `v_qa_failure_summary` | 5 | One row per defect that has at least one test run (INNER JOIN), with `total_runs`, `failed_runs`, `blocked_runs`, `passed_runs`, `last_failure_at`. |

### 2.3 Triggers (2)

| Trigger | Timing / event | Effect |
|---|---|---|
| `trg_history_no_update` | BEFORE UPDATE ON `defect_history` | `SIGNAL SQLSTATE '45000'` — update rejected. |
| `trg_history_no_delete` | BEFORE DELETE ON `defect_history` | `SIGNAL SQLSTATE '45000'` — delete rejected. |

> Limitation: `TRUNCATE TABLE defect_history` is **not** blocked by row triggers. Only the
> application's seed/reset path uses TRUNCATE, and only Administrators can call it.

### 2.4 Keys and indexes (36 non-PRIMARY)

**Unique keys (7):**
`uq_users_email`, `uq_projects_key`, `uq_components_project_name`, `uq_components_id_project`,
`uq_releases_project_version`, `uq_releases_id_project`, `uq_defects_key`.

**Explicit secondary indexes (18):**
`idx_defects_filter (project_id,status,priority,created_at)`,
`idx_defects_assignee (assignee_id,status)`,
`idx_defects_target (target_release_id,severity,status)`,
`idx_defects_discovered (discovered_release_id,project_id)`,
`idx_defects_title_norm (project_id,title_norm)`,
`idx_defects_component (component_id,project_id)`,
`idx_defects_reporter (reporter_id)`,
`idx_defects_project_reporter (project_id,reporter_id)`,
`idx_defects_project_assignee (project_id,assignee_id)`,
`idx_history_defect (defect_id,created_at)`,
`idx_history_type (event_type,created_at)`,
`idx_fix_defect (defect_id,submitted_at)`,
`idx_tc_project (project_id,is_active)`,
`idx_tc_component (component_id,project_id)`,
`idx_tc_project_creator (project_id,created_by)`,
`idx_runs_defect (defect_id,result)`,
`idx_runs_case (test_case_id,executed_at)`,
`idx_comments_defect (defect_id,created_at)`.

**Auto-created FK indexes (11):**
`fk_att_defect`, `fk_att_user`, `fk_comments_author`, `fk_defects_target_project`,
`fk_history_actor`, `fk_fix_dev`, `fk_projects_creator`, `fk_pm_user`, `fk_tc_creator`,
`fk_runs_fix`, `fk_runs_tester`.

> Note: `idx_defects_filter` is the index used by the SQL-library EXPLAIN lesson. Its
> column order is exactly `project_id, status, priority, created_at`; the lesson text
> correctly warns that `ORDER BY created_at` after an equality on the first two columns
> still needs a sort. The optimiser may nevertheless choose a full scan on 17 rows —
> the lesson explicitly tells students not to promise a fixed plan.

### 2.5 Foreign keys (33)

| Child table | Constraint | Columns → Parent | Same-project composite? |
|---|---|---|---|
| projects | `fk_projects_creator` | created_by → users.user_id | no |
| project_members | `fk_pm_project` | project_id → projects | no |
| project_members | `fk_pm_user` | user_id → users | no |
| components | `fk_components_project` | project_id → projects | no |
| releases | `fk_releases_project` | project_id → projects | no |
| defects | `fk_defects_project` | project_id → projects | no |
| defects | `fk_defects_component` | component_id → components | no |
| defects | **`fk_defects_component_project`** | (component_id, project_id) → components(component_id, project_id) | **yes** |
| defects | `fk_defects_reporter` | reporter_id → users | no |
| defects | **`fk_defects_project_reporter`** | (project_id, reporter_id) → project_members(project_id, user_id) | **yes** |
| defects | `fk_defects_assignee` | assignee_id → users | no |
| defects | **`fk_defects_project_assignee`** | (project_id, assignee_id) → project_members(project_id, user_id) | **yes** |
| defects | `fk_defects_target` | target_release_id → releases | no |
| defects | **`fk_defects_target_project`** | (target_release_id, project_id) → releases(release_id, project_id) | **yes** |
| defects | `fk_defects_discovered` | discovered_release_id → releases | no |
| defects | **`fk_defects_discovered_project`** | (discovered_release_id, project_id) → releases(release_id, project_id) | **yes** |
| defect_history | `fk_history_defect` | defect_id → defects | no |
| defect_history | `fk_history_actor` | actor_id → users | no |
| fix_attempts | `fk_fix_defect` | defect_id → defects | no |
| fix_attempts | `fk_fix_dev` | developer_id → users | no |
| test_cases | `fk_tc_project` | project_id → projects | no |
| test_cases | `fk_tc_component` | component_id → components | no |
| test_cases | **`fk_tc_component_project`** | (component_id, project_id) → components(component_id, project_id) | **yes** |
| test_cases | `fk_tc_project_creator` | (project_id, created_by) → project_members(project_id, user_id) | **yes** |
| test_cases | `fk_tc_creator` | created_by → users | no |
| test_runs | `fk_runs_case` | test_case_id → test_cases | **no** (gap, see P-12) |
| test_runs | `fk_runs_defect` | defect_id → defects | **no** (gap, see P-12) |
| test_runs | `fk_runs_fix` | fix_id → fix_attempts | no |
| test_runs | `fk_runs_tester` | tester_id → users | no |
| comments | `fk_comments_defect` | defect_id → defects | no |
| comments | `fk_comments_author` | author_id → users | no |
| attachments | `fk_att_defect` | defect_id → defects | no |
| attachments | `fk_att_user` | uploaded_by → users | no |

**7 composite same-project FKs** are the integrity centrepiece: a defect cannot reference
another project's component/release, and its reporter/assignee must be a member of the
defect's project.

### 2.6 CHECK constraints (6)

| Constraint | Table | Predicate |
|---|---|---|
| `chk_users_active` | users | `is_active IN (0,1)` |
| `chk_release_released` | releases | Released ⇔ `released_at IS NOT NULL` |
| `chk_defect_closed` | defects | terminal status ⇔ `closed_at IS NOT NULL` |
| `chk_defect_escaped` | defects | `is_escaped IN (0,1)` and escaped ⇒ `discovered_release_id IS NOT NULL` |
| `chk_tc_active` | test_cases | `is_active IN (0,1)` |
| `chk_runs_result` | test_runs | `result IN ('Pass','Fail','Blocked')` |

---

## 3. PHP files containing SQL

| File | Role | SQL call sites | Notes |
|---|---|---:|---|
| `includes/bootstrap.php` | connection, session auth, scoping, audit | 6 | Forces `STRICT_TRANS_TABLES`; central `q_*` helpers; `defect_scope()`; `add_history()`. |
| `includes/layout.php` | project label map | 1 | `projects_map()` used by every form. |
| `includes/workflow.php` | lifecycle engine | 2 | Optimistic status UPDATE + duplicate advisory SELECT. |
| `includes/sql_queries.php` | data-only query library | 42 (21 SQL + 21 verify) | Fixed strings; no user input. 6 static examples not executed. |
| `includes/sqlrunner.php` | script splitter / executor | 1 generic executor | Used for schema, seed, reset, install, tests. |
| `index.php` | dashboard | 7 | Metrics, failed-QA count, status/severity, 14-day trends, activity. |
| `defects.php` | list/filter/sort/paginate | 4 | Whitelisted sort; escaped LIKE; scoped WHERE. |
| `defect.php` | detail + all defect actions | 26 | Transaction + `FOR UPDATE`; comment/edit/triage/transition/fix/escape. |
| `defect_new.php` | report defect | 4 | Advisory duplicate detection; transaction. |
| `qa.php` | test cases + runs | 15 | Transaction + `FOR UPDATE`; view reads. |
| `releases.php` | releases + readiness | 10 | Readiness view; status change. |
| `projects.php` | projects + components | 8 | Transaction for project+owner membership. |
| `reports.php` | management reports | 7 | Date-window aggregates + 2 views. |
| `admin.php` | users, membership, audit, reset | 13 | Reset executes `seed.sql`. |
| `sql_library.php` | admin teaching page | 13 direct + 42 library | Fixed queries; live constraint/transaction demo rolls back. |
| `login.php` | authentication | 1 | Email lookup; timing-equalised verify. |
| `install.php` | localhost installer | 1 + 2 script runs | Runs schema + seed; hardcoded DB name (P-01). |
| `tools/run_db_tests.php` | DB test harness | many | Disposable DB (default `bugtrail_test`), 42 assertions. |
| `tools/run_web_tests.php` | HTTP integration suite | 0 direct SQL | 54 assertions; mutates app DB. |
| `tools/run_showcase_probes.php` | HTTP probes + read-only PDO | read-only checks | 54 probes; ends with admin reset. |

---

## 4. SQL query inventory

Legend for **Params**:
`P` = prepared placeholders; `W` = dynamic fragment built only from internal constants/whitelists/placeholder lists; `I` = integer (cast) interpolation; `F` = fixed literal, no external input; `S` = script execution.
All application queries are prepared with `ATTR_EMULATE_PREPARES = false`.

### 4.1 Connection, authentication, scoping, audit

| ID | Source | Type | Purpose | Params / safety |
|---|---|---|---|---|
| BOOT-01 | `includes/bootstrap.php:86` | SESSION SET | Force `STRICT_TRANS_TABLES` on every connection. | `F` |
| BOOT-02 | `includes/bootstrap.php:239` | SELECT | Load active session user (`user_id, display_name, email, role`). | `P` |
| BOOT-03 | `includes/bootstrap.php:277` | SELECT | Accessible project ids for Administrator (all projects). | `F` |
| BOOT-04 | `includes/bootstrap.php:278` | SELECT | Accessible project ids from `project_members` for other roles. | `P` |
| BOOT-05 | `includes/bootstrap.php:313` | SELECT | Fetch a defect only inside the caller's scope. | `P` + `W` (`defect_scope`) |
| BOOT-06 | `includes/bootstrap.php:319` | INSERT | Append immutable history row. | `P` |
| LAYOUT-01 | `includes/layout.php:82` | SELECT | Project id → `KEY – Name` labels for forms. | `W` + `P` |
| LOGIN-01 | `login.php:21` | SELECT | Find active user by email; fetch hash. | `P` |
| INSTALL-01 | `install.php:20` | SELECT | Detect whether users already exist. | `F` |
| INSTALL-02 | `install.php:37` | SCRIPT | Execute `schema.sql` then `seed.sql`. | `S` (no bind) |
| RESET-01 | `admin.php:59` | SCRIPT | Execute `seed.sql` for demo reset. | `S` (no bind) |

### 4.2 Workflow engine

| ID | Source | Type | Purpose | Params / safety |
|---|---|---|---|---|
| WF-01 | `includes/workflow.php:99-104` | UPDATE | Move status, set/clear `closed_at`, increment `reopen_count`, guarded by `status = from` (optimistic lock + rowCount check). | `P`; enum target validated by map |
| WF-02 | `includes/workflow.php:121-127` | SELECT | Advisory duplicates by project + normalised title (+ component), limited to open defects. | `P` + `W` fixed status rule |

### 4.3 Dashboard (`index.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| DASH-01 | 11-18 | SELECT aggregate | Headline tiles: total, open, critical open, Ready for QA, reopened, escaped, unassigned. | `W` + `P` |
| DASH-02 | 19 | SELECT scalar | Failed QA runs joined to in-scope defects. | `W` + `P` |
| DASH-03 | 23 | SELECT GROUP BY | Defect count by status. | `W` + `P` |
| DASH-04 | 27 | SELECT GROUP BY | Open defect count by severity. | `W` + `P` |
| DASH-05 | 36-37 | SELECT GROUP BY | Reported defects per day, last 14 days. | `W` + `P` |
| DASH-06 | 40-41 | SELECT GROUP BY | Closed defects per day via `closed_at`, last 14 days. | `W` + `P` |
| DASH-07 | 46-52 | SELECT JOIN | Latest 8 history events with defect + actor. | `W` + `P` |

### 4.4 Defect list (`defects.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| DL-01 | 55 | SELECT COUNT | Total rows matching filters + scope. | `W` + `P` |
| DL-02 | 61-67 | SELECT JOIN | Page of defects with project, component, assignee; whitelisted `ORDER BY`, int `LIMIT/OFFSET`. | `W` + `P` + `I` |
| DL-03 | 72 | SELECT | Component filter options. | `W` + `P` |
| DL-04 | 76-79 | SELECT subquery | Developer filter options (active Developer members of accessible projects). | `W` + `P` |

### 4.5 Defect detail and actions (`defect.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| DD-01 | 27 | SELECT … FOR UPDATE | Lock + fresh read of defect inside transaction. | `P` |
| DD-02 | 37 | INSERT | Add comment. | `P` |
| DD-03 | 55-56 | UPDATE | Edit title/description/steps/expected/actual/environment + `title_norm`. | `P` |
| DD-04 | 69-70 | SELECT COUNT | Validate assignee is active Developer member of the project. | `P` |
| DD-05 | 73 | SELECT COUNT | Validate component belongs to project. | `P` |
| DD-06 | 76-77 | SELECT COUNT | Validate target release belongs to project and is Planned/In QA (or current). | `P` |
| DD-07 | 80 | SELECT scalar | Resolve user display name for assignment history. | `P` |
| DD-08 | 88 | SELECT scalar | Resolve old component name for history. | `P` |
| DD-09 | 89 | SELECT scalar | Resolve new component name for history. | `P` |
| DD-10 | 93 | SELECT scalar | Resolve old release version for history. | `P` |
| DD-11 | 94 | SELECT scalar | Resolve new release version for history. | `P` |
| DD-12 | 96-97 | UPDATE | Persist triage fields. | `P` |
| DD-13 | 99 | SELECT | Re-read defect after triage update. | `P` |
| DD-14 | 102 | SELECT | Re-read defect after New→Triaged. | `P` |
| DD-15 | 125-126 | INSERT | Create fix attempt (`Submitted`). | `P` |
| DD-16 | 136 | SELECT | Validate chosen released version for escape. | `P` |
| DD-17 | 138 | UPDATE | Mark escaped + discovered release. | `P` |
| DD-18 | 161-169 | SELECT JOIN | Detail row with project, component, reporter, assignee, target/discovered versions. | `P` |
| DD-19 | 170-171 | SELECT JOIN | Full history for the defect. | `P` |
| DD-20 | 172-173 | SELECT JOIN | Fix attempts with developer names. | `P` |
| DD-21 | 174-176 | SELECT JOIN | Test runs against the defect. | `P` |
| DD-22 | 177-178 | SELECT JOIN | Comments with authors/roles. | `P` |
| DD-23 | 269-270 | SELECT JOIN | Triage assignee options (active Developer members). | `P` |
| DD-24 | 271 | SELECT | Triage component options. | `P` |
| DD-25 | 272-273 | SELECT | Triage target-release options. | `P` |
| DD-26 | 319 | SELECT | Released versions for the escape selector. | `P` |

### 4.6 Report defect (`defect_new.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| DN-01 | 34 | SELECT COUNT | Component belongs to selected project. | `P` |
| DN-02 | 49-55 | INSERT | Insert defect with temporary unique key. | `P` |
| DN-03 | 58 | UPDATE | Replace temporary key with `BT-%06d`. | `P` |
| DN-04 | 71-72 | SELECT JOIN | Component options for accessible projects. | `W` + `P` |

### 4.7 QA lab (`qa.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| QA-01 | 31 | SELECT COUNT | Component belongs to project. | `P` |
| QA-02 | 34-35 | INSERT | Create test case. | `P` |
| QA-03 | 49 | SELECT | Validate active test case. | `P` |
| QA-04 | 55 | SELECT … FOR UPDATE | Lock defect for status transition. | `P` |
| QA-05 | 57 | SELECT | Latest fix attempt, preferring `Submitted`. | `P` |
| QA-06 | 60-61 | INSERT | Record test run (result, build, actual, fix link). | `P` |
| QA-07 | 70 | UPDATE | Mark fix `Passed`. | `P` |
| QA-08 | 78 | UPDATE | Mark fix `Failed`. | `P` |
| QA-09 | 117-122 | SELECT + 2 correlated subqueries | Test-case library with run count and last result. | `W` + `P` |
| QA-10 | 124 | SELECT JOIN | Component options. | `W` + `P` |
| QA-11 | 158-159 | SELECT JOIN | Test-case options for the run form. | `W` + `P` |
| QA-12 | 161-163 | SELECT | Defect options for the run form. | `W` + `P` |
| QA-13 | 184-187 | SELECT JOIN | Test-run history (LIMIT 100, optional result filter). | `W` + `P` |
| QA-14 | 188-189 | SELECT aggregate | Pass/Fail/Blocked totals. | `W` + `P` |
| QA-15 | 190 | SELECT view | Defects with QA failures from `v_qa_failure_summary`. | `W` + `P` |

### 4.8 Releases (`releases.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| REL-01 | 28 | SELECT COUNT | Duplicate version check. | `P` |
| REL-02 | 29 | INSERT | Create release. | `P` |
| REL-03 | 35 | SELECT | Load release for status change. | `P` |
| REL-04 | 40 | SELECT view | Blocker count from `v_release_readiness`. | `P` |
| REL-05 | 44 | UPDATE | Release with `released_at = NOW()`. | `P` |
| REL-06 | 46 | UPDATE | Change status / clear `released_at`. | `P` |
| REL-07 | 58 | SELECT view | Release list, FIELD-ordered status. | `W` + `P` |
| REL-08 | 108-112 | SELECT JOIN | Detail blockers. | `P` + `W` + `P` |
| REL-09 | 113-115 | SELECT JOIN | Detail failed QA runs. | `P` + `W` + `P` |
| REL-10 | 116-117 | SELECT | Detail escaped defects. | `P` + `W` + `P` |

### 4.9 Projects (`projects.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| PRJ-01 | 24 | SELECT COUNT | Duplicate project key. | `P` |
| PRJ-02 | 26 | INSERT | Create project. | `P` |
| PRJ-03 | 28 | INSERT | Add creator as Owner membership. | `P` |
| PRJ-04 | 37 | SELECT COUNT | Duplicate component name in project. | `P` |
| PRJ-05 | 38 | INSERT | Create component. | `P` |
| PRJ-06 | 53 | SELECT view | Project summary cards. | `W` + `P` |
| PRJ-07 | 55 | SELECT | Components per project. | `W` + `P` |
| PRJ-08 | 57 | SELECT JOIN | Members per project. | `W` + `P` |

### 4.10 Reports (`reports.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| REP-01 | 16-20 | SELECT aggregate | Total, escaped, reopened, average days to close. | `W` + `P` |
| REP-02 | 21-22 | SELECT COUNT DISTINCT | Defects ever closed (history-based) for reopen rate. | `W` + `P` |
| REP-03 | 26 | SELECT GROUP BY | Counts by status. | `W` + `P` |
| REP-04 | 27 | SELECT GROUP BY | Counts and open counts by severity. | `W` + `P` |
| REP-05 | 28-30 | SELECT JOIN GROUP BY | Counts/open by project + component. | `W` + `P` |
| REP-06 | 32 | SELECT view | Per-project health. | `W` + `P` |
| REP-07 | 33 | SELECT view | QA failures/blocked summary. | `W` + `P` |

### 4.11 Administration (`admin.php`)

| ID | Line | Type | Purpose | Params |
|---|---|---|---|---|
| ADM-01 | 26 | SELECT COUNT | Duplicate email. | `P` |
| ADM-02 | 27 | INSERT | Create user (bcrypt hash). | `P` |
| ADM-03 | 35 | UPDATE | Toggle `is_active` (`1 - is_active`). | `P` |
| ADM-04a | 41 | SELECT COUNT | Validate user exists (membership add). | `P` |
| ADM-04b | 41 | SELECT COUNT | Validate project exists (membership add). | `P` |
| ADM-05 | 44 | SELECT COUNT | Duplicate membership. | `P` |
| ADM-06 | 45 | INSERT | Add membership (`Member`). | `P` |
| ADM-07 | 52 | DELETE | Remove membership. | `P` |
| ADM-08 | 77 | SELECT | User list. | `F` |
| ADM-09 | 79 | SELECT | Project select options. | `F` |
| ADM-10 | 82-83 | SELECT JOIN | Membership matrix. | `F` |
| ADM-11 | 89-91 | SELECT JOIN | Audit trail, optional event/key filters, LIMIT 60. | `W` + `P` |
| ADM-12 | 92 | SELECT DISTINCT | Event-type filter options. | `F` |

### 4.12 SQL library (`includes/sql_queries.php`, executed by `sql_library.php:20/98`)

Each entry has a result query and an independent verification query. The page executes
both with `db()->query()` (fixed strings) and reconciles the counts.

| ID | Library entry (line) | SQL | Verify | Reconcile |
|---|---|---|---|---|
| SL-01 / SLV-01 | Early-stage work (16-17) | Status IN list, priority DESC | COUNT of same statuses | rows |
| SL-02 / SLV-02 | Defect with project/reporter/assignee (21-22) | INNER + LEFT JOINs | COUNT defects | rows |
| SL-03 / SLV-03 | Counts by status (26-27) | GROUP BY status | COUNT defects | sum:defect_count |
| SL-04 / SLV-04 | Components ≥5 defects (31-32) | JOIN + GROUP BY + HAVING | COUNT qualifying components | rows |
| SL-05 / SLV-05 | Avg days to close per project (36-37) | AVG + TIMESTAMPDIFF | COUNT Closed defects | sum:closed_defects |
| SL-06 / SLV-06 | Older than average open defect (41-42) | Scalar subquery | AVG open age | show |
| SL-07 / SLV-07 | Projects with no defects (46-47) | NOT EXISTS | LEFT JOIN IS NULL count | rows |
| SL-08 / SLV-08 | Releases with unresolved Critical (51-52) | IN subquery | COUNT DISTINCT targets | rows |
| SL-09 / SLV-09 | Query `v_open_defects` (56-57) | View + ORDER BY | COUNT open | rows |
| SL-10 / SLV-10 | `v_release_readiness` (61-62) | View | COUNT releases | rows |
| SL-11 / SLV-11 | `v_defect_summary_by_project` (66-67) | View | COUNT defects | sum:total_defects |
| SL-12 / SLV-12 | QA failures per defect (71-72) | JOIN + GROUP BY | COUNT failed runs with defect | sum:failed_runs |
| SL-13 / SLV-13 | Blockers as plain JOIN (76-77) | JOIN + status filters | SUM view blockers for Planned/In QA | rows |
| SL-14 / SLV-14 | Title search (81-82) | LIKE | REGEXP count | rows |
| SL-15 / SLV-15 | Last 14 days (86-87) | BETWEEN | Range count | rows |
| SL-16 / SLV-16 | IS NULL (91-92) | NULL predicates | NOT (both non-NULL) count | rows |
| SL-17 / SLV-17 | Latest 5 runs (96-97) | ORDER BY + LIMIT 5 | LEAST(5, COUNT) | rows |
| SL-18 / SLV-18 | UNION work queue (101-102) | UNION | COUNT of union statuses | rows |
| SL-19 / SLV-19 | History of BT-000002 (106-107) | JOIN history/users | COUNT history for key | rows |
| SL-20 / SLV-20 | EXPLAIN filtered list (111-112) | EXPLAIN + index inventory | information_schema | show |
| SL-21 / SLV-21 | Dashboard reconciliation (116-117) | Scalar subqueries | COUNT `v_open_defects` | show |

**Static examples (shown, never executed):** 6 entries at lines 125-130 — DDL, INSERT,
UPDATE, DELETE fixture, transaction rollback, GRANT/REVOKE.

### 4.13 SQL library live demo and authorization (`sql_library.php`)

| ID | Line | Type | Purpose | Safety |
|---|---|---|---|---|
| SLD-01 | 45 | SELECT COUNT | Count scratch project `ZZ`. | fixed |
| SLD-02 | 57 | INSERT | Insert scratch project inside transaction. | `P` |
| SLD-03 | 59 | UPDATE | Rename scratch project. | fixed |
| SLD-04 | 60 | SELECT | Read scratch project name. | fixed |
| SLD-05 | 61 | INSERT (expected reject) | Duplicate UNIQUE key. | `P` |
| SLD-06 | 62 | INSERT (expected reject) | FK to nonexistent project. | `P` |
| SLD-07 | 63 | INSERT (expected reject) | NULL title. | `P` |
| SLD-08 | 64 | INSERT (expected reject) | Invalid ENUM severity. | `P` |
| SLD-09 | 65 | INSERT (expected reject) | Released release without `released_at`. | fixed |
| SLD-10 | 66 | UPDATE (expected reject) | History UPDATE trigger. | fixed |
| SLD-11 | 67 | DELETE (expected reject) | History DELETE trigger. | fixed |
| SLD-12 | 134 | SELECT | `CURRENT_USER()`. | fixed |
| SLD-13 | 135 | SHOW | `SHOW GRANTS FOR CURRENT_USER()`. | fixed |

All demo mutations run inside `BEGIN … ROLLBACK`; nothing is persisted.

---

## 5. Database-backed application features → queries

| Feature | Entry point | Queries used |
|---|---|---|
| Sign in / session auth | `login.php`, `bootstrap.php` | LOGIN-01, BOOT-02 |
| Role gate / project scope | every page | BOOT-03/04/05, LAYOUT-01 |
| Dashboard metrics + trend + activity | `index.php` | DASH-01…07 |
| Defect list, search, filters, paging | `defects.php` | DL-01…04 |
| Defect detail (history, fixes, runs, comments) | `defect.php` | DD-01, DD-18…22 |
| Report defect + advisory duplicates | `defect_new.php` | DN-01…04, WF-02 |
| Comment | `defect.php` | DD-02 |
| Edit defect details | `defect.php` | DD-03 |
| Triage (severity/priority/assignee/component/release) | `defect.php` | DD-04…14 |
| Lifecycle transitions | `defect.php` + `workflow.php` | DD-01, WF-01, BOOT-06 |
| Submit fix | `defect.php` | DD-15 |
| Mark escaped | `defect.php` | DD-16, DD-17 |
| Test cases | `qa.php` | QA-01…03, QA-09…11 |
| Record test run + QA verdict | `qa.php` | QA-04…08, WF-01 |
| QA history / failure summary | `qa.php` | QA-12…15 |
| Releases + readiness | `releases.php` | REL-01…10 |
| Projects + components | `projects.php` | PRJ-01…08 |
| Reports | `reports.php` | REP-01…07 |
| Users / membership / audit | `admin.php` | ADM-01…12 |
| Reset demo data | `admin.php` | RESET-01 |
| Install | `install.php` | INSTALL-01/02 |
| Teaching query library | `sql_library.php` | SL/SLV 01…21, SLD-01…13 |

---

## 6. Existing automated tests (read, not trusted)

| Suite | File | Assertions | Target DB | Mutates data? | Restores? |
|---|---|---:|---|---|---|
| DB / schema suite | `tools/run_db_tests.php` | 42 | Creates **`bugtrail_test`** (drops it first) | Yes, inside one transaction | Rolls back mutations; drops/recreates test DB |
| HTTP integration | `tools/run_web_tests.php` | 54 | Application DB via HTTP | Yes (project Q4, defects, comments, members) | **No** — requires reseed |
| HTTP showcase probes | `tools/run_showcase_probes.php` | 54 | Application DB via HTTP + read-only PDO | Yes | Admin reset at the end (depends on `seed.sql`) |

Historical claims found in repository docs: DB 42/42, web 54/54, probes 53/54. The probe
failure was previously attributed to a strict string-vs-int comparison in the final
assertion (live PDO returns integers; the assertion compares with strings). This is a
**test-harness defect**, not evidence of an application failure — it is re-verified in the
execution phase.

---

## 7. Identified problems and execution outcome

Severity: **S1** critical, **S2** high, **S3** medium, **S4** low.
Status: **FIXED** = reproduced (where applicable), code changed and re-tested; **ACCEPTED** = verified but
intentionally left (documented risk/design); **GAP** = missing feature, not a data-correctness defect.

| ID | Sev | Finding | Evidence | Status | Action taken / remaining |
|---|---|---|---|---|---|
| P-01 | S2 | `seed.sql` and `schema.sql` hardcode `USE bugtrail;` / `CREATE DATABASE bugtrail`. `admin.php` reset and `install.php` execute those files through the configured connection. If `config.db.name` is not `bugtrail`, reset truncates and reseeds the **wrong** database. | `seed.sql:7`, `schema.sql:9-11`, `admin.php:59`, `install.php:37-38` | **FIXED** | Added `sql_retarget()` (`includes/sqlrunner.php`) and applied it in both executors. Verified by installing into `bugtrail_audit_install_probe` (7 users/17 defects created there) and by reset tracing `USE bugtrail_sql_audit`; original `bugtrail` stayed at 7/17/89. |
| P-02 | S3 | Admin reset is not atomic. `sql_run_script()` executes statements one by one; `seed.sql` starts with 12 `TRUNCATE`s, each an implicit commit. A failure mid-run leaves the app empty or partially seeded. | `includes/sqlrunner.php:65-79`, `seed.sql:9-21` | ACCEPTED | TRUNCATE cannot roll back. Reset is idempotent and re-runnable; documented in `SQL_FIXES_AND_MIGRATIONS.md`. |
| P-03 | S3 | `allow_reset => true` in the shipped `config/config.php`, while `config.example.php` recommends `false`. A one-click destructive reset is exposed by default. | `config/config.php:20`, `config.example.php:20` | ACCEPTED | Demo app depends on it (probe TC-03). Documented: set `false` outside demos. |
| P-04 | S3 | Release creation validated the target date with a regex only. `2026-02-31` matched but MariaDB strict mode rejected it; only `RuleException` was caught, so `PDOException` reached the global handler → HTTP 500. | `releases.php:26`, `52` | **FIXED** | Reproduced: `POST /releases.php` → 500, 0 rows inserted. Replaced with `DateTimeImmutable::createFromFormat('!Y-m-d', …)` + round-trip. Re-tested: 200 + “Target date must be a valid date.”, 0 rows. |
| P-05 | S3 | Login throttle is stored per session (`$_SESSION['login_fails']`), so a new session resets the counter. | `login.php:17-30` | ACCEPTED | App-level rate limiting is outside SQL scope; documented. Probes still confirm 6th attempt in one session is blocked. |
| P-06 | S4 | `test_runs` has no database-level guarantee that `defect_id` belongs to the same project as `test_case_id`, nor that `fix_id` belongs to `defect_id`. The app checks the project at insert time; direct SQL can create inconsistent rows. | schema `test_runs` FKs; `qa.php:49-61` | ACCEPTED | Defence-in-depth gap documented; a schema change would require `project_id` on `test_runs` (not justified here). |
| P-07 | S4 | Duplicate checks in `projects.php`, `releases.php` and `admin.php` are check-then-insert without a transaction. Under concurrency the UNIQUE key rejects the second insert as an uncaught `PDOException` → 500. | `projects.php:24-26`, `releases.php:28-29`, `admin.php:26-27` | ACCEPTED | Single-user demo; admin already catches `PDOException`. Documented as residual race. |
| P-08 | S4 | Dashboard "closed" trend derives from `defects.closed_at`. Closing then reopening removes the closure from the chart, so the trend differs from historical closure events. | `index.php:40-41` | ACCEPTED | Reporting semantic, not a data error (history still holds every closure). Documented. |
| P-09 | S4 | `UPDATE users SET is_active = 1 - is_active WHERE user_id = ?` reported success even when the id did not exist (0 rows). | `admin.php:35` | **FIXED** | Added `rowCount()` check. Verified: `user_id=999999` → 200 + “User not found.” (was 302 + success flash). |
| P-10 | S4 | Removing a membership has no business-rule guard. The FK blocks removal only when the member is still referenced; otherwise an owner can be removed and lose access. | `admin.php:54`, `fk_defects_project_*`, `fk_tc_project_creator` | ACCEPTED | May be intentional administration behaviour; documented. |
| P-11 | S4 | Test cases cannot be edited or deactivated through the UI, although `is_active` exists and all reads filter on it. | `qa.php` (only `new_case` and `run`) | GAP | Functional gap; out of SQL-fix scope. |
| P-12 | S4 | `attachments` table exists but has no application code path (documented as deferred). | schema; trace shows 0 statements touching it | GAP | Report only. |
| P-13 | S4 | Repository documentation was stale: `README.md` said the project was never executed; `docs/TEST_CASES.md` marks all 63 cases “Not Run”. | `README.md:37-38`, `docs/TEST_CASES.md` | PARTIAL | README execution status updated with measured results; the historical test-case table is superseded by `SQL_QUERY_TEST_REPORT.md`. |
| P-14 | S4 | Probe assertion compared PDO integers to strings (`$counts['u'] === '7'`), so TC-03 failed even though reset restored the seed exactly. | `tools/run_showcase_probes.php:441-443` | **FIXED** | Cast to int; probes now 54/54 twice. |
| P-15 | S4 | `run_db_tests.php` renamed `bugtrail` → `bugtrail_test` with a regex across the whole script, which also rewrote demo e-mail domains. | `tools/run_db_tests.php:58-64` | **FIXED** | Negative lookbehind excludes `@bugtrail.local`; verified all 7 demo e-mails survive in the test DB and the suite is 42/42. |

**Potential issues checked and found NOT to be defects (for the record):**
- SQL injection: all user input is bound; dynamic SQL uses placeholders, whitelisted
  identifiers, or cast integers. The SQL library is fixed-string and admin-only.
- Cross-project leakage: `defect_scope()` is applied to every defect query; developer
  narrowing is explicit; `fetch_defect_for()` re-checks scope.
- History immutability: both UPDATE and DELETE are blocked and covered by tests.
- Terminal/closed consistency: enforced by `chk_defect_closed` and the workflow engine.
- Duplicate advisory: `title_norm` is normalised, project/component scoped, open-only.

---

## 8. Baseline evidence (read-only, 2026-10-31)

```
$ mysql -u root bugtrail -e "SELECT VERSION();"
10.4.32-MariaDB

Object counts (information_schema):
tables 12 | views 4 | triggers 2 | FKs 33 | CHECKs 6 | non-PRIMARY indexes 36

Row counts:
users 7 | projects 3 | project_members 13 | components 6 | releases 5
defects 17 | defect_history 89 | fix_attempts 7 | test_cases 7
test_runs 6 | comments 5 | attachments 0
```

Backup location (outside web root):
`C:\Users\shami\AppData\Local\bugtrail_sql_audit_backups\bugtrail_pre_audit_20261031.sql`

---

## 9. Status and next steps

- **This document:** inventory complete and reconciled with the execution results.
- **Execution:** completed on 2026-11-01 against `bugtrail_sql_audit` (disposable copy).
  Results: DB suite 42/42, HTTP suite 54/54, showcase probes 54/54, SQL library 21/21
  reconciled, live transaction demo 7/7 rejections + rollback, page/role sweep 146/146.
  Full evidence: `SQL_QUERY_TEST_REPORT.md`.
- **Fixes:** P-01, P-04, P-09, P-14, P-15 fixed; P-13 partially (README); the rest are
  accepted residual risks or feature gaps, recorded in `SQL_FIXES_AND_MIGRATIONS.md`.
- **Schema changes:** none. Object counts and a column-definition MD5 are identical between
  `bugtrail` and `bugtrail_sql_audit` (`12/4/2/33/6/36`, hash
  `f2b483fce514ab3ee15de8710aee1851`), so no migration is proposed.
- **Remaining deliverables:** teacher guide, showcase SQL, fixes document, readiness report
  and the A4 PDF booklet.
