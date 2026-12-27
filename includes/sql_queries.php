<?php
declare(strict_types=1);

/**
 * Curated, READ-ONLY query library (fixed strings in code; users cannot supply SQL).
 * 'verify' is an independent query; 'cmp' tells the page how to reconcile it:
 *   rows        => verify returns one value that must equal the number of result rows
 *   sum:<col>   => verify returns one value that must equal SUM(<col>) of the result
 *   show        => just display the verification result
 *
 * The set mirrors the SQL EasyLab course: one live example (or a sandbox/static
 * equivalent) for every lesson category, so no SQL topic is missing in BugTrail.
 */
function sql_library(): array
{
    return [
        /* ---------------------------------------------------- basics & filtering */
        ['topic' => 'SELECT / WHERE / IN / ORDER BY', 'title' => 'Early-stage work, most urgent first',
         'explain' => 'IN filters on a list of statuses. Priority is an ENUM, so ORDER BY priority DESC sorts by declaration order (Urgent first).',
         'sql' => "SELECT defect_key, title, status, severity, priority\nFROM defects\nWHERE status IN ('New', 'Triaged', 'In Progress')\nORDER BY priority DESC, created_at ASC",
         'verify' => "SELECT COUNT(*) FROM defects WHERE status = 'New' OR status = 'Triaged' OR status = 'In Progress'", 'cmp' => 'rows'],

        ['topic' => 'DISTINCT', 'title' => 'Every severity/priority combination actually in use',
         'explain' => 'DISTINCT removes duplicate rows from the result, so each severity/priority pair appears once even though many defects share it.',
         'sql' => "SELECT DISTINCT severity, priority\nFROM defects\nORDER BY severity DESC, priority DESC",
         'verify' => "SELECT COUNT(*) FROM (SELECT DISTINCT severity, priority FROM defects) t", 'cmp' => 'rows'],

        ['topic' => 'LIKE', 'title' => 'Title search',
         'explain' => 'Pattern matching with % wildcards (the defect list search box uses the same idea, with escaped input and a prepared statement).',
         'sql' => "SELECT defect_key, title, status\nFROM defects\nWHERE title LIKE '%login%' OR title LIKE '%logout%'\nORDER BY defect_key",
         'verify' => "SELECT COUNT(*) FROM defects WHERE title REGEXP 'login|logout'", 'cmp' => 'rows'],

        ['topic' => 'REGEXP', 'title' => 'Regular-expression match',
         'explain' => 'REGEXP matches a pattern anywhere in the value (alternation with |). Unlike LIKE it needs no leading and trailing % wildcards. The verification rewrites the same idea with three LIKE patterns.',
         'sql' => "SELECT defect_key, title\nFROM defects\nWHERE title REGEXP 'login|password|export'\nORDER BY defect_key",
         'verify' => "SELECT COUNT(*) FROM defects WHERE title LIKE '%login%' OR title LIKE '%password%' OR title LIKE '%export%'", 'cmp' => 'rows'],

        ['topic' => 'BETWEEN', 'title' => 'Defects reported in the last 14 days',
         'explain' => 'BETWEEN is inclusive on both ends.',
         'sql' => "SELECT defect_key, title, created_at\nFROM defects\nWHERE created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND NOW()\nORDER BY created_at DESC",
         'verify' => "SELECT COUNT(*) FROM defects WHERE created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) AND created_at <= NOW()", 'cmp' => 'rows'],

        ['topic' => 'IS NULL', 'title' => 'Unassigned open defects / defects with no release',
         'explain' => 'NULL is never equal to anything, so use IS NULL, not = NULL.',
         'sql' => "SELECT defect_key, title, status,\n       assignee_id IS NULL AS unassigned,\n       target_release_id IS NULL AS no_release\nFROM defects\nWHERE (assignee_id IS NULL OR target_release_id IS NULL)\n  AND status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')\nORDER BY defect_key",
         'verify' => "SELECT COUNT(*) FROM defects WHERE NOT (assignee_id IS NOT NULL AND target_release_id IS NOT NULL) AND status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')", 'cmp' => 'rows'],

        ['topic' => 'IS NOT NULL', 'title' => 'Resolved defects that really have a close timestamp',
         'explain' => 'IS NOT NULL is the exact opposite test: only rows where closed_at was filled in. The CHECK constraint on defects keeps this in sync with the resolved statuses.',
         'sql' => "SELECT defect_key, status, DATE(closed_at) AS closed_on\nFROM defects\nWHERE closed_at IS NOT NULL\nORDER BY closed_at DESC",
         'verify' => 'SELECT COUNT(*) FROM defects WHERE closed_at IS NOT NULL', 'cmp' => 'rows'],

        ['topic' => 'ORDER BY / LIMIT', 'title' => 'Latest five test runs',
         'explain' => 'Sort newest first and keep only five rows.',
         'sql' => "SELECT tr.test_run_id, tc.title, tr.result, tr.build_reference, tr.executed_at\nFROM test_runs tr\nJOIN test_cases tc ON tc.test_case_id = tr.test_case_id\nORDER BY tr.executed_at DESC\nLIMIT 5",
         'verify' => 'SELECT LEAST(5, COUNT(*)) FROM test_runs', 'cmp' => 'rows'],

        ['topic' => 'LIMIT / OFFSET', 'title' => 'Page two of the defect list',
         'explain' => 'LIMIT n OFFSET m skips m rows and returns the next n: the same mechanism the application\'s pager uses. The verification returns the expected row count for page two.',
         'sql' => "SELECT defect_key, title, status\nFROM defects\nORDER BY defect_id\nLIMIT 5 OFFSET 5",
         'verify' => 'SELECT LEAST(5, GREATEST(0, COUNT(*) - 5)) FROM defects', 'cmp' => 'rows'],

        /* ---------------------------------------------------------------- joins */
        ['topic' => 'JOINs', 'title' => 'Defect with project, reporter and assignee',
         'explain' => 'INNER JOINs for mandatory parents, LEFT JOIN for the optional assignee so unassigned defects are kept.',
         'sql' => "SELECT d.defect_key, d.title, p.name AS project_name,\n       reporter.display_name AS reporter,\n       assignee.display_name AS assignee\nFROM defects d\nJOIN projects p ON p.project_id = d.project_id\nJOIN users reporter ON reporter.user_id = d.reporter_id\nLEFT JOIN users assignee ON assignee.user_id = d.assignee_id\nORDER BY d.defect_id",
         'verify' => 'SELECT COUNT(*) FROM defects', 'cmp' => 'rows'],

        ['topic' => 'RIGHT JOIN', 'title' => 'Every project, even those with no defects',
         'explain' => 'RIGHT JOIN keeps every row from the right-hand table (projects). Legacy Tools has no defects, so it appears with a count of 0 while an INNER JOIN would drop it.',
         'sql' => "SELECT p.project_key, COUNT(d.defect_id) AS defect_count\nFROM defects d\nRIGHT JOIN projects p ON p.project_id = d.project_id\nGROUP BY p.project_id, p.project_key\nORDER BY p.project_key",
         'verify' => 'SELECT COUNT(*) FROM projects', 'cmp' => 'rows'],

        ['topic' => 'FULL OUTER JOIN (emulated)', 'title' => 'Projects with defects or test cases — from both sides',
         'explain' => 'MySQL/MariaDB have no FULL OUTER JOIN keyword. LEFT JOIN UNION RIGHT JOIN keeps unmatched rows from both tables; the UNION removes the duplicated matching rows.',
         'sql' => "SELECT COALESCE(d.project_id, tc.project_id) AS project_id, d.defect_count, tc.test_case_count\nFROM (SELECT project_id, COUNT(*) AS defect_count FROM defects GROUP BY project_id) d\nLEFT JOIN (SELECT project_id, COUNT(*) AS test_case_count FROM test_cases GROUP BY project_id) tc\n       ON tc.project_id = d.project_id\nUNION\nSELECT COALESCE(d.project_id, tc.project_id), d.defect_count, tc.test_case_count\nFROM (SELECT project_id, COUNT(*) AS defect_count FROM defects GROUP BY project_id) d\nRIGHT JOIN (SELECT project_id, COUNT(*) AS test_case_count FROM test_cases GROUP BY project_id) tc\n       ON tc.project_id = d.project_id\nORDER BY project_id",
         'verify' => 'SELECT COUNT(*) FROM (SELECT project_id FROM defects UNION SELECT project_id FROM test_cases) t', 'cmp' => 'rows'],

        ['topic' => 'NATURAL JOIN / USING', 'title' => 'Project members joined on their shared column name',
         'explain' => 'NATURAL JOIN joins on every column with the same name (project_id here). USING (project_id) is the explicit, safer spelling: it never picks up an accidental extra common column.',
         'sql' => "SELECT project_id, user_id, project_role, project_key, name\nFROM project_members\nNATURAL JOIN projects\nORDER BY project_id, user_id",
         'verify' => 'SELECT COUNT(*) FROM project_members', 'cmp' => 'rows'],

        ['topic' => 'JOIN + GROUP BY', 'title' => 'QA failures per defect',
         'explain' => 'Joins defects to their failed test runs and counts them.',
         'sql' => "SELECT d.defect_key, d.title, COUNT(tr.test_run_id) AS failed_runs\nFROM defects d\nJOIN test_runs tr ON tr.defect_id = d.defect_id\nWHERE tr.result = 'Fail'\nGROUP BY d.defect_id, d.defect_key, d.title\nORDER BY failed_runs DESC",
         'verify' => "SELECT COUNT(*) FROM test_runs WHERE result = 'Fail' AND defect_id IS NOT NULL", 'cmp' => 'sum:failed_runs'],

        ['topic' => 'JOINs (release readiness)', 'title' => 'Unresolved High/Critical defects in open releases',
         'explain' => 'The release-readiness blockers list, written as a plain JOIN. The count must match the view\'s total for Planned and In QA releases.',
         'sql' => "SELECT r.version, d.defect_key, d.title, d.severity, d.status\nFROM releases r\nJOIN defects d ON d.target_release_id = r.release_id\nWHERE r.status IN ('Planned', 'In QA')\n  AND d.severity IN ('High', 'Critical')\n  AND d.status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix')\nORDER BY r.version, d.severity DESC",
         'verify' => "SELECT COALESCE(SUM(unresolved_high_critical), 0) FROM v_release_readiness WHERE status IN ('Planned', 'In QA')", 'cmp' => 'rows'],

        /* ----------------------------------------------------------- aggregates */
        ['topic' => 'Aggregates / GROUP BY', 'title' => 'Defect counts by status',
         'explain' => 'COUNT(*) with GROUP BY. The counts must add up to the total number of defects.',
         'sql' => "SELECT status, COUNT(*) AS defect_count\nFROM defects\nGROUP BY status\nORDER BY defect_count DESC, status",
         'verify' => 'SELECT COUNT(*) FROM defects', 'cmp' => 'sum:defect_count'],

        ['topic' => 'SUM / MIN / MAX', 'title' => 'Per-project totals and reporting window',
         'explain' => 'SUM, MIN and MAX in one grouped query. LEFT JOIN keeps projects without defects; COALESCE turns their NULL sum into 0.',
         'sql' => "SELECT p.project_key, COUNT(d.defect_id) AS total_defects,\n       COALESCE(SUM(d.status = 'Closed'), 0) AS closed_defects,\n       MIN(d.created_at) AS first_report,\n       MAX(d.created_at) AS latest_report\nFROM projects p\nLEFT JOIN defects d ON d.project_id = p.project_id\nGROUP BY p.project_id, p.project_key\nORDER BY p.project_key",
         'verify' => 'SELECT COUNT(*) FROM projects', 'cmp' => 'rows'],

        ['topic' => 'Numeric functions', 'title' => 'ROUND / CEIL / FLOOR / ABS on grouped counts',
         'explain' => 'Numeric functions transform a computed value without changing which rows are grouped. ROUND keeps decimals, CEIL/FLOOR round in opposite directions, ABS gives a distance.',
         'sql' => "SELECT p.project_key, COUNT(d.defect_id) AS defects,\n       ROUND(COUNT(d.defect_id) / 3, 2) AS rounded,\n       CEIL(COUNT(d.defect_id) / 3) AS ceiled,\n       FLOOR(COUNT(d.defect_id) / 3) AS floored,\n       ABS(COUNT(d.defect_id) - 5) AS abs_gap_from_five\nFROM projects p\nLEFT JOIN defects d ON d.project_id = p.project_id\nGROUP BY p.project_id, p.project_key\nORDER BY p.project_key",
         'verify' => 'SELECT COUNT(*) FROM projects', 'cmp' => 'rows'],

        ['topic' => 'HAVING', 'title' => 'Components with at least five defects',
         'explain' => 'WHERE filters rows before grouping; HAVING filters the groups afterwards.',
         'sql' => "SELECT c.name, COUNT(d.defect_id) AS defect_count\nFROM components c\nJOIN defects d ON d.component_id = c.component_id\nGROUP BY c.component_id, c.name\nHAVING COUNT(d.defect_id) >= 5",
         'verify' => "SELECT COUNT(*) FROM (SELECT component_id FROM defects WHERE component_id IS NOT NULL GROUP BY component_id HAVING COUNT(*) >= 5) t", 'cmp' => 'rows'],

        ['topic' => 'Aggregates', 'title' => 'Average days from report to close, per project',
         'explain' => 'AVG over TIMESTAMPDIFF; only defects that have a closed_at value contribute.',
         'sql' => "SELECT p.project_key, COUNT(*) AS closed_defects,\n       ROUND(AVG(TIMESTAMPDIFF(HOUR, d.created_at, d.closed_at)) / 24, 1) AS avg_days_to_close\nFROM defects d\nJOIN projects p ON p.project_id = d.project_id\nWHERE d.status = 'Closed'\nGROUP BY p.project_id, p.project_key",
         'verify' => "SELECT COUNT(*) FROM defects WHERE status = 'Closed'", 'cmp' => 'sum:closed_defects'],

        /* ------------------------------------------------------------ subqueries */
        ['topic' => 'Subqueries', 'title' => 'Open defects older than the average open defect',
         'explain' => 'A scalar subquery computes the average age once; the outer query compares each defect with it.',
         'sql' => "SELECT defect_key, title, status, created_at\nFROM defects\nWHERE closed_at IS NULL\n  AND TIMESTAMPDIFF(DAY, created_at, NOW()) > (\n        SELECT AVG(TIMESTAMPDIFF(DAY, created_at, NOW()))\n        FROM defects WHERE closed_at IS NULL)\nORDER BY created_at",
         'verify' => "SELECT ROUND(AVG(TIMESTAMPDIFF(DAY, created_at, NOW())), 2) AS average_open_age_days FROM defects WHERE closed_at IS NULL", 'cmp' => 'show'],

        ['topic' => 'Subqueries (EXISTS)', 'title' => 'Projects that have at least one critical defect',
         'explain' => 'EXISTS stops at the first matching row, so it answers "is there any?" without counting. The verification counts the distinct projects independently.',
         'sql' => "SELECT p.project_key, p.name\nFROM projects p\nWHERE EXISTS (\n  SELECT 1 FROM defects d\n  WHERE d.project_id = p.project_id AND d.severity = 'Critical'\n)\nORDER BY p.project_key",
         'verify' => "SELECT COUNT(DISTINCT project_id) FROM defects WHERE severity = 'Critical'", 'cmp' => 'rows'],

        ['topic' => 'Subqueries (NOT EXISTS)', 'title' => 'Projects with no defects',
         'explain' => 'Correlated NOT EXISTS subquery. Seed data keeps the "Legacy Tools" project defect-free on purpose.',
         'sql' => "SELECT p.project_id, p.project_key, p.name\nFROM projects p\nWHERE NOT EXISTS (\n  SELECT 1 FROM defects d WHERE d.project_id = p.project_id\n)",
         'verify' => "SELECT COUNT(*) FROM projects p LEFT JOIN defects d ON d.project_id = p.project_id WHERE d.defect_id IS NULL", 'cmp' => 'rows'],

        ['topic' => 'Subqueries (IN)', 'title' => 'Releases with unresolved critical defects',
         'explain' => 'IN with a subquery returns releases that appear in the set of releases targeted by unresolved Critical defects.',
         'sql' => "SELECT r.release_id, r.version, r.status\nFROM releases r\nWHERE r.release_id IN (\n  SELECT d.target_release_id FROM defects d\n  WHERE d.severity = 'Critical'\n    AND d.target_release_id IS NOT NULL\n    AND d.status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix'))",
         'verify' => "SELECT COUNT(DISTINCT target_release_id) FROM defects WHERE severity = 'Critical' AND target_release_id IS NOT NULL AND status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix')", 'cmp' => 'rows'],

        ['topic' => 'Derived table (FROM subquery)', 'title' => 'Per-project counts computed first, then joined',
         'explain' => 'The subquery in FROM runs first and behaves like a temporary table; the outer query joins its aggregates back to projects.',
         'sql' => "SELECT p.project_key, x.defect_count, x.last_report\nFROM (SELECT project_id, COUNT(*) AS defect_count, MAX(created_at) AS last_report\n      FROM defects\n      GROUP BY project_id) x\nJOIN projects p ON p.project_id = x.project_id\nORDER BY x.defect_count DESC",
         'verify' => 'SELECT COUNT(DISTINCT project_id) FROM defects', 'cmp' => 'rows'],

        /* --------------------------------------------------------- set operators */
        ['topic' => 'UNION', 'title' => 'Combined work queue: open work and reopened defects',
         'explain' => 'UNION removes duplicate rows; a defect that is both open and reopened appears once.',
         'sql' => "SELECT defect_key, title, status, 'open' AS queue FROM defects\nWHERE status IN ('New','Triaged','Assigned','In Progress','Ready for QA')\nUNION\nSELECT defect_key, title, status, 'reopened' FROM defects\nWHERE status = 'Reopened'\nORDER BY defect_key",
         'verify' => "SELECT COUNT(*) FROM defects WHERE status IN ('New','Triaged','Assigned','In Progress','Ready for QA','Reopened')", 'cmp' => 'rows'],

        ['topic' => 'UNION ALL', 'title' => 'Activity feed: history events plus comments, duplicates kept',
         'explain' => 'UNION ALL keeps every row, including duplicates. That is what an activity feed needs: two comments at the same second must both appear. The verification adds the two table counts.',
         'sql' => "SELECT 'history' AS source, h.created_at AS happened_at,\n       CONCAT(h.event_type, COALESCE(CONCAT(' -> ', h.new_value), '')) AS detail\nFROM defect_history h\nUNION ALL\nSELECT 'comment', c.created_at, LEFT(c.body, 48)\nFROM comments c\nORDER BY happened_at DESC",
         'verify' => 'SELECT (SELECT COUNT(*) FROM defect_history) + (SELECT COUNT(*) FROM comments)', 'cmp' => 'rows'],

        ['topic' => 'INTERSECT', 'title' => 'People who both report and are assigned defects',
         'explain' => 'INTERSECT returns rows present in BOTH result sets (and removes duplicates). It exists in MariaDB 10.3+; on older MySQL the same result is an INNER JOIN of the two distinct sets.',
         'sql' => "SELECT reporter_id AS user_id FROM defects\nINTERSECT\nSELECT assignee_id FROM defects WHERE assignee_id IS NOT NULL",
         'verify' => "SELECT COUNT(*) FROM\n (SELECT DISTINCT reporter_id FROM defects) r\n JOIN (SELECT DISTINCT assignee_id FROM defects WHERE assignee_id IS NOT NULL) a\n   ON a.assignee_id = r.reporter_id", 'cmp' => 'rows'],

        ['topic' => 'EXCEPT', 'title' => 'Developers/QA who have never been assigned a defect',
         'explain' => 'EXCEPT returns rows from the first set that do NOT appear in the second. The verification expresses the same rule as NOT EXISTS.',
         'sql' => "SELECT user_id FROM users WHERE role IN ('Developer','QA Tester')\nEXCEPT\nSELECT assignee_id FROM defects WHERE assignee_id IS NOT NULL",
         'verify' => "SELECT COUNT(*) FROM users u\nWHERE u.role IN ('Developer','QA Tester')\n  AND NOT EXISTS (SELECT 1 FROM defects d WHERE d.assignee_id = u.user_id)", 'cmp' => 'rows'],

        /* ---------------------------------------------------------------- views */
        ['topic' => 'Views', 'title' => 'Query the v_open_defects view',
         'explain' => 'The view hides the “open means not Closed / Duplicate / Not Reproducible / Won\'t Fix” rule so every report uses one definition.',
         'sql' => "SELECT * FROM v_open_defects\nORDER BY priority DESC, created_at ASC",
         'verify' => "SELECT COUNT(*) FROM defects WHERE status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')", 'cmp' => 'rows'],

        ['topic' => 'Views', 'title' => 'v_release_readiness',
         'explain' => 'A view built from correlated subqueries: one row per release with its blockers, failed QA runs and escaped defects.',
         'sql' => "SELECT release_id, project_key, version, status, targeted_defects,\n       unresolved_high_critical, failed_qa_runs, escaped_defects\nFROM v_release_readiness\nORDER BY project_key, version",
         'verify' => 'SELECT COUNT(*) FROM releases', 'cmp' => 'rows'],

        ['topic' => 'Views', 'title' => 'v_qa_failure_summary and v_defect_summary_by_project',
         'explain' => 'Two more views: QA failures per defect, and a one-row-per-project health summary.',
         'sql' => "SELECT * FROM v_defect_summary_by_project ORDER BY project_key",
         'verify' => 'SELECT COUNT(*) FROM defects', 'cmp' => 'sum:total_defects'],

        ['topic' => 'SHOW CREATE VIEW', 'title' => 'Read the stored definition of a view',
         'explain' => 'SHOW CREATE VIEW prints the exact SELECT the database stores, including the ALGORITHM and DEFINER. This is how a team reviews what a view really does. (For a copy-ready CREATE / ALTER / DROP example, see the DDL section below.)',
         'sql' => 'SHOW CREATE VIEW v_open_defects',
         'verify' => "SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE() AND table_name = 'v_open_defects'", 'cmp' => 'rows'],

        /* ------------------------------------------------------ expression tools */
        ['topic' => 'CASE', 'title' => 'Risk band computed with CASE',
         'explain' => 'CASE is SQL\'s if/else. The first matching branch wins; the resolved statuses are checked before severity so a closed Critical defect is not called "Critical open".',
         'sql' => "SELECT defect_key, severity, status,\n       CASE WHEN status IN ('Closed','Duplicate','Not Reproducible','Won''t Fix') THEN 'Resolved'\n            WHEN severity = 'Critical' THEN 'Critical open'\n            WHEN severity = 'High' THEN 'High open'\n            ELSE 'Normal open' END AS risk_band\nFROM defects\nORDER BY defect_key",
         'verify' => 'SELECT COUNT(*) FROM defects', 'cmp' => 'rows'],

        ['topic' => 'String functions', 'title' => 'UPPER / LOWER / LENGTH / CONCAT / LEFT / SUBSTRING',
         'explain' => 'String functions reshape output without changing stored data. CONCAT with UPPER(LEFT(...)) and LOWER(SUBSTRING(...)) builds a tidy name from the display name.',
         'sql' => "SELECT user_id, UPPER(display_name) AS name_upper, LOWER(email) AS email_lower,\n       LENGTH(email) AS email_length,\n       CONCAT(UPPER(LEFT(display_name, 1)), LOWER(SUBSTRING(display_name, 2))) AS tidy_name\nFROM users\nORDER BY user_id",
         'verify' => 'SELECT COUNT(*) FROM users', 'cmp' => 'rows'],

        ['topic' => 'Date/time functions', 'title' => 'DATE_FORMAT / DATEDIFF / DATE_ADD INTERVAL',
         'explain' => 'Date functions format and calculate with DATETIME values. DATE_ADD(created_at, INTERVAL 7 DAY) shows a review deadline without storing it.',
         'sql' => "SELECT defect_key, DATE_FORMAT(created_at, '%Y-%m-%d') AS created_date,\n       DATEDIFF(NOW(), created_at) AS age_days,\n       DATE_ADD(created_at, INTERVAL 7 DAY) AS review_due\nFROM defects\nORDER BY created_at DESC\nLIMIT 8",
         'verify' => 'SELECT LEAST(8, COUNT(*)) FROM defects', 'cmp' => 'rows'],

        ['topic' => 'COALESCE / IFNULL', 'title' => 'Readable labels for missing values',
         'explain' => 'COALESCE returns its first non-NULL argument; IFNULL is the two-argument shorthand. Both turn NULL into text a person can read.',
         'sql' => "SELECT d.defect_key, d.title,\n       COALESCE(a.display_name, 'Unassigned') AS assignee,\n       IFNULL(c.name, 'No component') AS component\nFROM defects d\nLEFT JOIN users a ON a.user_id = d.assignee_id\nLEFT JOIN components c ON c.component_id = d.component_id\nORDER BY d.defect_id\nLIMIT 10",
         'verify' => 'SELECT LEAST(10, COUNT(*)) FROM defects', 'cmp' => 'rows'],

        /* --------------------------------------------------- audit, plan, meta */
        ['topic' => 'Audit trail (JOIN)', 'title' => 'Full history of a reopened defect (BT-000002)',
         'explain' => 'History is append-only, so the earlier Closed event is still there next to the Reopened event.',
         'sql' => "SELECT h.created_at, h.event_type, h.old_value, h.new_value, a.display_name AS actor, h.note\nFROM defect_history h\nJOIN defects d ON d.defect_id = h.defect_id\nJOIN users a ON a.user_id = h.actor_id\nWHERE d.defect_key = 'BT-000002'\nORDER BY h.created_at, h.history_id",
         'verify' => "SELECT COUNT(*) FROM defect_history h JOIN defects d ON d.defect_id = h.defect_id WHERE d.defect_key = 'BT-000002'", 'cmp' => 'rows'],

        ['topic' => 'Indexes / EXPLAIN', 'title' => 'Query plan for a filtered list',
          'explain' => "EXPLAIN shows how the optimizer plans this query. The composite index idx_defects_filter (project_id, status, priority, created_at) supports a LEFTMOST-PREFIX match: equality on project_id and status walks the first two columns of the index. created_at sits after priority, so ORDER BY created_at DESC usually needs a separate sort (filesort) — reorder the query or the index if that matters.\n\nRead the key/possible_keys columns, but do not promise a specific plan: the optimizer weighs table size, data distribution, statistics and the exact query shape (MariaDB version included) and may choose a full table scan instead when an index would touch most rows. Run EXPLAIN in your own database to see the real plan.",
          'sql' => "EXPLAIN SELECT defect_key, title\nFROM defects\nWHERE project_id = 1 AND status = 'In Progress'\nORDER BY created_at DESC",
         'verify' => "SELECT index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index) AS columns_in_index\nFROM information_schema.statistics\nWHERE table_schema = DATABASE() AND table_name = 'defects'\nGROUP BY index_name ORDER BY index_name", 'cmp' => 'show'],

        ['topic' => 'SHOW FULL TABLES', 'title' => 'List tables and views in the current database',
         'explain' => 'SHOW FULL TABLES adds a Table_type column so views (VIEW) are distinguishable from base tables (BASE TABLE). The verification counts the same objects in information_schema.',
         'sql' => 'SHOW FULL TABLES',
         'verify' => 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()', 'cmp' => 'rows'],

        ['topic' => 'DESCRIBE', 'title' => 'Column definitions of defects',
         'explain' => 'DESCRIBE (same as SHOW COLUMNS) lists each column with its type, NULL rule, key, default and extra attributes — the fastest way to see a table\'s structure.',
         'sql' => 'DESCRIBE defects',
         'verify' => "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'defects'", 'cmp' => 'rows'],

        ['topic' => 'SHOW TRIGGERS', 'title' => 'Triggers that protect the audit trail',
         'explain' => 'The two triggers make defect_history append-only: any UPDATE or DELETE is rejected inside the database itself. The live transaction demo below proves both rejections.',
         'sql' => 'SHOW TRIGGERS',
         'verify' => 'SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()', 'cmp' => 'rows'],

        ['topic' => 'Dashboard reconciliation', 'title' => 'Dashboard totals straight from COUNT queries',
         'explain' => 'The dashboard tiles must equal these direct counts (when signed in as a manager of all projects).',
         'sql' => "SELECT\n (SELECT COUNT(*) FROM defects WHERE status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')) AS open_defects,\n (SELECT COUNT(*) FROM defects WHERE severity='Critical' AND status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')) AS critical_open,\n (SELECT COUNT(*) FROM defects WHERE status='Ready for QA') AS ready_for_qa,\n (SELECT COUNT(*) FROM test_runs WHERE result='Fail') AS failed_qa_runs,\n (SELECT COUNT(*) FROM defects WHERE reopen_count > 0) AS reopened,\n (SELECT COUNT(*) FROM defects WHERE is_escaped = 1) AS `escaped`",
         'verify' => 'SELECT COUNT(*) FROM v_open_defects', 'cmp' => 'show'],
    ];
}

/**
 * Course coverage map: every SQL EasyLab lesson category and where BugTrail
 * demonstrates it (live query card, live sandbox, copy-ready DDL, or schema).
 * Rendered as a table on sql_library.php so a reviewer can check at a glance
 * that no topic from the course is missing.
 */
function sql_topic_coverage(): array
{
    return [
        ['Database Basics', 'SELECT, column aliases AS', 'Live SELECT cards'],
        ['Database Basics', 'CREATE DATABASE / USE / DROP DATABASE', 'Copy-ready DDL'],
        ['Table Creation and Structure', 'CREATE TABLE / data types / DESCRIBE / DROP TABLE', 'Live DESCRIBE · sandbox CREATE+DROP · copy-ready DDL'],
        ['INSERT, UPDATE, DELETE', 'Single-row and multi-row INSERT, UPDATE, DELETE', 'Live sandbox (temporary table) · copy-ready DML'],
        ['SELECT and Filtering', 'WHERE, LIKE, IN, BETWEEN, IS NULL, IS NOT NULL, DISTINCT, REGEXP', 'Live query cards'],
        ['Sorting and Limiting', 'ORDER BY, LIMIT, LIMIT … OFFSET', 'Live query cards'],
        ['Aggregate Functions', 'COUNT, SUM, AVG, MIN, MAX', 'Live query cards'],
        ['GROUP BY and HAVING', 'Grouped aggregates, HAVING on the group', 'Live query cards'],
        ['JOIN Operations', 'INNER, LEFT, RIGHT, multi-table, FULL OUTER emulation, NATURAL JOIN / USING', 'Live query cards'],
        ['Subqueries', 'Scalar in WHERE, IN, derived table in FROM, EXISTS / NOT EXISTS', 'Live query cards'],
        ['Set Operations', 'UNION, UNION ALL, INTERSECT, EXCEPT', 'Live query cards'],
        ['Constraints and Referential Integrity', 'PK, FK, UNIQUE, NOT NULL, CHECK, ENUM, composite FK', 'Schema + live transaction demo (rejections)'],
        ['ALTER TABLE', 'ADD COLUMN, MODIFY COLUMN, CHANGE COLUMN (rename), DROP COLUMN', 'Live sandbox (temporary table) · copy-ready DDL'],
        ['Views', 'Query views, SHOW CREATE VIEW, CREATE / ALTER / DROP, updatable view', 'Live views and SHOW CREATE VIEW · copy-ready DDL'],
        ['Triggers', 'SHOW TRIGGERS, immutable-history triggers, CREATE / DROP TRIGGER', 'Live SHOW TRIGGERS + rejection demo · copy-ready DDL'],
        ['Transactions', 'START TRANSACTION, COMMIT, ROLLBACK, SAVEPOINT, implicit commit on DDL', 'Live rollback demo · copy-ready DDL'],
        ['Indexes', 'CREATE INDEX, DROP INDEX, SHOW INDEX, EXPLAIN', 'Live EXPLAIN · sandbox CREATE INDEX · copy-ready DDL'],
        ['Authorization and Privileges', 'GRANT, REVOKE, roles, least-privilege accounts', 'Live CURRENT_USER / SHOW GRANTS · copy-ready DDL'],
        ['Other Topics', 'CASE, string functions, numeric functions, date/time, COALESCE / IFNULL', 'Live query cards'],
    ];
}

/** Static, copy-ready DDL / DML / transaction / authorization examples (shown, not executed). */
function sql_static_examples(): array
{
    return [
        ['CREATE DATABASE / USE / DROP DATABASE',
         "CREATE DATABASE IF NOT EXISTS bugtrail CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\nUSE bugtrail;\n-- DROP DATABASE bugtrail;   -- destructive: never run against the demo database\n-- database/schema.sql is the authoritative, complete script for every table below."],

        ['CREATE TABLE — data types and every constraint',
         "CREATE TABLE example_items (\n  item_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,\n  project_id INT UNSIGNED NOT NULL,\n  item_key   VARCHAR(12)  NOT NULL,\n  label      VARCHAR(80)  NOT NULL,\n  qty        INT          NOT NULL DEFAULT 0,\n  price      DECIMAL(10,2) NULL,\n  status     ENUM('Draft','Active','Retired') NOT NULL DEFAULT 'Draft',\n  notes      TEXT         NULL,\n  payload    BLOB         NULL,          -- BLOB for binary; TEXT covers CLOB-sized text\n  created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,\n  PRIMARY KEY (item_id),\n  UNIQUE KEY uq_example_items_key (item_key),\n  CONSTRAINT fk_example_items_project FOREIGN KEY (project_id) REFERENCES projects(project_id),\n  CONSTRAINT chk_example_items_qty CHECK (qty >= 0)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"],

        ['INSERT — one row and many rows',
         "INSERT INTO components (project_id, name) VALUES (1, 'Search');\nINSERT INTO components (project_id, name) VALUES\n  (1, 'Filters'), (1, 'Exports'), (2, 'Checkout');\nSELECT * FROM components WHERE project_id IN (1, 2) ORDER BY component_id;   -- verify"],

        ['UPDATE / DELETE (with before / after check)',
         "SELECT defect_key, priority FROM defects WHERE defect_key = 'BT-000004';\nUPDATE defects SET priority = 'High' WHERE defect_key = 'BT-000004';\nSELECT defect_key, priority FROM defects WHERE defect_key = 'BT-000004';\n\nINSERT INTO components (project_id, name) VALUES (1, 'TEMP-FIXTURE');\nDELETE FROM components WHERE project_id = 1 AND name = 'TEMP-FIXTURE';\n-- Operational defects are never hard-deleted: they move to Duplicate / Not Reproducible / Won't Fix\n-- so history stays intact. defect_history rejects DELETE and UPDATE through triggers."],

        ['ALTER TABLE — ADD / MODIFY / CHANGE (rename) / DROP',
         "ALTER TABLE example_items ADD COLUMN owner_id INT UNSIGNED NULL AFTER label;\nALTER TABLE example_items MODIFY COLUMN label VARCHAR(120) NOT NULL;\nALTER TABLE example_items CHANGE COLUMN owner_id maintainer_id INT UNSIGNED NULL;   -- rename on MariaDB 10.4\n-- MariaDB 10.5.2+ / MySQL 8.0 also accept: ALTER TABLE example_items RENAME COLUMN owner_id TO maintainer_id;\nALTER TABLE example_items ADD INDEX idx_example_items_status (status);\nALTER TABLE example_items DROP COLUMN maintainer_id;\n-- Every ALTER on InnoDB commits implicitly, so it cannot be rolled back."],

        ['RENAME / TRUNCATE / DROP TABLE',
         "RENAME TABLE example_items TO example_items_old;\nTRUNCATE TABLE example_items_old;   -- deletes all rows, keeps the structure\nDROP TABLE example_items_old;       -- destructive: removes structure and data"],

        ['CREATE INDEX / SHOW INDEX / DROP INDEX',
         "CREATE INDEX idx_example_items_label ON example_items (label);\nCREATE UNIQUE INDEX uq_example_items_key ON example_items (item_key);\nSHOW INDEX FROM example_items;\nDROP INDEX idx_example_items_label ON example_items;   -- also: ALTER TABLE example_items DROP INDEX name"],

        ['Views — CREATE / OR REPLACE / ALTER / updatable / DROP',
         "CREATE VIEW v_active_items AS\nSELECT item_id, project_id, item_key, label\nFROM example_items WHERE status = 'Active';\n\nCREATE OR REPLACE VIEW v_active_items AS\nSELECT item_id, project_id, item_key, label, qty\nFROM example_items WHERE status = 'Active';\n\nALTER VIEW v_active_items AS\nSELECT item_id, project_id, item_key, label FROM example_items;\n\n-- A view over ONE base table with no aggregates/DISTINCT/GROUP BY is updatable:\nUPDATE v_active_items SET label = 'Renamed through the view' WHERE item_id = 1;\n\nDROP VIEW IF EXISTS v_active_items;"],

        ['Triggers — CREATE / SHOW / DROP',
         "DELIMITER $$\nCREATE TRIGGER trg_example_items_touch BEFORE UPDATE ON example_items\nFOR EACH ROW\nBEGIN\n  SET NEW.created_at = CURRENT_TIMESTAMP;   -- example action\nEND$$\nDELIMITER ;\n\nSHOW TRIGGERS;\nDROP TRIGGER IF EXISTS trg_example_items_touch;\n\n-- BugTrail's real triggers (schema.sql) reject UPDATE and DELETE on defect_history.\n-- DELIMITER is a client directive; SQL-library statements are sent one at a time."],

        ['Transactions — COMMIT / ROLLBACK / SAVEPOINT',
         "START TRANSACTION;\nINSERT INTO projects (project_key, name, created_by) VALUES ('ZZ', 'Scratch', 2);\nSAVEPOINT after_project;\nINSERT INTO components (project_id, name) VALUES (LAST_INSERT_ID(), 'Scratch component');\nROLLBACK TO SAVEPOINT after_project;   -- undo only the component insert\nCOMMIT;                                 -- keep the project insert\nUPDATE projects SET name = 'Scratch 2' WHERE project_key = 'ZZ';\nROLLBACK;                               -- undo the rename\n-- DDL (CREATE/ALTER/DROP) causes an implicit commit in MySQL/MariaDB and cannot be rolled back."],

        ['Authorization — GRANT / REVOKE / roles',
         "-- run as an administrator, see database/grants_demo.sql\nCREATE USER 'bt_report'@'localhost' IDENTIFIED BY 'change-me';\nGRANT SELECT ON bugtrail.* TO 'bt_report'@'localhost';\nSHOW GRANTS FOR 'bt_report'@'localhost';\nREVOKE SELECT ON bugtrail.* FROM 'bt_report'@'localhost';\n\nCREATE ROLE 'bt_qa_read';\nGRANT SELECT ON bugtrail.test_cases TO 'bt_qa_read';\nGRANT SELECT ON bugtrail.test_runs  TO 'bt_qa_read';\nGRANT 'bt_qa_read' TO 'bt_report'@'localhost';\n-- Application roles (Reporter, Developer, QA Tester, Project Manager, Administrator)\n-- are enforced in PHP; these MySQL grants are a separate, second layer."],

        ['CHECK constraints and the “assertion” alternative',
         "ALTER TABLE example_items\n  ADD CONSTRAINT chk_example_items_price CHECK (price IS NULL OR price >= 0);\n\n-- MySQL/MariaDB have no CREATE ASSERTION. A multi-row rule is enforced with\n-- a trigger or by checking inside the transaction that writes the rows:\n--   no defect may target a release of a different project\n-- is already guaranteed by the composite FKs in schema.sql."],
    ];
}
