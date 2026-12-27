<?php
declare(strict_types=1);
/**
 * BugTrail database test suite — run against a DISPOSABLE database.
 *
 * Usage (from the project root, with XAMPP's PHP):
 *   D:\xampp\php\php.exe tools\run_db_tests.php
 *
 * The script imports database/schema.sql + database/seed.sql into a test
 * database (default name: bugtrail_test) and then verifies views, constrained
 * writes, composite same-project foreign keys, history immutability,
 * rollback behaviour and index definitions. It NEVER touches the application
 * database (bugtrail) and credentials stay in config/config.php.
 *
 * Exit code 0 = all tests passed; 1 = failures (summary printed).
 */
require __DIR__ . '/../includes/sqlrunner.php';

$cfg   = require __DIR__ . '/../config/config.php';
$dbcfg = $cfg['db'];
$TESTDB = 'bugtrail_test';

$pass = 0; $fail = 0; $failures = [];
function t(string $name, bool $ok, string $detail = ''): void {
    global $pass, $fail, $failures;
    if ($ok) { $pass++; echo "PASS  $name\n"; }
    else { $fail++; $failures[] = "$name — $detail"; echo "FAIL  $name  ($detail)\n"; }
}

/** run a statement expecting a rejection; returns [sqlstate, message] or null */
function expect_reject(PDO $pdo, string $sql, array $params = []): ?array
{
    try {
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return null;
    } catch (PDOException $e) {
        return [$e->errorInfo[0] ?? (string)$e->getCode(), $e->errorInfo[2] ?? $e->getMessage()];
    }
}

