# BugTrail — Teacher’s SQL Explanation Guide

This guide explains the SQL that BugTrail actually runs, in the order it is easiest to
demonstrate. Every query mentioned here was executed against the seeded database on
2026-11-01; the numbers quoted are the measured results. You can show most of them live from
**SQL library** in the app (Administrator account), where each entry displays its SQL, its
result and an independent verification query.

---

## 0. A five-minute demonstration path

1. Sign in as `admin@bugtrail.local` / `Demo@1234`.
2. Open **SQL library**.
3. Show **SELECT / WHERE / IN / ORDER BY** (SL-01) and read the result: 6 rows.
4. Show **JOINs** (SL-02): 17 defects with project, reporter and assignee.
5. Show **GROUP BY** (SL-03): counts that add up to 17.
6. Show **HAVING** (SL-04): one component has at least five defects.
7. Show **Subqueries** (SL-07): “Projects with no defects” returns the intentionally empty
   “Legacy Tools” project.
8. Show **Views** (SL-09): 12 open defects.
9. Press **Run demo (rolls back)** under “Live demo: transaction & constraints”. Seven
   statements are rejected by the database, then everything is rolled back.
10. Open a defect and show its History: the same lifecycle the queries report.

If asked “where is the SQL?”, answer: the teaching queries are fixed strings in
`includes/sql_queries.php`; the application SQL lives in each page and in
`includes/bootstrap.php` / `includes/workflow.php`.

---

## 1. The data model in plain words

| Table | What it stores | Key relationships |
|---|---|---|
| `users` | People and their application role | referenced everywhere as reporter, assignee, actor, tester |
| `projects` | A product area with a short key (`CP`, `PG`, `LT`) | parent of components, releases, defects, memberships |
| `project_members` | Who may access which project | composite key (`project_id`, `user_id`) |
| `components` | Modules inside a project (`Login`, `Grades`, …) | belongs to one project |
| `releases` | Versions of a project | belongs to one project |
| `defects` | The bug records and their lifecycle status | belongs to project, optional component/release/assignee |
| `defect_history` | Append-only audit trail | one row per event, actor recorded |
| `fix_attempts` | What a developer changed | belongs to a defect |
| `test_cases` | Reusable QA checks | belongs to project, optional component |
| `test_runs` | One execution of a test case | links test case, optional defect and fix |
| `comments` | Discussion on a defect | belongs to defect and author |
| `attachments` | Reserved for uploads | currently unused by the UI |

The schema is one file: `database/schema.sql`. Views and triggers are created there too.

Why 12 tables instead of one big table? Because the facts are different: a defect can have
many history events, fixes and comments; a test run refers to a test case; a project has
members. Keeping them separate avoids repeating data and lets foreign keys protect
relationships.

---

## 2. Creating the structure: `CREATE TABLE`, keys and constraints

**What:** `CREATE TABLE` defines columns and the rules the database itself enforces.

**Example from `schema.sql` (defects, simplified):**

```sql
CREATE TABLE defects (
  defect_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  defect_key     VARCHAR(20)  NOT NULL UNIQUE,
  project_id     INT UNSIGNED NOT NULL,
  reporter_id    INT UNSIGNED NOT NULL,
  assignee_id    INT UNSIGNED NULL,
  title          VARCHAR(200) NOT NULL,
  title_norm     VARCHAR(200) NOT NULL,
  status         ENUM('New','Triaged','Assigned','In Progress','Ready for QA',
                      'Verified','Closed','Reopened','Duplicate',
                      'Not Reproducible','Won''t Fix') NOT NULL DEFAULT 'New',
  severity       ENUM('Low','Medium','High','Critical') NOT NULL,
  priority       ENUM('Low','Medium','High','Urgent')   NOT NULL,
  ...
  CONSTRAINT fk_defects_project FOREIGN KEY (project_id) REFERENCES projects(project_id),
  ...
);
```

**Concepts to name:**

