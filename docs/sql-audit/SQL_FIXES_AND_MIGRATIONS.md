# BugTrail — SQL Fixes and Migrations

Companion to `SQL_QUERY_TEST_REPORT.md` and `SQL_AUDIT_INVENTORY.md`.
Date: 2026-11-01. Environment: XAMPP, PHP 8.2.12, MariaDB 10.4.32, InnoDB,
utf8mb4, `STRICT_TRANS_TABLES` forced per PDO connection.

## 1. Summary

| ID | Severity | Area | Type | Status |
|---|---|---|---|---|
| P-01 | High | `install.php`, `admin.php` reset, `includes/sqlrunner.php` | Wrong-database execution | **FIXED** |
| P-04 | Medium | `releases.php` | Invalid input → HTTP 500 | **FIXED** |
| P-09 | Low | `admin.php` | False success on missing user | **FIXED** |
| P-14 | Low | `tools/run_showcase_probes.php` | Test-harness false failure | **FIXED** |
| P-15 | Low | `tools/run_db_tests.php` | Test-harness data corruption | **FIXED** |

Three fixes touch application behaviour (P-01, P-04, P-09); two repair test
tooling only (P-14, P-15). **No schema change is required or included.**
The schema before and after the fixes is byte-identical at the object level
(fingerprint `f2b483fce514ab3ee15de8710aee1851` in both `bugtrail` and the
disposable `bugtrail_sql_audit`). There is therefore no DDL migration to run
and no destructive statement to approve.

All other findings (P-02, P-03, P-05, P-06, P-07, P-08, P-10, P-11, P-12,
P-13) are documented residual risks or gaps in `SQL_AUDIT_INVENTORY.md`
section 7. They were deliberately **not** changed: each would alter demo
behaviour, add scope, or require a schema redesign without a demonstrated
defect.

---

## 2. P-01 — schema/seed ran against the hard-coded `bugtrail` name

**Impact.** `database/schema.sql` and `database/seed.sql` contain
`CREATE DATABASE IF NOT EXISTS bugtrail` and `USE bugtrail;`. Both
`install.php` and the Admin reset page executed those files verbatim over a
connection that may point at a different database (`config.db.name`). With a
non-default name, installing would create/seed `bugtrail` while the app used
another database, and **reset would TRUNCATE and reseed the wrong database**.

**Before** (`admin.php`, reset branch):

```php
$n = sql_run_script($pdo, (string)file_get_contents(BT_ROOT . '/database/seed.sql'));
```

**Before** (`install.php`):

```php
$n1 = sql_run_script($pdo, (string)file_get_contents(BT_ROOT . '/database/schema.sql'));
$n2 = sql_run_script($pdo, (string)file_get_contents(BT_ROOT . '/database/seed.sql'));
```

**After** — new helper in `includes/sqlrunner.php`:

```php
function sql_retarget(string $script, string $dbName): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
        throw new InvalidArgumentException('Invalid database name in config.');
    }
    $script = preg_replace('/\bCREATE DATABASE IF NOT EXISTS `?\w+`?/i',
        'CREATE DATABASE IF NOT EXISTS `' . $dbName . '`', $script);
    return preg_replace('/^\s*USE\s+`?\w+`?\s*;/mi', 'USE `' . $dbName . '`;', $script);
}
```

Callers (`admin.php:61`, `install.php:37-39`):

```php
$seed = sql_retarget((string)file_get_contents(BT_ROOT . '/database/seed.sql'),
    (string)app_cfg('db', 'name', 'bugtrail'));
$n = sql_run_script($pdo, $seed);
```

**Evidence.**

- End-to-end install with `config.db.name = bugtrail_audit_install_probe`
  created 7 users / 3 projects / 17 defects in the probe database, not in
  `bugtrail`.
- Reset traced `USE bugtrail_sql_audit` and restored 7 / 3 / 17 / 89 there.
- Original `bugtrail` stayed at 7 / 3 / 17 / 89 throughout; no cross-database
  write occurred.
- Trace/log: `docs/sql-audit/evidence/trace_coverage.json`,
  `docs/sql-audit/evidence/probe_suite.log`.

