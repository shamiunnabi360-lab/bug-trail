-- =====================================================================
-- BugTrail  |  VERIFIED SQL SHOWCASE
-- File      : docs/sql-audit/BUGTRAIL_SQL_SHOWCASE.sql
-- Verified  : 2026-11-01 against a freshly seeded disposable copy
--             (bugtrail_sql_audit, same object fingerprint as schema.sql)
-- Server    : MariaDB 10.4.32, InnoDB, utf8mb4, STRICT_TRANS_TABLES
-- Seed state: 7 users, 3 projects, 13 members, 6 components, 5 releases,
--             17 defects, 89 history rows, 7 fix attempts, 7 test cases,
--             6 test runs, 5 comments, 0 attachments.
--
-- HOW TO USE
--   PART A  Read-only. Safe on any BugTrail database.
--   PART B  Data-changing, but every block ends in ROLLBACK. Safe as
--           written; still recommended on a copy, not production.
--   PART C  Deliberately failing constraint/trigger probes. Each line is
--           commented out; uncomment ONE at a time and expect the stated
--           error. Never run these on data you care about.
--   PART D  Destructive statements, commented out. Do not run. Shown only
--           so the risk is explicit.
--
--   Row counts in the comments are for the demo seed. Your own data may
--   produce different numbers; the SQL is what was verified.
-- =====================================================================

USE bugtrail;

-- #####################################################################
-- PART A  READ-ONLY QUERIES
-- #####################################################################

-- ---------------------------------------------------------------------
-- A1. INSPECTION: what objects exist?
-- ---------------------------------------------------------------------

-- 12 base tables (verified: 12).
SELECT table_name, engine
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
ORDER BY table_name;

-- 4 views (verified: 4).
SELECT table_name
FROM information_schema.tables
WHERE table_schema = DATABASE() AND table_type = 'VIEW'
ORDER BY table_name;

-- 2 immutability triggers on defect_history (verified: 2).
SHOW TRIGGERS;

-- 33 foreign keys, including the composite same-project keys (verified: 33).
SELECT table_name, constraint_name,
       GROUP_CONCAT(column_name ORDER BY ordinal_position) AS fk_columns,
       referenced_table_name,
       GROUP_CONCAT(referenced_column_name ORDER BY ordinal_position) AS ref_columns
FROM information_schema.key_column_usage
WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL
GROUP BY table_name, constraint_name, referenced_table_name
ORDER BY table_name, constraint_name;

-- 36 non-PRIMARY indexes = 18 explicit + 7 unique + 11 auto-created for FKs
-- (verified: 36 distinct index names across all tables).
SELECT COUNT(DISTINCT table_name, index_name) AS non_primary_indexes
FROM information_schema.statistics
WHERE table_schema = DATABASE() AND index_name <> 'PRIMARY';

-- Indexes on the busiest table, in declaration order (verified: 12 entries).
SELECT index_name, non_unique,
       GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns_in_index
FROM information_schema.statistics
WHERE table_schema = DATABASE() AND table_name = 'defects'
GROUP BY index_name, non_unique
ORDER BY index_name;

-- 6 CHECK constraints and their exact clauses (verified: 6).
SELECT tc.table_name, tc.constraint_name, cc.check_clause
FROM information_schema.table_constraints tc
JOIN information_schema.check_constraints cc
  ON cc.constraint_schema = tc.constraint_schema
 AND cc.constraint_name   = tc.constraint_name
WHERE tc.constraint_schema = DATABASE() AND tc.constraint_type = 'CHECK'
ORDER BY tc.table_name, tc.constraint_name;

-- Full column definition of the central table.
SELECT column_name, column_type, is_nullable, column_default, column_key, extra
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'defects'
ORDER BY ordinal_position;

-- ---------------------------------------------------------------------
-- A2. SELECT / WHERE / IN / LIKE / BETWEEN / IS NULL / ORDER BY / LIMIT
-- ---------------------------------------------------------------------

-- All defects, most urgent first. ENUM priority sorts by declaration order
-- (Low, Medium, High, Urgent), not alphabetically. Verified: 17 rows.
SELECT defect_key, title, status, severity, priority, created_at
FROM defects
ORDER BY priority DESC, created_at ASC;

-- IN on a status list. Verified: 6 rows (2 New, 2 Triaged, 2 In Progress).
SELECT defect_key, title, status, priority
FROM defects
WHERE status IN ('New', 'Triaged', 'In Progress')
ORDER BY priority DESC, created_at ASC;