- **Primary key** — `defect_id` uniquely identifies a row.
- **AUTO_INCREMENT** — the database assigns the next number.
- **NOT NULL** — required value. A `NULL` title is rejected (the live demo proves it).
- **DEFAULT** — new defects start as `New` unless another status is supplied.
- **UNIQUE** — no two defects share `defect_key`; no two projects share `project_key`.
- **ENUM** — only the listed statuses/severities/priorities are accepted. The live demo’s
  `severity = 'Blocker'` is rejected (`Data truncated for column 'severity'`).
- **CHECK** — a rule across columns. Example: a released release must have `released_at`:
  ```sql
  CONSTRAINT chk_release_released CHECK (status <> 'Released' OR released_at IS NOT NULL)
  ```
  The live demo inserts a `Released` release without a date and the database rejects it.
- **FOREIGN KEY** — the referenced row must exist. A defect with `project_id = 999999` is
  rejected.

**What to say to the teacher:** “The application validates input for good messages, but the
database is the last line of defence. Even a direct SQL client cannot store an invalid
severity or orphan a defect.”

---

## 3. Same-project integrity: composite foreign keys

**Why:** a defect’s `component_id` and `target_release_id` must belong to the *same* project
as the defect. A normal single-column foreign key cannot express that.

**How:** the parent tables have a unique key on `(project_id, id)`, and the child references
both columns:

```sql
ALTER TABLE components ADD UNIQUE KEY uq_components_project (project_id, component_id);
ALTER TABLE defects
  ADD CONSTRAINT fk_defects_component_project
  FOREIGN KEY (project_id, component_id)
  REFERENCES components (project_id, component_id);
```

The DB suite tried to attach a CP component to a PG defect and the database rejected it;
the HTTP suite also confirms the UI refuses the same move. Seven such constraints exist
(defect component/target release/discovered release/reporter/assignee, test-case
component/creator).

**What to say:** “The database enforces cross-project isolation even if application code has
a bug.”

---

## 4. Prepared statements: the security pattern

Every user-supplied value is passed as a bound parameter, never concatenated:

```php
$rows = q_all("SELECT ... FROM defects d WHERE d.project_id IN $in AND d.title LIKE ?", $params);
```

- `?` placeholders are sent separately from the SQL text, so a value like
  `' OR 1=1 --` is treated as text.
- The connection disables emulated prepares (`PDO::ATTR_EMULATE_PREPARES => false`).
- Even the connection enforces strict mode:
  `SET SESSION sql_mode = CONCAT('STRICT_TRANS_TABLES,', @@SESSION.sql_mode)`.

Dynamic parts are never user text: sort columns come from a PHP whitelist, `LIMIT/OFFSET`
are cast to integers, and `IN (...)` placeholders are generated from integer id lists. The
SQL library is a fixed, admin-only list with no free-form SQL box.

Measured: `q=' OR 1=1 --` returned 0 rows; `sort=title;DROP TABLE defects` fell back to the
default sort and the table still had 17 rows.

---

## 5. SELECT, WHERE, IN, ORDER BY — SL-01

```sql
SELECT defect_key, title, status, severity, priority
FROM defects
WHERE status IN ('New', 'Triaged', 'In Progress')
ORDER BY priority DESC, created_at ASC;
```

**What it teaches:** filtering with `IN`, and sorting by an ENUM. Because `priority` is
declared `Low, Medium, High, Urgent`, `ORDER BY priority DESC` puts `Urgent` first — ENUM
sorting follows declaration order, not the alphabet. The tie-breaker is oldest first.

**Measured output:** 6 rows; verification query counts the same three statuses = 6.

**Say:** “`IN` is a compact `OR` list. `ORDER BY` can use more than one key.”

---

## 6. INNER JOIN and LEFT JOIN — SL-02

```sql
SELECT d.defect_key, d.title, p.name AS project_name,
       reporter.display_name AS reporter,
       assignee.display_name AS assignee
FROM defects d
JOIN projects p       ON p.project_id = d.project_id
JOIN users reporter   ON reporter.user_id = d.reporter_id
LEFT JOIN users assignee ON assignee.user_id = d.assignee_id
ORDER BY d.defect_id;
```

**Why INNER for project/reporter:** every defect must have them, so a missing parent is a
data error we want to surface (it cannot happen because of FKs).