**Rollback.** Remove the `sql_retarget(...)` calls in `admin.php` and
`install.php` and restore the direct `file_get_contents()` calls. Keeping the
helper is harmless; removing it is only necessary if an exact pre-fix source
tree is required. Do **not** roll back while using a non-default database name.

---

## 3. P-04 — impossible calendar date caused HTTP 500

**Impact.** Release creation accepted a syntactically valid but non-existent
date. MariaDB strict mode rejected the INSERT with `PDOException`, which the
page did not catch (it catches `RuleException` only), producing HTTP 500 and
a raw error path.

**Reproduction (before).** Signed in as Project Manager, `POST /releases.php`
with `target_date=2026-02-31` → HTTP 500, 0 rows inserted, one `[500]` entry
in the server log.

**Before** (`releases.php`):

```php
if ($target !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $target)) {
    throw new RuleException('Target date is invalid.');
}
```

**After** (`releases.php:26-29`):

```php
if ($target !== '') {
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $target);
    if ($dt === false || $dt->format('Y-m-d') !== $target) {
        throw new RuleException('Target date must be a valid date.');
    }
}
```

The `!` resets unspecified fields, and the round-trip rejects rollovers such
as `2026-02-31` → `2026-03-03`.

**Evidence.** After the fix: HTTP 200, message
“Target date must be a valid date.”, 0 rows inserted; a valid date still
creates the release. DB suite covers the release CHECK constraint separately
(42/42).

**Rollback.** Restore the regex check only if the 500 is acceptable; not
recommended. Reverting is a one-function replacement in `releases.php`.

---

## 4. P-09 — deactivating a non-existent user reported success

**Impact.** The toggle issued an UPDATE and flashed success regardless of
affected rows. A forged or stale `user_id` produced a success message even
though nothing changed.

**Before** (`admin.php`):

```php
$pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE user_id = ?')->execute([$uid]);
flash('success', 'User status updated. ...');
```

**After** (`admin.php:35-38`):

```php
$st = $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE user_id = ?');
$st->execute([$uid]);
if ($st->rowCount() === 0) { throw new RuleException('User not found.'); }
flash('success', 'User status updated. ...');
```

`rowCount()` is safe here because `1 - is_active` always changes the value,
so a real row always reports 1.

**Evidence.** `POST /admin.php` with `user_id=999999`: before → 302 + success
flash; after → 200 + “User not found.”, 0 rows changed. Suite
`probe_suite.log` TC-23/TC-23b confirm a real toggle still works and keeps
history.

**Rollback.** Remove the `rowCount()` guard. This restores the false-success
behaviour; not recommended.

---

## 5. P-14 — probe assertion compared int to string (test tooling only)

**Impact.** `tools/run_showcase_probes.php` asserted `$counts['u'] === '7'`.
PDO with native prepares returns integers on this platform, so TC-03 failed
even though reset restored exactly 7/3/17/13. The suite reported 53/54 and
masked a real pass.

**Before:**

```php
&& $counts['u'] === '7' && $counts['p'] === '3'
&& $counts['d'] === '17' && $counts['m'] === '13'
```

**After** (`tools/run_showcase_probes.php:441-444`):

```php
&& (int)$counts['u'] === 7 && (int)$counts['p'] === 3
&& (int)$counts['d'] === 17 && (int)$counts['m'] === 13
```

**Evidence.** Probes now 54/54 on two consecutive runs
(`docs/sql-audit/evidence/probe_suite.log`). Production code unchanged.

**Rollback.** Revert the casts; only affects the audit harness.

---

## 6. P-15 — test DB rename rewrote demo e-mail domains (test tooling only)

**Impact.** `tools/run_db_tests.php` copied `schema.sql`/`seed.sql` into a
test database by replacing every occurrence of `bugtrail`. That also rewrote
`@bugtrail.local` demo addresses, so the seed users no longer matched the
suite's expectations and login/ownership checks were unreliable.

**Before** (equivalent to):

```php
$schema = preg_replace('/bugtrail/i', $to, $schema);
$seed   = preg_replace('/bugtrail/i', $to, $seed);
```

**After** (`tools/run_db_tests.php:61-65`):

```php
foreach ($rename as $from => $to) {
    // Skip e-mail addresses (@bugtrail.local): only schema identifiers change.
    $schema = preg_replace('/(?<![a-z_@])' . $from . '(?![a-z_])/i', $to, $schema);
    $seed   = preg_replace('/(?<![a-z_@])' . $from . '(?![a-z_])/i', $to, $seed);
}
```