-- LIKE with wildcards is case-insensitive under utf8mb4_unicode_ci.
-- Verified: 3 rows (two "login", one "logout").
SELECT defect_key, title, status
FROM defects
WHERE title LIKE '%login%' OR title LIKE '%logout%'
ORDER BY defect_key;

-- BETWEEN is inclusive on both ends. Verified: 10 rows on the demo seed.
-- BT-000013 was seeded exactly 14 days ago; it drops out as soon as the
-- clock moves past the boundary, so the count is time-dependent by design.
SELECT defect_key, title, created_at
FROM defects
WHERE created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND NOW()
ORDER BY created_at DESC;

-- IS NULL, never "= NULL". Verified: 4 rows (BT-4, BT-5, BT-11, BT-17).
SELECT defect_key, title, status,
       assignee_id IS NULL      AS unassigned,
       target_release_id IS NULL AS no_release
FROM defects
WHERE (assignee_id IS NULL OR target_release_id IS NULL)
  AND status NOT IN ('Closed', 'Duplicate', 'Not Reproducible', 'Won''t Fix')
ORDER BY defect_key;

-- Sort newest first, keep five. Verified: 5 rows (6 runs exist).
SELECT tr.test_run_id, tc.title, tr.result, tr.build_reference, tr.executed_at
FROM test_runs tr
JOIN test_cases tc ON tc.test_case_id = tr.test_case_id
ORDER BY tr.executed_at DESC
LIMIT 5;

-- ---------------------------------------------------------------------
-- A3. JOINS
-- ---------------------------------------------------------------------

-- INNER JOIN for mandatory parents; LEFT JOIN for the optional assignee so
-- unassigned defects are not dropped. Verified: 17 rows, 4 with NULL assignee.
SELECT d.defect_key, d.title,
       p.name            AS project_name,
       reporter.display_name AS reporter,
       assignee.display_name AS assignee
FROM defects d
JOIN projects p            ON p.project_id  = d.project_id
JOIN users reporter        ON reporter.user_id = d.reporter_id
LEFT JOIN users assignee   ON assignee.user_id = d.assignee_id
ORDER BY d.defect_id;

-- Four-table join with optional component and target release.
-- Verified: 17 rows; component / release columns are NULL where unset.
SELECT d.defect_key, d.title, p.project_key,
       c.name AS component,
       r.version AS target_release,
       u.display_name AS assignee
FROM defects d
JOIN projects p          ON p.project_id = d.project_id
JOIN users u             ON u.user_id    = d.reporter_id
LEFT JOIN components c   ON c.component_id = d.component_id
LEFT JOIN releases r     ON r.release_id   = d.target_release_id
ORDER BY d.defect_key;

-- Release-readiness blockers written as a plain join. Verified: 5 rows
-- (3 on release 1.1.0, 2 on release 1.0.0 of the Pay Gateway).
SELECT r.version, d.defect_key, d.title, d.severity, d.status
FROM releases r
JOIN defects d ON d.target_release_id = r.release_id
WHERE r.status IN ('Planned', 'In QA')
  AND d.severity IN ('High', 'Critical')
  AND d.status NOT IN ('Verified', 'Closed', 'Duplicate', 'Not Reproducible', 'Won''t Fix')
ORDER BY r.version, d.severity DESC;

-- ---------------------------------------------------------------------
-- A4. AGGREGATES: GROUP BY, HAVING, AVG
-- ---------------------------------------------------------------------

-- Counts per status. Verified: 11 groups adding up to 17.
SELECT status, COUNT(*) AS defect_count
FROM defects
GROUP BY status
ORDER BY defect_count DESC, status;

-- HAVING filters groups after aggregation. Verified: 1 row
-- (component "Login" has 5 defects; next highest has 3).
SELECT c.name, COUNT(d.defect_id) AS defect_count
FROM components c
JOIN defects d ON d.component_id = c.component_id
GROUP BY c.component_id, c.name
HAVING COUNT(d.defect_id) >= 5
ORDER BY defect_count DESC;

-- Average days from report to close, per project. NULL closed_at rows never
-- contribute because they are filtered out first. Verified: CP 15.0 days
-- over 1 closed defect, PG 15.0 days over 1 closed defect.
SELECT p.project_key,
       COUNT(*) AS closed_defects,
       ROUND(AVG(TIMESTAMPDIFF(HOUR, d.created_at, d.closed_at)) / 24, 1) AS avg_days_to_close