**Why LEFT for assignee:** `assignee_id` is optional. A LEFT JOIN keeps unassigned defects
and shows `NULL` for the assignee. If we used an INNER JOIN, those defects would silently
disappear.

**Measured output:** 17 rows, one per defect.

**Say:** “Choose INNER when the relationship is mandatory, LEFT when it is optional.”

---

## 7. GROUP BY and aggregates — SL-03, SL-05

```sql
SELECT status, COUNT(*) AS defect_count
FROM defects
GROUP BY status
ORDER BY defect_count DESC, status;
```

`GROUP BY status` makes one row per status; `COUNT(*)` counts the rows in each group. The
verification query counts all defects (17); the 11 status groups sum to 17.

```sql
SELECT p.project_key, COUNT(*) AS closed_defects,
       ROUND(AVG(TIMESTAMPDIFF(HOUR, d.created_at, d.closed_at)) / 24, 1) AS avg_days_to_close
FROM defects d JOIN projects p ON p.project_id = d.project_id
WHERE d.status = 'Closed'
GROUP BY p.project_id, p.project_key;
```

`TIMESTAMPDIFF` turns two timestamps into hours; dividing by 24 gives days; `AVG` averages
only the rows that survived `WHERE`. Two projects had closed defects; the counts sum to the
2 closed defects in the seed.

**Say:** “Aggregates collapse many rows into a summary. The verification query proves the
summary is complete.”

---

## 8. HAVING — SL-04

```sql
SELECT c.name, COUNT(d.defect_id) AS defect_count
FROM components c JOIN defects d ON d.component_id = c.component_id
GROUP BY c.component_id, c.name
HAVING COUNT(d.defect_id) >= 5;
```

- `WHERE` filters **rows** before grouping.
- `HAVING` filters **groups** after aggregating.

Only one component qualifies (5 defects). The verification query counts components with at
least five defects independently.

**Say:** “If the condition uses an aggregate, it belongs in HAVING.”

---

## 9. Subqueries — SL-06, SL-07, SL-08

**Scalar subquery (SL-06):** compute the average age once, compare each open defect to it.

```sql
SELECT defect_key, title, status, created_at
FROM defects
WHERE closed_at IS NULL
  AND TIMESTAMPDIFF(DAY, created_at, NOW()) >
      (SELECT AVG(TIMESTAMPDIFF(DAY, created_at, NOW()))
       FROM defects WHERE closed_at IS NULL);
```

Measured: 3 defects are older than the average open age (11.17 days).

**Correlated NOT EXISTS (SL-07):** projects with no defects.

```sql
SELECT p.project_id, p.project_key, p.name
FROM projects p
WHERE NOT EXISTS (SELECT 1 FROM defects d WHERE d.project_id = p.project_id);
```

The subquery runs per project and stops at the first defect; “Legacy Tools” qualifies.

**IN subquery (SL-08):** releases targeted by unresolved Critical defects.

```sql
SELECT r.release_id, r.version, r.status
FROM releases r
WHERE r.release_id IN (
  SELECT d.target_release_id FROM defects d
  WHERE d.severity = 'Critical'
    AND d.target_release_id IS NOT NULL
    AND d.status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix'));
```

One release qualifies. `NOT IN` with a list of terminal statuses is the project’s shared
definition of “still open”.

**Say:** “A subquery lets one query answer a question that depends on another query.”

---

## 10. Views — SL-09, SL-10, SL-11

A view is a saved SELECT with a name. BugTrail has four:

| View | Purpose |
|---|---|
| `v_open_defects` | One definition of “open” for every screen |
| `v_defect_summary_by_project` | Totals/open/closed/critical/escaped per project |
| `v_release_readiness` | Per release: targeted defects, unresolved blockers, failed QA runs, escaped defects |
| `v_qa_failure_summary` | Failed/blocked runs per defect |

Example definition (simplified):

```sql
CREATE VIEW v_open_defects AS
SELECT d.*, p.project_key, p.name AS project_name
FROM defects d JOIN projects p ON p.project_id = d.project_id
WHERE d.status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix');
```

`SELECT * FROM v_open_defects` returned 12 rows, matching an independent count of the same
statuses. The dashboard and project pages read the summary views instead of re-implementing
the rules.