**Evidence.** All seven `@bugtrail.local` addresses survive in the test
database; DB suite is 42/42 (`docs/sql-audit/evidence/db_suite.log`).
Production code unchanged.

**Rollback.** Revert the regex; only affects the audit harness.

---

## 7. Migration status

**No migration is required.** The fixes are application-code and test-harness
changes. Database objects were verified identical before and after:

```
bugtrail:          12 tables / 4 views / 2 triggers / 33 FKs / 6 CHECKs / 36 non-PRIMARY indexes
bugtrail_sql_audit: identical
column-definition MD5 both: f2b483fce514ab3ee15de8710aee1851
row counts both: 7 users, 3 projects, 13 members, 6 components, 5 releases,
                 17 defects, 89 history, 7 fix attempts, 7 test cases, 6 runs,
                 5 comments, 0 attachments
```

### 7.1 Verification query (read-only, safe)

Run this after deploying the code fixes; expected values are shown in the
comments for the demo seed.

```sql
SELECT
  (SELECT COUNT(*) FROM information_schema.tables
     WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE')          AS base_tables, -- 12
  (SELECT COUNT(*) FROM information_schema.views
     WHERE table_schema = DATABASE())                                        AS views,       -- 4
  (SELECT COUNT(*) FROM information_schema.triggers
     WHERE trigger_schema = DATABASE())                                      AS triggers,    -- 2
  (SELECT COUNT(*) FROM information_schema.table_constraints
     WHERE constraint_schema = DATABASE() AND constraint_type = 'FOREIGN KEY') AS fks,      -- 33
  (SELECT COUNT(*) FROM information_schema.table_constraints
     WHERE constraint_schema = DATABASE() AND constraint_type = 'CHECK')     AS checks,     -- 6
  (SELECT COUNT(DISTINCT table_name, index_name) FROM information_schema.statistics
     WHERE table_schema = DATABASE() AND index_name <> 'PRIMARY')            AS indexes;    -- 36
```

### 7.2 Optional hardening — documented, NOT applied

These are candidates only. They are **not** part of the delivered fix set and
were not executed, because each changes semantics or requires a data backfill.

| Idea | Why not applied |
|---|---|
| Make Admin reset atomic by wrapping seed in a single transaction | `seed.sql` starts with 12 `TRUNCATE`s, each an implicit commit; true atomicity needs a rewrite to `DELETE` + transaction and would slow reset. P-02 accepted. |
| Add `project_id` to `test_runs` + composite FKs so a run cannot mix projects (P-06) | Requires backfill and new constraints on existing data; app already validates at insert. Not justified for the demo. |
| Move login throttling from `$_SESSION` to a table (P-05) | Adds a table and cleanup job; outside SQL-correctness scope. |
| Change `allow_reset` default to `false` (P-03) | Would break the documented one-click demo reset and probe TC-03. Set it per environment instead. |
| Guard membership removal when the user still owns/creates data (P-10) | Product decision; the FKs already prevent dangling references. |
| Make duplicate checks atomic (`INSERT` + catch 1062) (P-07) | Single-user demo; the UNIQUE keys already protect integrity, only the error surface is rough. |

If any of these is later adopted, ship it as a separate, reviewed migration
with its own backup and rollback plan. Do not bundle it with the P-01/P-04/P-09
code fixes.

---

## 8. Deployment checklist

1. Back up the database (`mysqldump`) and the application tree.
2. Deploy the changed files: `includes/sqlrunner.php`, `admin.php`,
   `install.php`, `releases.php`, `tools/run_db_tests.php`,
   `tools/run_showcase_probes.php`.
3. No SQL migration to run. Optionally run the verification query in 7.1.
4. Confirm `config/config.php` `db.name` matches the database you intend to
   use; P-01 now makes install/reset honour it.
5. Smoke test: install (fresh DB), sign in, create a release with
   `2026-02-31` (must be rejected without 500), toggle a user, reset demo data.
6. Run `php tools/run_db_tests.php` and `php tools/run_web_tests.php`;
   expected 42/42 and 54/54 on a freshly seeded database.