FROM defects d
JOIN projects p ON p.project_id = d.project_id
WHERE d.status = 'Closed'
GROUP BY p.project_id, p.project_key
ORDER BY p.project_key;

-- ---------------------------------------------------------------------
-- A5. SUBQUERIES
-- ---------------------------------------------------------------------

-- Scalar subquery: open defects older than the average open defect.
-- Verified: 3 rows on the demo seed (BT-2 50d, BT-8 20d, BT-3 12d; average
-- open age 11.2 days). Time-dependent: ages are relative to NOW().
SELECT defect_key, title, status, created_at
FROM defects
WHERE closed_at IS NULL
  AND TIMESTAMPDIFF(DAY, created_at, NOW()) > (
        SELECT AVG(TIMESTAMPDIFF(DAY, created_at, NOW()))
        FROM defects WHERE closed_at IS NULL)
ORDER BY created_at;

-- Correlated NOT EXISTS: projects with no defects. Verified: 1 row
-- ("Legacy Tools" is seeded deliberately defect-free).
SELECT p.project_id, p.project_key, p.name
FROM projects p
WHERE NOT EXISTS (
  SELECT 1 FROM defects d WHERE d.project_id = p.project_id
);

-- IN with a subquery: releases targeted by unresolved Critical defects.
-- Verified: 1 row (release 1.1.0; release 5's critical defect is Closed).
SELECT r.release_id, r.version, r.status
FROM releases r
WHERE r.release_id IN (
  SELECT d.target_release_id
  FROM defects d
  WHERE d.severity = 'Critical'
    AND d.target_release_id IS NOT NULL
    AND d.status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix')
);

-- ---------------------------------------------------------------------
-- A6. VIEWS
-- ---------------------------------------------------------------------

-- "Open" hides the terminal-status rule in one place. Verified: 12 rows.
SELECT *
FROM v_open_defects
ORDER BY priority DESC, created_at ASC;

-- One row per release with blockers, failed QA runs and escaped defects.
-- Verified: 5 rows (one per release).
SELECT release_id, project_key, version, status, targeted_defects,
       unresolved_high_critical, failed_qa_runs, escaped_defects
FROM v_release_readiness
ORDER BY project_key, version;

-- One row per project. Verified: 3 rows, total_defects adds up to 17
-- (CP 11, PG 6, LT 0).
SELECT *
FROM v_defect_summary_by_project
ORDER BY project_key;

-- QA failure summary. Verified: 1 row (BT-000003 with 1 failed run).
SELECT *
FROM v_qa_failure_summary
ORDER BY defect_key;

-- ---------------------------------------------------------------------
-- A7. UNION
-- ---------------------------------------------------------------------

-- Combined queue: open work plus reopened defects. UNION removes duplicates;
-- a row can only belong to one of the two branches here. Verified: 11 rows.
SELECT defect_key, title, status, 'open' AS queue
FROM defects
WHERE status IN ('New','Triaged','Assigned','In Progress','Ready for QA')
UNION
SELECT defect_key, title, status, 'reopened'
FROM defects
WHERE status = 'Reopened'
ORDER BY defect_key;

-- ---------------------------------------------------------------------
-- A8. REPORTING
-- ---------------------------------------------------------------------

-- Dashboard totals straight from COUNT queries. Verified:
-- open 12, critical open 2, ready for QA 2, failed QA runs 1, reopened 1,
-- escaped 2.
SELECT
  (SELECT COUNT(*) FROM defects
     WHERE status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')) AS open_defects,
  (SELECT COUNT(*) FROM defects
     WHERE severity = 'Critical'
       AND status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')) AS critical_open,
  (SELECT COUNT(*) FROM defects WHERE status = 'Ready for QA') AS ready_for_qa,
  (SELECT COUNT(*) FROM test_runs WHERE result = 'Fail') AS failed_qa_runs,
  (SELECT COUNT(*) FROM defects WHERE reopen_count > 0) AS reopened,
  (SELECT COUNT(*) FROM defects WHERE is_escaped = 1) AS `escaped`;

-- Per-project health report. Verified: 3 rows.
SELECT project_key, project_name, total_defects, open_defects, closed_defects,
       critical_open, reopened_defects, escaped_defects
FROM v_defect_summary_by_project
ORDER BY open_defects DESC, project_key;

-- Audit trail of the reopened defect BT-000002 in chronological order.
-- Verified: 10 events, including the earlier Closed event still present
-- next to the later Reopened event.
SELECT h.created_at, h.event_type, h.old_value, h.new_value,
       a.display_name AS actor, h.note
FROM defect_history h
JOIN defects d ON d.defect_id = h.defect_id
JOIN users a   ON a.user_id   = h.actor_id
WHERE d.defect_key = 'BT-000002'
ORDER BY h.created_at, h.history_id;

-- ---------------------------------------------------------------------
-- A9. INDEXES / EXPLAIN
-- ---------------------------------------------------------------------

-- Verified plan on MariaDB 10.4.32: type=ref, key=idx_defects_filter,
-- ref=const,const, Extra="Using index condition; Using where; Using filesort".
-- idx_defects_filter is (project_id, status, priority, created_at), so the
-- equality on project_id + status uses the leftmost prefix; created_at sits
-- after priority, hence the filesort for ORDER BY created_at DESC.
-- Plans are data-dependent: re-run EXPLAIN on your own database.
EXPLAIN SELECT defect_key, title
FROM defects
WHERE project_id = 1 AND status = 'In Progress'
ORDER BY created_at DESC;

-- Prove the index exists and show its column order.
SELECT index_name,
       GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns_in_index
FROM information_schema.statistics
WHERE table_schema = DATABASE() AND table_name = 'defects'
GROUP BY index_name
ORDER BY index_name;

-- #####################################################################
-- PART B  DATA-CHANGING, ALWAYS ROLLED BACK
-- Each block is safe as written because it ends in ROLLBACK.
-- AUTO_INCREMENT counters are NOT rolled back in InnoDB (gaps are normal).
-- #####################################################################

-- B1. INSERT then ROLLBACK: a new project exists inside the transaction
-- and is gone afterwards. Verified: 1 then 0.
START TRANSACTION;
INSERT INTO projects (project_key, name, created_by) VALUES ('ZZ', 'Scratch', 2);
SELECT COUNT(*) AS inside_transaction FROM projects WHERE project_key = 'ZZ';
ROLLBACK;
SELECT COUNT(*) AS after_rollback FROM projects WHERE project_key = 'ZZ';

-- B2. UPDATE then ROLLBACK: before / inside / after values.
-- Verified: Low -> High -> Low for BT-000004.
START TRANSACTION;
SELECT defect_key, priority FROM defects WHERE defect_key = 'BT-000004';
UPDATE defects SET priority = 'High' WHERE defect_key = 'BT-000004';
SELECT defect_key, priority FROM defects WHERE defect_key = 'BT-000004';
ROLLBACK;
SELECT defect_key, priority FROM defects WHERE defect_key = 'BT-000004';

-- B3. Disposable fixture row: INSERT, verify, DELETE, then ROLLBACK.
-- Verified: 1 row inside, 0 after delete, 6 components total after rollback.
START TRANSACTION;
INSERT INTO components (project_id, name) VALUES (1, 'TEMP-SHOWCASE');
SELECT COUNT(*) AS fixture_inside FROM components WHERE project_id = 1 AND name = 'TEMP-SHOWCASE';
DELETE FROM components WHERE project_id = 1 AND name = 'TEMP-SHOWCASE';
SELECT COUNT(*) AS fixture_after_delete FROM components WHERE project_id = 1 AND name = 'TEMP-SHOWCASE';
ROLLBACK;
SELECT COUNT(*) AS components_total FROM components;

-- #####################################################################
-- PART C  CONSTRAINT AND TRIGGER PROBES (EXPECTED TO FAIL)
-- Uncomment exactly one statement at a time. Every probe below was executed
-- during the audit and produced the error shown. Run the probe inside
-- START TRANSACTION ... ROLLBACK when it could otherwise leave a row.
-- #####################################################################

-- C1. Duplicate e-mail (UNIQUE uq_users_email)
-- Expected: ERROR 1062 (23000) Duplicate entry 'admin@bugtrail.local' for key 'uq_users_email'
-- INSERT INTO users (display_name, email, password_hash, role)
-- VALUES ('Dup', 'admin@bugtrail.local', 'x', 'Reporter');

-- C2. Invalid ENUM status under STRICT_TRANS_TABLES
-- Expected: ERROR 1265 (01000) Data truncated for column 'status' at row 1
-- INSERT INTO defects (defect_key, project_id, reporter_id, title, title_norm, description, status)
-- VALUES ('BT-999999', 1, 6, 'x', 'x', 'x', 'Bogus');

-- C3. Missing parent project (fk_defects_project)
-- Expected: ERROR 1452 (23000) ... CONSTRAINT `fk_defects_project` fails
-- INSERT INTO defects (defect_key, project_id, reporter_id, title, title_norm, description)
-- VALUES ('BT-999998', 999, 6, 'x', 'x', 'x');

-- C4. Cross-project component (composite fk_defects_component_project)
-- Component 4 belongs to project 2; the defect claims project 1.
-- Expected: ERROR 1452 (23000) ... CONSTRAINT `fk_defects_component_project` fails
-- INSERT INTO defects (defect_key, project_id, component_id, reporter_id, title, title_norm, description)
-- VALUES ('BT-999997', 1, 4, 6, 'x', 'x', 'x');

-- C5. Terminal status without closed_at (chk_defect_closed)
-- Expected: ERROR 4025 (23000) CONSTRAINT `chk_defect_closed` failed
-- UPDATE defects SET status = 'Closed', closed_at = NULL WHERE defect_key = 'BT-000004';

-- C6. Released status without released_at (chk_release_released)
-- Expected: ERROR 4025 (23000) CONSTRAINT `chk_release_released` failed
-- UPDATE releases SET status = 'Released', released_at = NULL WHERE release_id = 2;

-- C7. Escaped defect with no discovered release (chk_defect_escaped)
-- Expected: ERROR 4025 (23000) CONSTRAINT `chk_defect_escaped` failed
-- UPDATE defects SET is_escaped = 1, discovered_release_id = NULL WHERE defect_key = 'BT-000004';

-- C8. Invalid test-run result (chk_runs_result)
-- Expected: ERROR 4025 (23000) CONSTRAINT `chk_runs_result` failed
-- INSERT INTO test_runs (test_case_id, tester_id, result, actual_result, build_reference)
-- VALUES (1, 5, 'Maybe', 'x', 'x');

-- C9. Duplicate defect key (UNIQUE uq_defects_key)
-- Expected: ERROR 1062 (23000) Duplicate entry 'BT-000001' for key 'uq_defects_key'
-- INSERT INTO defects (defect_key, project_id, reporter_id, title, title_norm, description)
-- VALUES ('BT-000001', 1, 6, 'x', 'x', 'x');

-- C10. Immutability trigger: UPDATE defect_history
-- Expected: ERROR 1644 (45000) defect_history is immutable: UPDATE rejected
-- UPDATE defect_history SET note = 'tampered' WHERE history_id = 1;

-- C11. Immutability trigger: DELETE from defect_history
-- Expected: ERROR 1644 (45000) defect_history is immutable: DELETE rejected
-- DELETE FROM defect_history WHERE history_id = 1;

-- #####################################################################
-- PART D  DESTRUCTIVE EXAMPLES  —  DO NOT RUN
-- These are shown so the risk is explicit. They were NOT executed.
-- Take a backup first (see docs/sql-audit/SQL_QUERY_TEST_REPORT.md,
-- section 2) and preferably work on a copy.
-- #####################################################################

-- D1. DANGER: TRUNCATE is DDL-like and does NOT fire the immutability
--     triggers, so it can empty the audit trail. schema.sql/seed.sql use it.
-- TRUNCATE TABLE defect_history;

-- D2. DANGER: drops the table and everything in it.
-- DROP TABLE defects;

-- D3. DANGER: deletes every defect. Child FKs (history, comments, test_runs,
--     fix_attempts, attachments) will normally block this; never disable
--     FOREIGN_KEY_CHECKS to "make it work".
-- DELETE FROM defects;

-- D4. DANGER: bulk status change. The CHECK constraint rejects a bare
--     status = 'Closed'; a "valid" pair can still corrupt 17 rows silently.
-- UPDATE defects SET status = 'Closed', closed_at = NOW();

-- =====================================================================
-- END OF SHOWCASE
-- Verified statements: Part A (read-only), Part B (rolled back), Part C
-- (expected failures). Part D was not executed by design.
-- =====================================================================