**Say:** “A view is not a copy of data; it is a stored query. Change the rule once and every
report follows it.”

---

## 11. UNION — SL-18

```sql
SELECT defect_key, title, status, 'open' AS queue FROM defects
WHERE status IN ('New','Triaged','Assigned','In Progress','Ready for QA')
UNION
SELECT defect_key, title, status, 'reopened' FROM defects
WHERE status = 'Reopened'
ORDER BY defect_key;
```

`UNION` stacks result sets and removes exact duplicates; `UNION ALL` would keep them. Here a
defect cannot be in both lists, but the pattern is useful for work queues. 11 rows.

---

## 12. LIKE, BETWEEN, IS NULL — SL-14, SL-15, SL-16

```sql
... WHERE title LIKE '%login%' OR title LIKE '%logout%'      -- 3 rows
... WHERE created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND NOW() -- 10 rows
... WHERE (assignee_id IS NULL OR target_release_id IS NULL)
      AND status NOT IN ('Closed', ...)                      -- 4 rows
```

- `%` matches any sequence; `_` matches one character. The app escapes user wildcards
  before building its own pattern.
- `BETWEEN` is inclusive on both ends.
- `NULL` is “unknown”, so `= NULL` never matches; use `IS NULL`.

**Say:** “NULL is not an empty string. It means no value was stored.”

---

## 13. ORDER BY, LIMIT and pagination — SL-17

```sql
SELECT tr.test_run_id, tc.title, tr.result, tr.build_reference, tr.executed_at
FROM test_runs tr JOIN test_cases tc ON tc.test_case_id = tr.test_case_id
ORDER BY tr.executed_at DESC
LIMIT 5;
```

The defect list uses the same idea with a whitelisted sort column and integer
`LIMIT $size OFFSET $offset`; the page number is clamped so a huge or negative page cannot
break the query.

---

## 14. Transactions and rollback

**Where:** defect actions, QA runs, project creation, and the SQL-library demo.

The pattern (simplified from `defect.php`):

```php
$pdo->beginTransaction();
$d = q_one('SELECT * FROM defects WHERE defect_id = ? FOR UPDATE', [$id]); // lock
// ... validate role + transition ...
$pdo->prepare('UPDATE defects SET status = ? WHERE defect_id = ? AND status = ?')
    ->execute([$to, $id, $from]);       // optimistic guard
if ($stmt->rowCount() !== 1) { throw new RuleException('…changed by someone else'); }
add_history(...);
$pdo->commit();
```

`FOR UPDATE` locks the row for the duration of the transaction, so two users cannot apply
conflicting transitions. The extra `AND status = ?` guard is an optimistic check. On any
rule failure the code rolls back; the DB suite proves a rolled-back insert leaves no row.

**Live demo:** `INSERT` + `UPDATE` on scratch project `ZZ`, then `ROLLBACK`. After rollback,
0 `ZZ` rows remain; the proof is printed in the page.

**Say:** “A transaction is all-or-nothing. TRUNCATE is the exception — it commits
immediately, which is why the demo reset is not atomic.”

---

## 15. Triggers: an append-only audit trail

```sql
CREATE TRIGGER trg_history_no_update BEFORE UPDATE ON defect_history
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'defect_history is immutable: UPDATE rejected';
CREATE TRIGGER trg_history_no_delete BEFORE DELETE ON defect_history
FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'defect_history is immutable: DELETE rejected';
```

Any UPDATE or DELETE is refused by the database, even from a direct client. The live demo
and the DB suite both capture SQLSTATE 45000.

**Say:** “History is evidence. The database, not just the app, refuses to rewrite it.”

---

## 16. Indexes and EXPLAIN — SL-20

```sql
EXPLAIN SELECT defect_key, title
FROM defects
WHERE project_id = 1 AND status = 'In Progress'
ORDER BY created_at DESC;
```

`idx_defects_filter (project_id, status, priority, created_at)` supports a leftmost-prefix
match on `project_id` and `status`. Because `created_at` comes after `priority`, the sort may
still need a filesort. On a 17-row demo the optimizer may choose a table scan — that is
normal. Read `key` / `possible_keys`, but do not promise a plan: the optimizer weighs data
size, statistics and the exact query shape.