try {
    // ---------------------------------------------------- connect server-side
    $root = new PDO(
        sprintf('mysql:host=%s;port=%d;charset=%s', $dbcfg['host'], $dbcfg['port'], $dbcfg['charset']),
        $dbcfg['user'], $dbcfg['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    // Match the application connection posture (see includes/bootstrap.php db()).
    $root->prepare("SET SESSION sql_mode = CONCAT('STRICT_TRANS_TABLES,', @@SESSION.sql_mode)")->execute();
} catch (Throwable $e) {
    fwrite(STDERR, "Cannot connect to MySQL/MariaDB: " . $e->getMessage() . "\n");
    exit(1);
}

/* ============================================================ import fresh */
$root->exec("DROP DATABASE IF EXISTS `$TESTDB`");
$rename = ["bugtrail" => $TESTDB];
$schema = (string)file_get_contents(__DIR__ . '/../database/schema.sql');
$seed   = (string)file_get_contents(__DIR__ . '/../database/seed.sql');
foreach ($rename as $from => $to) {
    // Skip e-mail addresses (@bugtrail.local): only schema identifiers change.
    $schema = preg_replace('/(?<![a-z_@])' . $from . '(?![a-z_])/i', $to, $schema);
    $seed   = preg_replace('/(?<![a-z_@])' . $from . '(?![a-z_])/i', $to, $seed);
}
t('schema import', (function () use ($root, $schema) { try { sql_run_script($root, $schema); return true; } catch (Throwable $e) { echo $e->getMessage(), "\n"; return false; } })());
t('seed import',   (function () use ($root, $seed)   { try { sql_run_script($root, $seed);   return true; } catch (Throwable $e) { echo $e->getMessage(), "\n"; return false; } })());
$root->exec("USE `$TESTDB`");

// ------------------------------------------------------------- fresh counts
$c = fn(string $sql) => (int)$root->query($sql)->fetchColumn();
t('users seeded = 7',        $c('SELECT COUNT(*) FROM users') === 7);
t('projects seeded = 3',     $c('SELECT COUNT(*) FROM projects') === 3);
t('defects seeded = 17',     $c('SELECT COUNT(*) FROM defects') === 17);
t('history rows >= 60',      $c('SELECT COUNT(*) FROM defect_history') >= 60);

/* Every mutation from here on is wrapped in one transaction that is rolled
 * back at the end, so the disposable database always exits in seed state. */
$root->beginTransaction();

t('v_open_defects only open',   $c("SELECT COUNT(*) FROM v_open_defects WHERE status IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')") === 0);
t('v_open_defects matches',     $c("SELECT COUNT(*) FROM v_open_defects") ===
    $c("SELECT COUNT(*) FROM defects WHERE status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')"));
t('v_defect_summary rows=3',    $c('SELECT COUNT(*) FROM v_defect_summary_by_project') === 3);
t('v_defect_summary total=17',  $c('SELECT COALESCE(SUM(total_defects),0) FROM v_defect_summary_by_project') === 17);
t('v_release_readiness rows=5', $c('SELECT COUNT(*) FROM v_release_readiness') === 5);
t('v_qa_failure_summary ok',    $c('SELECT COUNT(*) FROM v_qa_failure_summary') ===
    $c('SELECT COUNT(DISTINCT defect_id) FROM test_runs'));
t('v_qa counts reconcile (failed/passed)', $c('SELECT COALESCE(SUM(failed_runs),0) FROM v_qa_failure_summary') ===
    $c("SELECT COUNT(*) FROM test_runs WHERE result='Fail'") &&
    $c('SELECT COALESCE(SUM(passed_runs),0) FROM v_qa_failure_summary') ===
    $c("SELECT COUNT(*) FROM test_runs WHERE result='Pass'"));

/* ===================================================== constraint rejects */ // (block G)
$r = expect_reject($root, "INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description) VALUES ('X1',999999,6,'x','x','x')");
t('FK rejects unknown project', $r !== null && str_starts_with($r[0], '23'), json_encode($r[1] ?? 'no error'));

$r2 = expect_reject($root, "INSERT INTO projects (project_key,name,created_by) VALUES ('CP','Dup',2)");
t('UNIQUE rejects duplicate project key', $r2 !== null && str_starts_with($r2[0], '23'), (string)($r2[1] ?? ''));

$r3 = expect_reject($root, "INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description,severity) VALUES ('X2',1,6,'x','x','x','Blocker')");
t('ENUM rejects invalid severity', $r3 !== null, (string)($r3[1] ?? 'ACCEPTED (bad)'));

$r4 = expect_reject($root, "INSERT INTO releases (project_id,version,status) VALUES (1,'CHK','Released')");
t('CHECK released requires date', $r4 !== null, (string)($r4[1] ?? 'ACCEPTED (bad)'));

$r5 = expect_reject($root, "UPDATE defects SET closed_at = NOW() WHERE defect_id = 4");
t('CHECK closed requires terminal status', $r5 !== null, (string)($r5[1] ?? 'ACCEPTED (bad)'));

$r6 = expect_reject($root, "UPDATE defect_history SET note='tampered' WHERE history_id=1");
t('trigger blocks history UPDATE', $r6 !== null && str_contains((string)$r6[1], 'immutable'), (string)($r6[1] ?? 'ACCEPTED (bad)'));
$r7 = expect_reject($root, "DELETE FROM defect_history WHERE history_id=1");
t('trigger blocks history DELETE', $r7 !== null && str_contains((string)$r7[1], 'immutable'), (string)($r7[1] ?? 'ACCEPTED (bad)'));

$r8 = expect_reject($root, "INSERT INTO defects (defect_key,project_id,title,title_norm,description,reporter_id) VALUES ('X3',1,?,REPEAT('a',201),'x','x')", ['x']);
t('VARCHAR(200) not truncated (strict)', $r8 !== null, (string)($r8[1] ?? 'ACCEPTED (truncated)'));

/* ========================================== composite same-project FKs */ // block G cross-project
$r9 = expect_reject($root, "INSERT INTO defects (defect_key,project_id,component_id,reporter_id,title,title_norm,description) VALUES ('X4',1,4,6,'x','x','x')");
t('composite FK: defect vs component project', $r9 !== null && str_starts_with($r9[0], '23'), (string)($r9[1] ?? 'ACCEPTED (bad)'));

$r10 = expect_reject($root, "INSERT INTO defects (defect_key,project_id,target_release_id,reporter_id,title,title_norm,description) VALUES ('X5',1,5,6,'x','x','x')");
t('composite FK: defect vs target release project', $r10 !== null, (string)($r10[1] ?? 'ACCEPTED (bad)'));

$r11 = expect_reject($root, "INSERT INTO defects (defect_key,project_id,discovered_release_id,reporter_id,title,title_norm,description) VALUES ('X6',1,4,6,'x','x','x')");
t('composite FK: defect vs discovered release project', $r11 !== null, (string)($r11[1] ?? 'ACCEPTED (bad)'));

// probe user with no membership (id will be 8 after seed of 7 users)
$root->exec("INSERT INTO users (display_name,email,password_hash,role) VALUES ('Probe (TEST)', 'probe.test@bugtrail.local', 'x', 'Developer')");
$probe = (int)$root->query("SELECT user_id FROM users WHERE email='probe.test@bugtrail.local'")->fetchColumn();

$r12 = expect_reject($root, "INSERT INTO defects (defect_key,project_id,reporter_id,title,title_norm,description) VALUES ('X7',1,?, 'x','x','x')", [$probe]);
t('composite FK: reporter must be member', $r12 !== null, (string)($r12[1] ?? 'ACCEPTED (bad)'));

$r13 = expect_reject($root, "UPDATE defects SET assignee_id = ? WHERE defect_id = 1", [$probe]);
t('composite FK: assignee must be member', $r13 !== null, (string)($r13[1] ?? 'ACCEPTED (bad)'));

$root->exec("INSERT INTO project_members (project_id,user_id) VALUES (1,$probe)");
$ok = expect_reject($root, "UPDATE defects SET assignee_id = ? WHERE defect_id = 1", [$probe]) === null;
t('membership added -> assignee update now allowed', $ok);

// intended side effect: removing a member with assigned defect fails
$r14 = expect_reject($root, "DELETE FROM project_members WHERE project_id=1 AND user_id = ?", [$probe]);
t('member removal blocked while referenced', $r14 !== null, (string)($r14[1] ?? 'REMOVED (unexpected)'));

$r15 = expect_reject($root, "INSERT INTO test_cases (project_id,component_id,title,steps,expected_result,created_by) VALUES (1,4,'x','s','e',5)");
t('composite FK: test case component project', $r15 !== null, (string)($r15[1] ?? 'ACCEPTED (bad)'));

$root->exec("INSERT INTO users (display_name,email,password_hash,role) VALUES ('Probe2 (TEST)','probe2.test@bugtrail.local','x','QA Tester')");
$probe2 = (int)$root->query("SELECT user_id FROM users WHERE email='probe2.test@bugtrail.local'")->fetchColumn();
$r16 = expect_reject($root, "INSERT INTO test_cases (project_id,title,steps,expected_result,created_by) VALUES (1,'x','s','e',?)", [$probe2]);
t('composite FK: test case creator must be member', $r16 !== null, (string)($r16[1] ?? 'ACCEPTED (bad)'));

$r17 = expect_reject($root, "INSERT INTO releases (project_id,version) VALUES (1,'1.1.0')");
t('UNIQUE release version per project', $r17 !== null, (string)($r17[1] ?? 'ACCEPTED (bad)'));

/* ============================================================== rollback */
$root->prepare("SAVEPOINT sp_demo")->execute();
$root->exec("INSERT INTO projects (project_key,name,created_by) VALUES ('ZZ','Sc',2)");
$n1 = $c("SELECT COUNT(*) FROM projects WHERE project_key='ZZ'");
$root->prepare("ROLLBACK TO SAVEPOINT sp_demo")->execute();
$n2 = $c("SELECT COUNT(*) FROM projects WHERE project_key='ZZ'");
t('transaction rollback restores state', $n1 === 1 && $n2 === 0, "inside=$n1 after=$n2");

/* ============================================ index / EXPLAIN verification */
$idx = $root->query("SELECT index_name, GROUP_CONCAT(column_name ORDER BY seq_in_index) cols
                     FROM information_schema.statistics
                     WHERE table_schema = DATABASE() AND table_name = 'defects'
                     GROUP BY index_name")->fetchAll(PDO::FETCH_KEY_PAIR);
t('idx_defects_filter definition', (trim($idx['idx_defects_filter'] ?? '') === 'project_id,status,priority,created_at'),
    'actual: ' . ($idx['idx_defects_filter'] ?? '(missing)'));
t('no wrong lesson index (idx_defects_project_status must not exist)', !isset($idx['idx_defects_project_status']));
t('composite child indexes present', isset($idx['idx_defects_project_reporter'], $idx['idx_defects_project_assignee'])
    && isset($idx['idx_defects_component'], $idx['idx_defects_discovered']), json_encode($idx));

/* ------------------------------------------------- composite FKs all exist */
$fks = [];
foreach ($root->query("SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME
                       FROM information_schema.key_column_usage
                       WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL
                       ORDER BY CONSTRAINT_NAME, ORDINAL_POSITION")->fetchAll() as $row) {
    $fks[$row['CONSTRAINT_NAME']][] = $row['TABLE_NAME'] . '.' . $row['COLUMN_NAME'];
}
$expected = ['fk_defects_component_project', 'fk_defects_target_project', 'fk_defects_discovered_project',
             'fk_defects_project_reporter', 'fk_defects_project_assignee',
             'fk_tc_component_project', 'fk_tc_project_creator'];
foreach ($expected as $fk) { t("composite FK $fk exists", isset($fks[$fk]), 'missing'); }

/* --------------------------------------------------- discard all mutations */
$root->rollBack();

/* -------------------------------------------------------------- summary */
echo "\n==== $pass passed, $fail failed ====\n";
foreach ($failures as $f) { echo '  FAIL: ', $f, "\n"; }
exit($fail ? 1 : 0);