**Say:** “An index is a lookup structure. EXPLAIN shows the optimizer’s choice; on tiny
tables the cheapest choice is often a scan.”

---

## 17. Application roles vs database privileges

Two independent layers:

- **Application roles** (`Administrator`, `Project Manager`, `Developer`, `QA Tester`,
  `Reporter`) are checked in PHP on every request; the sweep confirmed 403 for every wall.
- **MySQL privileges** decide what the connection may do. The demo app connects as XAMPP’s
  `root` for convenience; `database/grants_demo.sql` shows how to create a least-privilege
  application account and a read-only reporting account.

The live demo ran `SELECT CURRENT_USER()` and `SHOW GRANTS`, and displays the result.

**Say:** “Hiding a link is not security. The PHP gate is the control; MySQL grants are a
second, independent layer.”

---

## 18. How the features map to SQL (quick reference)

| Screen / action | Main SQL |
|---|---|
| Dashboard tiles and charts | aggregate SELECTs + `v_open_defects` |
| Defect list, search, filters, paging | JOIN + dynamic WHERE with bound params + whitelisted ORDER BY + LIMIT |
| Defect detail | parent JOIN, history JOIN users, fixes, runs, comments |
| Triage / transition / fix / QA | `SELECT … FOR UPDATE`, UPDATE with optimistic guard, INSERT history |
| Duplicate advisory | `find_duplicates()` by project + `title_norm` (+ component), open only |
| QA lab | test cases + `test_runs` insert + fix result update, in one transaction |
| Releases | `v_release_readiness`, blocker check before `Released`, `released_at` CHECK |
| Projects | `v_defect_summary_by_project`, components, members |
| Reports | filtered aggregates, `v_qa_failure_summary`, `v_defect_summary_by_project` |
| Admin | user list/toggle, memberships, audit log JOIN, seed reset |
| SQL library | 21 fixed queries + independent verification queries |

---

## 19. Likely teacher questions

**Why store both `title` and `title_norm`?**
`title_norm` is a lowercased/aligned copy used for duplicate detection. It is indexed and
lets the advisory compare titles reliably without changing what the user typed.

**Why `closed_at` as well as `status`?**
The status says what the defect is now; `closed_at` says when it was closed, which supports
duration reporting and the CHECK constraint requiring a date for `Closed`.

**Why not delete defects?**
Operational history must survive. Defects move to `Duplicate`, `Not Reproducible` or
`Won't Fix`; history is append-only. The SQL reference even warns that `TRUNCATE` is not
blocked by the triggers, so it is used only for the demo reset.

**Why is the student SQL box absent?**
Free-form SQL would execute with the application’s database account. The library is a fixed
admin-only list, which teaches the same concepts safely.

**What proves the queries are correct?**
Each library entry has an independent verification query; the page reconciles them. On the
seeded data, 21/21 reconciled (e.g. status groups sum to 17, open view = 12, release blockers
= 5). The application suites add 42 DB assertions, 54 HTTP assertions and 54 probes.

**What about SQL injection?**
Every value is bound; dynamic identifiers come from whitelists; ids are cast to integers.
Measured injection attempts returned 0 rows and left all 17 defects intact.

**What is the hardest constraint in the schema?**
The seven composite foreign keys. They enforce that a defect’s component/release and a test
case’s component belong to the same project — something a single-column foreign key cannot
express.

---

## 20. Verified numbers to quote

| Fact | Value |
|---|---:|
| Base tables / views / triggers | 12 / 4 / 2 |
| Foreign keys / CHECK constraints | 33 / 6 |
| Non-PRIMARY indexes | 36 |
| Seeded defects / history rows | 17 / 89 |
| SQL-library queries reconciled | 21 / 21 |
| DB suite assertions | 42 / 42 |
| HTTP suite assertions | 54 / 54 |
| Showcase probes | 54 / 54 |
| Page/role sweep checks | 146 / 146 |
| Constraints rejected in the live demo | 7 / 7 |
