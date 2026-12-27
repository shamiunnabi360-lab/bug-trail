<?php
declare(strict_types=1);
/**
 * BugTrail showcase probes — HTTP checks named after docs/TEST_CASES.md ids.
 *
 * Covers the cases the two shipped suites do not assert (TC-03, 06, 08-13,
 * 14-15, 17, 19-26, 29-31, 42, 44-51, 60-61 ...) so the booklet can cite real
 * executed evidence. Cases already covered by run_web_tests.php /
 * run_db_tests.php are NOT repeated here.
 *
 * Usage (serving THIS source tree, not the deployed copy):
 *   php -S 127.0.0.1:8091 -t <project-dir>
 *   php tools/run_showcase_probes.php http://127.0.0.1:8091
 *
 * Preconditions: bugtrail freshly seeded, run_web_tests.php already run
 * (it leaves project Q4 + probe rows this script builds on). The script
 * MUTATES demo data and finishes with TC-03 (admin reset), which restores
 * the pristine seed. PDO is used for read-only verification only.
 *
 * Exit code 0 = all probes passed.
 */
$BASE = rtrim($argv[1] ?? 'http://127.0.0.1:8091', '/');
$PASS = 0; $FAIL = 0; $FAILED = [];
function t(string $name, bool $ok, string $detail = ''): void {
    global $PASS, $FAIL, $FAILED;
    if ($ok) { $PASS++; echo "PASS  $name\n"; }
    else { $FAIL++; $FAILED[] = $name; echo "FAIL  $name  ($detail)\n"; }
}
function abrt(string $why): void {
    global $PASS, $FAIL;
    fwrite(STDERR, "ABORT: $why\n");
    echo "\n==== $PASS passed, $FAIL failed ====\n";
    exit(2);
}

/* ------------------------------------------------ HTTP core (as in suite) */
$COOKIE = '';
function http(string $method, string $path, ?array $body = null): array {
    global $BASE, $COOKIE;
    $opts = ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0,
             'protocol_version' => 1.1, 'timeout' => 20,
             'header' => "Accept: */*\r\nUser-Agent: bugtrail-probe/1.0\r\nConnection: close\r\n"];
    if ($COOKIE !== '') { $opts['header'] .= "Cookie: $COOKIE\r\n"; }
    if ($body !== null) {
        $opts['method'] = 'POST';
        $opts['content'] = http_build_query($body);
        $opts['header'] .= "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($opts['content']) . "\r\n";
    }
    $raw = @file_get_contents($BASE . $path, false, stream_context_create(['http' => $opts]));
    if ($raw === false) { abrt("cannot reach $BASE$path"); }
    $status = 0; $head = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) { $status = (int)$m[1]; continue; }
        [$k, $v] = array_pad(explode(':', $line, 2), 2, '');
        $head[strtolower(trim($k))] = trim($v);
        if (strtolower(trim($k)) === 'set-cookie' && str_starts_with(trim($v), 'bugtrail_sid=')) {
            $COOKIE = trim(explode(';', $v)[0]);
        }
    }
    return [$status, $head, (string)$raw];
}
function login(string $email, string $pass = 'Demo@1234'): array {
    global $COOKIE;
    $COOKIE = '';
    [, , $b] = http('GET', '/login.php');
    if (!preg_match('/name="csrf"\s+value="([0-9a-f]+)"/', $b, $m)) { abrt("no csrf on login page for $email"); }
    return http('POST', '/login.php', ['email' => $email, 'password' => $pass, 'csrf' => $m[1]]);
}
function csrf_of(string $path): string {
    [, , $b] = http('GET', $path);
    if (!preg_match('/name="csrf"\s+value="([0-9a-f]+)"/', $b, $m)) { abrt("no csrf in $path"); }
    return $m[1];
}
/* read-only verification connection */
$cfg = require __DIR__ . '/../config/config.php';
$db = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $cfg['db']['host'], $cfg['db']['port'], $cfg['db']['name'], $cfg['db']['charset']),
    $cfg['db']['user'], $cfg['db']['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
function q1(string $sql, array $p = []) {
    global $db;
    $v = $db->prepare($sql); $v->execute($p); $r = $v->fetchColumn();
    return $r === false ? null : $r;
}

/* TC-06 login throttling (own anonymous session, do first: it burns this session) */
$COOKIE = '';
http('GET', '/login.php');                        // establish an anonymous session
for ($i = 0; $i < 5; $i++) {
    [, , $b] = http('POST', '/login.php', ['email' => 'qa@bugtrail.local', 'password' => 'wrong', 'csrf' => csrf_of('/login.php')]);
}
[, , $b] = http('POST', '/login.php', ['email' => 'qa@bugtrail.local', 'password' => 'Demo@1234', 'csrf' => csrf_of('/login.php')]);
t('TC-06 6th login attempt within 30s throttled even with correct password',
    str_contains($b, 'Too many attempts'), substr(strip_tags($b), 0, 80));

/* TC-03 will run last (it wipes every mutation above). ---------------- TC-09 */
[$st] = login('admin@bugtrail.local');
$c = csrf_of('/defect.php?id=4');
$histBefore = (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=4');
[, , $b] = http('POST', '/defect.php?id=4', ['action' => 'transition', 'to' => 'Triaged', 'csrf' => $c]);
$st4 = q1('SELECT status FROM defects WHERE defect_id=4');
t('TC-09 admin forged transition rejected, status stays New',
    str_contains($b, 'may not move a defect') && $st4 === 'New', "status=$st4");
t('TC-09 admin write attempt left no history row',
    (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=4') === $histBefore, 'history grew');

/* TC-10 developer cannot triage */
login('omar@bugtrail.local');
$c = csrf_of('/defect.php?id=3');
[, , $b] = http('POST', '/defect.php?id=3', ['action' => 'triage', 'severity' => 'Critical', 'priority' => 'Urgent',
    'assignee' => '', 'component' => '', 'target_release' => '', 'csrf' => $c]);
$sev = q1('SELECT severity FROM defects WHERE defect_id=3');
t('TC-10 developer triage rejected with role error, severity unchanged',
    str_contains($b, 'Only a Project Manager can triage') && $sev === 'Critical', "severity=$sev");

/* TC-11 reporter cannot submit a fix */
login('rafi@bugtrail.local');
$c = csrf_of('/defect.php?id=4');
[, , $b] = http('POST', '/defect.php?id=4', ['action' => 'fix', 'summary' => 's', 'version_reference' => 'v1', 'csrf' => $c]);
$fx = (int)q1('SELECT COUNT(*) FROM fix_attempts WHERE defect_id=4');
t('TC-11 reporter fix rejected, no fix_attempts row',
    str_contains($b, 'Only developers record fix attempts') && $fx === 0, "fixes=$fx");

/* TC-12 PM cannot reach "Run a test" */
login('manager@bugtrail.local');
[, , $b] = http('GET', '/qa.php?tab=run');
t('TC-12 PM forced off tab=run (no "Record a test run" form)', !str_contains($b, 'Record a test run'), 'run form leaked to PM');

/* TC-14 manager's project list equals their SQL membership set (seed: CP, PG, LT + suite's Q4) */
[, , $b] = http('GET', '/projects.php');
preg_match_all('#badge st-new mono">([A-Z0-9]+)</span>#', $b, $mm);
$pageKeys = array_values(array_unique($mm[1]));
sort($pageKeys);
$sqlKeys = $db->query('SELECT p.project_key FROM projects p JOIN project_members m ON m.project_id = p.project_id WHERE m.user_id = 2 ORDER BY p.project_key')->fetchAll(PDO::FETCH_COLUMN);
t('TC-14 manager projects page equals SQL membership set', $pageKeys === $sqlKeys,
    'page=' . implode(',', $pageKeys) . ' sql=' . implode(',', $sqlKeys));

/* TC-15 developer scope equals SQL scope (memberships are dynamic: suite adds Omar to Q4) */
login('omar@bugtrail.local');
[, , $b] = http('GET', '/defects.php');
preg_match_all('#defect\.php\?id=(\d+)#', $b, $m);
$ui = array_values(array_unique(array_map('intval', $m[1])));
$pids = $db->query('SELECT project_id FROM project_members WHERE user_id=3')->fetchAll(PDO::FETCH_COLUMN);
$in3 = '(' . implode(',', array_map('intval', $pids)) . ')';
$sql = array_map('intval', $db->query("SELECT defect_id FROM defects WHERE project_id IN $in3 AND (assignee_id=3 OR reporter_id=3) ORDER BY defect_id")->fetchAll(PDO::FETCH_COLUMN));
sort($ui);
t('TC-15 developer list equals assigned-or-reported SQL set', $ui === $sql, 'ui=' . implode(',', $ui) . ' sql=' . implode(',', $sql));
[$st] = http('GET', '/defect.php?id=8');           // assignee Lina, CP
t('TC-15 other developer\'s defect -> 404 for omar', $st === 404, "status=$st");

/* suite leftovers: Q4 project id (probes depend on it) */
login('manager@bugtrail.local');
[, , $b] = http('GET', '/projects.php');
if (!preg_match('#badge st-new mono">Q4</span>.*?defects\.php\?project=(\d+)#su', $b, $m)) { abrt('Q4 project not found — run run_web_tests.php first'); }
$q4 = (int)$m[1];

/* TC-17 non-member cannot file into a foreign project (Rafi not in Q4) */
login('rafi@bugtrail.local');
$c = csrf_of('/defect_new.php');
[, , $b] = http('POST', '/defect_new.php', ['project' => (string)$q4, 'title' => 'Foreign filing probe',
    'description' => 'x', 'severity' => 'Low', 'priority' => 'Low', 'csrf' => $c]);
$n = (int)q1('SELECT COUNT(*) FROM defects WHERE project_id=? AND title=?', [$q4, 'Foreign filing probe']);
t('TC-17 non-member filing rejected, no row', str_contains($b, 'Choose a project you belong to') && $n === 0, "rows=$n");

/* TC-60 SQL-injection payloads in the search box stay literal */
login('rafi@bugtrail.local');
$total = (int)q1('SELECT COUNT(*) FROM defects WHERE project_id IN (SELECT project_id FROM project_members WHERE user_id=6)');
foreach (["' OR 1=1 -- " => 0, '%' => 0, '\\' => 0, 'login' => null] as $payload => $_) {
    [, , $b] = http('GET', '/defects.php?q=' . urlencode($payload));
    preg_match('#(\d+) defects? found#', $b, $mm);
    $found = (int)($mm[1] ?? -1);
    $ok = $found >= 0 && $found <= $total && !str_contains($b, 'Something went wrong');
    if ($payload === 'login') { $ok = $ok && $found > 0; } else { $ok = $ok && $found < $total; }
    t('TC-60 search payload stays literal: ' . str_replace(["\0"], [''], var_export($payload, true)), $ok, "found=$found total=$total");
}

/* TC-61 stored XSS is escaped */
$c = csrf_of('/defect_new.php');
[$st, $h] = http('POST', '/defect_new.php', ['project' => '1', 'title' => '<b>xssT</b>', 'description' => '<img src=x>',
    'severity' => 'Low', 'priority' => 'Low', 'confirm_dup' => '1', 'csrf' => $c]);
$loc = $h['location'] ?? '';
preg_match('#id=(\d+)#', $loc, $mm);
$xid = (int)($mm[1] ?? 0);
[, , $b] = $xid ? http('GET', "/defect.php?id=$xid") : ['', '', ''];
t('TC-61 markup escaped as text, script never raw',
    $xid > 0 && str_contains($b, '&lt;b&gt;xssT&lt;/b&gt;') && !str_contains($b, '<script>alert') && !str_contains($b, '<img src=x>'),
    "id=$xid");

/* TC-26 exact-200 title accepted, stored untruncated */
login('rafi@bugtrail.local');
$t200 = str_repeat('T', 200);
$c = csrf_of('/defect_new.php');
[$st, $h] = http('POST', '/defect_new.php', ['project' => '1', 'title' => $t200, 'description' => 'len probe',
    'severity' => 'Low', 'priority' => 'Low', 'csrf' => $c]);
preg_match('#id=(\d+)#', $h['location'] ?? '', $mm);
$lid = (int)($mm[1] ?? 0);
$len = $lid ? (int)q1('SELECT CHAR_LENGTH(title) FROM defects WHERE defect_id=?', [$lid]) : 0;
t('TC-26 200-char title accepted at exactly 200', $lid > 0 && $len === 200, "id=$lid len=$len");

/* TC-29 environment 200 ok / 201 rejected */
$c = csrf_of('/defect_new.php');
[$st, $h] = http('POST', '/defect_new.php', ['project' => '1', 'title' => 'Env boundary probe', 'description' => 'd',
    'environment' => str_repeat('E', 200), 'severity' => 'Low', 'priority' => 'Low', 'csrf' => $c]);
preg_match('#id=(\d+)#', $h['location'] ?? '', $mm);
$eid = (int)($mm[1] ?? 0);
$elen = $eid ? (int)q1('SELECT CHAR_LENGTH(environment) FROM defects WHERE defect_id=?', [$eid]) : 0;
t('TC-29a environment 200 chars accepted', $eid > 0 && $elen === 200, "len=$elen");
$c = csrf_of('/defect_new.php');
[, , $b] = http('POST', '/defect_new.php', ['project' => '1', 'title' => 'Env boundary probe', 'description' => 'd',
    'environment' => str_repeat('E', 201), 'severity' => 'Low', 'priority' => 'Low', 'csrf' => $c]);
t('TC-29b environment 201 chars rejected', str_contains($b, 'Environment must be 200 characters or fewer'), 'no message');

/* TC-31 over-long text rejected with readable messages */
$c = csrf_of('/defect_new.php');
[, , $b] = http('POST', '/defect_new.php', ['project' => '1', 'title' => 'Long text probe', 'description' => str_repeat('D', 6000),
    'severity' => 'Low', 'priority' => 'Low', 'csrf' => $c]);
t('TC-31a 6000-char description rejected', str_contains($b, 'Description is too long (max 5000 characters)'), 'no message');
$c = csrf_of('/defect.php?id=4');
[, , $b] = http('POST', '/defect.php?id=4', ['action' => 'comment', 'body' => str_repeat('C', 2500), 'csrf' => $c]);
t('TC-31b 2500-char comment rejected', str_contains($b, 'Comments are limited to 2000 characters'), 'no message');
login('omar@bugtrail.local');
$c = csrf_of('/defect.php?id=3');   // In Progress, assignee Omar
[, , $b] = http('POST', '/defect.php?id=3', ['action' => 'fix', 'summary' => str_repeat('F', 6000), 'version_reference' => 'b1', 'csrf' => $c]);
t('TC-31c 6000-char fix summary rejected', str_contains($b, 'Fix summary is limited to 5000 characters'), 'no message');

/* TC-22 empty comment rejected (accepted comment already in web suite) */
login('rafi@bugtrail.local');
$c = csrf_of('/defect.php?id=4');
[, , $b] = http('POST', '/defect.php?id=4', ['action' => 'comment', 'body' => '', 'csrf' => $c]);
t('TC-22b empty comment rejected', str_contains($b, 'Write something before posting'), 'no message');

/* TC-21 reporter edits own New defect, loses the right after triage */
$c = csrf_of('/defect_new.php');
[$st, $h] = http('POST', '/defect_new.php', ['project' => '1', 'title' => 'Edit rights probe', 'description' => 'd',
    'severity' => 'Low', 'priority' => 'Low', 'csrf' => $c]);
preg_match('#id=(\d+)#', $h['location'] ?? '', $mm);
$rid = (int)($mm[1] ?? 0);
$c = csrf_of("/defect.php?id=$rid");
[$st, $h] = http('POST', "/defect.php?id=$rid", ['action' => 'edit', 'title' => 'Edit rights probe v2', 'description' => 'd2', 'csrf' => $c]);
$edited = $rid ? (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=? AND event_type=\'edited\'', [$rid]) : 0;
$titleNow = $rid ? q1('SELECT title FROM defects WHERE defect_id=?', [$rid]) : '';
t('TC-21a reporter edits own New defect (302 + row + 1 history row)',
    $rid > 0 && $st === 302 && $edited === 1 && $titleNow === 'Edit rights probe v2', "id=$rid st=$st edited=$edited title=$titleNow");
login('manager@bugtrail.local');
$c = csrf_of("/defect.php?id=$rid");
[, , $b] = http('POST', "/defect.php?id=$rid", ['action' => 'triage', 'severity' => 'Low', 'priority' => 'Low',
    'assignee' => '3', 'component' => '', 'target_release' => '', 'csrf' => $c]);
$stR = q1('SELECT status FROM defects WHERE defect_id=?', [$rid]);
t('TC-21b manager triage assigns Omar', $stR === 'Assigned', "status=$stR");
login('rafi@bugtrail.local');
$c = csrf_of("/defect.php?id=$rid");
[, , $b] = http('POST', "/defect.php?id=$rid", ['action' => 'edit', 'title' => 'Edit rights probe v3', 'description' => 'd3', 'csrf' => $c]);
t('TC-21c reporter edit rejected after triage', str_contains($b, 'You may not edit this defect'), 'still editable');

/* TC-19 duplicate component rejected (create already in web suite) */
login('manager@bugtrail.local');
$c = csrf_of('/projects.php');
[, , $b] = http('POST', '/projects.php', ['action' => 'component', 'project' => (string)$q4, 'name' => 'CompQ4', 'csrf' => $c]);
t('TC-19b duplicate component rejected', str_contains($b, 'That component already exists in the project'), 'no message');

/* TC-24/TC-25 project key boundaries */
$c = csrf_of('/projects.php');
[$st, $h] = http('POST', '/projects.php', ['action' => 'project', 'project_key' => 'ABCD123456', 'name' => 'Boundary Ten (TEST)', 'csrf' => $c]);
$klen = (int)q1('SELECT CHAR_LENGTH(project_key) FROM projects WHERE project_key=\'ABCD123456\'');
t('TC-24 10-char project key accepted at exactly 10', $st === 302 && $klen === 10, "status=$st len=$klen");
$c = csrf_of('/projects.php');
[$st, $h] = http('POST', '/projects.php', ['action' => 'project', 'project_key' => 'ab2', 'name' => 'Lower (TEST)', 'csrf' => $c]);
$ab2 = (int)q1('SELECT COUNT(*) FROM projects WHERE project_key=\'AB2\'');
t('TC-25b lowercase key normalised to AB2 and accepted (strtoupper by design)',
    $st === 302 && $ab2 === 1, "st=$st rows=$ab2");

/* TC-13 release in a project the PM does not belong to */
$c = csrf_of('/projects.php');
[$st] = http('POST', '/projects.php', ['action' => 'project', 'project_key' => 'X2', 'name' => 'Not owned (TEST)', 'csrf' => $c]);
$x2 = (int)q1('SELECT project_id FROM projects WHERE project_key=\'X2\'');
login('admin@bugtrail.local');
$c = csrf_of('/admin.php');
http('POST', '/admin.php', ['action' => 'unmember', 'user_id' => '2', 'project' => (string)$x2, 'csrf' => $c]);
login('manager@bugtrail.local');
$c = csrf_of('/releases.php');
[, , $b] = http('POST', '/releases.php', ['action' => 'create', 'project' => (string)$x2, 'version' => '0.1.0', 'csrf' => $c]);
$rel = (int)q1('SELECT COUNT(*) FROM releases WHERE project_id=?', [$x2]);
t('TC-13 release in not-owned project rejected, no row',
    str_contains($b, 'Choose one of your projects') && $rel === 0, "rows=$rel");

/* TC-20 release lifecycle: create, blocked release (CP 1.1.0 has 2 H/C blockers), force, lock */
$c = csrf_of('/releases.php');
[$st] = http('POST', '/releases.php', ['action' => 'create', 'project' => '1', 'version' => '9.9.0', 'csrf' => $c]);
$r99 = (int)q1('SELECT release_id FROM releases WHERE project_id=1 AND version=\'9.9.0\'');
$st99 = q1('SELECT CONCAT(status, \'|\', released_at IS NULL) FROM releases WHERE release_id=?', [$r99]);
t('TC-20a create 9.9.0 Planned, released_at NULL', $st === 302 && $st99 === 'Planned|1', "release=$r99 state=$st99");
$c = csrf_of('/releases.php');
$blk = (int)q1('SELECT unresolved_high_critical FROM v_release_readiness WHERE release_id=2');
[, , $b] = http('POST', '/releases.php', ['action' => 'status', 'release_id' => '2', 'status' => 'Released', 'csrf' => $c]);
t("TC-20b releasing CP 1.1.0 blocked ($blk unresolved High/Critical)",
    str_contains($b, "still has $blk unresolved High/Critical") && q1('SELECT status FROM releases WHERE release_id=2') === 'In QA',
    'no blocker message');
[, , $b] = http('POST', '/releases.php', ['action' => 'status', 'release_id' => '2', 'status' => 'Released', 'force' => '1', 'csrf' => $c]);
$st2 = q1('SELECT CONCAT(status, \'|\', released_at IS NOT NULL) FROM releases WHERE release_id=2');
t('TC-20c override releases 1.1.0 with released_at', $st2 === 'Released|1', "state=$st2");
[, , $b] = http('POST', '/releases.php', ['action' => 'status', 'release_id' => '2', 'status' => 'Planned', 'csrf' => $c]);
t('TC-20d released version is locked', str_contains($b, 'A released version cannot change status'), 'not locked');

/* TC-49 releases page counts equal v_release_readiness */
[, , $b] = http('GET', '/releases.php');
$ok49 = true;
foreach ($db->query('SELECT release_id, targeted_defects, unresolved_high_critical FROM v_release_readiness ORDER BY release_id') as $r) {
    $ok49 = $ok49 && substr_count($b, '>' . (int)$r['targeted_defects'] . '<') > 0
                   && substr_count($b, '>' . (int)$r['unresolved_high_critical'] . '<') > 0;
}
t('TC-49 releases page renders v_release_readiness counts', $ok49, 'page/SQL mismatch');

/* TC-50 triage history precision on BT-000017 (post exactly the current row first) */
$seed17 = $db->query('SELECT severity, priority, assignee_id, component_id, target_release_id FROM defects WHERE defect_id=17')->fetch(PDO::FETCH_ASSOC);
$cur = fn($v) => $v === null ? '' : (string)(int)$v;
$hist17 = (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=17');
$c = csrf_of('/defect.php?id=17');
[, , $b] = http('POST', '/defect.php?id=17', ['action' => 'triage',
    'severity' => $seed17['severity'], 'priority' => $seed17['priority'],
    'assignee' => $cur($seed17['assignee_id']), 'component' => $cur($seed17['component_id']),
    'target_release' => $cur($seed17['target_release_id']), 'csrf' => $c]);
$hist17b = (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=17');
t('TC-50a unchanged triage save writes no history', $hist17b === $hist17, "before=$hist17 after=$hist17b");
$newPri = $seed17['priority'] === 'High' ? 'Low' : 'High';
[, , $b] = http('POST', '/defect.php?id=17', ['action' => 'triage',
    'severity' => $seed17['severity'], 'priority' => $newPri,
    'assignee' => $cur($seed17['assignee_id']), 'component' => $cur($seed17['component_id']),
    'target_release' => $cur($seed17['target_release_id']), 'csrf' => $c]);
$delta = (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=17') - $hist17b;
t('TC-50b priority-only change writes exactly one row', $delta === 1
    && (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=17 AND event_type=\'priority_change\' AND created_at > NOW() - INTERVAL 1 MINUTE') === 1,
    "delta=$delta");

/* TC-42 illegal manual transitions */
login('omar@bugtrail.local');       // defect 7 In Progress after TC-43 ran in web suite? No: suite used its own Q4 defect. 7 is still Ready for QA.
$c = csrf_of('/defect.php?id=7');
$h7 = (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=7');
[, , $b] = http('POST', '/defect.php?id=7', ['action' => 'transition', 'to' => 'Closed', 'note' => 'x', 'csrf' => $c]);
t('TC-42a developer cannot jump Ready-for-QA -> Closed (invalid transition)',
    str_contains($b, 'Invalid transition') && q1('SELECT status FROM defects WHERE defect_id=7') === 'Ready for QA', 'accepted?');
login('qa@bugtrail.local');
$c = csrf_of('/defect.php?id=7');
[, , $b] = http('POST', '/defect.php?id=7', ['action' => 'transition', 'to' => 'Verified', 'note' => 'x', 'csrf' => $c]);
t('TC-42b QA cannot hand-verify (only a QA run can)',
    str_contains($b, 'can only happen by recording a QA test run') && q1('SELECT status FROM defects WHERE defect_id=7') === 'Ready for QA', 'accepted?');
t('TC-42c rejected moves wrote no history rows', (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=7') === $h7, 'history grew');

/* TC-43 QA Fail returns Ready-for-QA defect to development (BT-000007, fix -> Failed) */
$c = csrf_of('/qa.php?tab=run');
[, , $b] = http('POST', '/qa.php', ['action' => 'run', 'test_case' => '1', 'defect' => '7',
    'result' => 'Fail', 'build' => 'v9.9.9-b7', 'actual' => 'still broken (probe)', 'csrf' => $c]);
$st7 = q1('SELECT status FROM defects WHERE defect_id=7');
$fx7 = q1('SELECT status FROM fix_attempts WHERE defect_id=7 ORDER BY fix_id DESC LIMIT 1');
t('TC-43 QA Fail -> In Progress + latest fix Failed',
    $st7 === 'In Progress' && $fx7 === 'Failed', "status=$st7 fix=$fx7");

/* TC-44 failed QA run reopens a closed defect (BT-000001) */
$c = csrf_of('/qa.php?tab=run');
[, , $b] = http('POST', '/qa.php', ['action' => 'run', 'test_case' => '1', 'defect' => '1',
    'result' => 'Fail', 'build' => 'v1.0.1', 'actual' => 'regressed (probe)', 'csrf' => $c]);
$row1 = $db->query('SELECT status, reopen_count, closed_at FROM defects WHERE defect_id=1')->fetch(PDO::FETCH_ASSOC);
t('TC-44 closed defect reopened by failed QA run',
    $row1['status'] === 'Reopened' && (int)$row1['reopen_count'] === 1 && $row1['closed_at'] === null,
    json_encode($row1));

/* TC-45 QA Pass on non-Ready defect changes nothing (BT-000002 Reopened) */
$c = csrf_of('/qa.php?tab=run');
$h2 = (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=2 AND event_type=\'status_change\'');
[$st] = http('POST', '/qa.php', ['action' => 'run', 'test_case' => '1', 'defect' => '2',
    'result' => 'Pass', 'build' => 'b', 'actual' => '', 'csrf' => $c]);
t('TC-45 Pass on Reopened defect leaves status unchanged (run stored, no status_change)',
    $st === 302 && q1('SELECT status FROM defects WHERE defect_id=2') === 'Reopened'
    && (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=2 AND event_type=\'status_change\'') === $h2
    && (int)q1('SELECT COUNT(*) FROM test_runs WHERE defect_id=2 AND result=\'Pass\' AND build_reference=\'b\'') >= 1, 'changed');

/* TC-46 manual reopen needs a note (BT-000009 Closed) */
login('manager@bugtrail.local');
$c = csrf_of('/defect.php?id=9');
[, , $b] = http('POST', '/defect.php?id=9', ['action' => 'transition', 'to' => 'Reopened', 'note' => '', 'csrf' => $c]);
t('TC-46a reopen without note rejected', str_contains($b, 'note explaining why the defect is reopened is required'), 'accepted');
[, , $b] = http('POST', '/defect.php?id=9', ['action' => 'transition', 'to' => 'Reopened', 'note' => 'customer hit it again (probe)', 'csrf' => $c]);
$row9 = $db->query('SELECT status, reopen_count, closed_at FROM defects WHERE defect_id=9')->fetch(PDO::FETCH_ASSOC);
t('TC-46b reopen with note succeeds',
    $row9['status'] === 'Reopened' && (int)$row9['reopen_count'] === 1 && $row9['closed_at'] === null, json_encode($row9));

/* TC-47 justified outcome needs a note (BT-000004 New -> Duplicate) */
$c = csrf_of('/defect.php?id=4');
[, , $b] = http('POST', '/defect.php?id=4', ['action' => 'transition', 'to' => 'Duplicate', 'note' => '', 'csrf' => $c]);
t('TC-47a Duplicate without note rejected', str_contains($b, 'justification note is required'), 'accepted');
[, , $b] = http('POST', '/defect.php?id=4', ['action' => 'transition', 'to' => 'Duplicate', 'note' => 'same as BT-000006 (probe)', 'csrf' => $c]);
$row4 = $db->query('SELECT status, closed_at FROM defects WHERE defect_id=4')->fetch(PDO::FETCH_ASSOC);
t('TC-47b Duplicate with note sets closed_at',
    $row4['status'] === 'Duplicate' && $row4['closed_at'] !== null, json_encode($row4));

/* TC-48 mark escaped into a released version (BT-000006, CP 1.0.0) */
$c = csrf_of('/defect.php?id=6');
[, , $b] = http('POST', '/defect.php?id=6', ['action' => 'escape', 'release' => '1', 'note' => 'found in production (probe)', 'csrf' => $c]);
$row6 = $db->query('SELECT is_escaped, discovered_release_id FROM defects WHERE defect_id=6')->fetch(PDO::FETCH_ASSOC);
$escH = (int)q1('SELECT COUNT(*) FROM defect_history WHERE defect_id=6 AND event_type=\'escaped\'');
t('TC-48 escape marks defect with release + history',
    (int)$row6['is_escaped'] === 1 && (int)$row6['discovered_release_id'] === 1 && $escH >= 1, json_encode($row6));

/* TC-30 QA test-case title boundary */
login('qa@bugtrail.local');
$c = csrf_of('/qa.php?tab=cases');
[$st] = http('POST', '/qa.php', ['action' => 'new_case', 'project' => '1', 'component' => '',
    'title' => str_repeat('Q', 200), 'steps' => 's', 'expected' => 'e', 'csrf' => $c]);
$tcl = (int)q1('SELECT MAX(CHAR_LENGTH(title)) FROM test_cases WHERE title LIKE \'' . str_repeat('Q', 200) . '\'');
t('TC-30a 200-char test-case title accepted', $st === 302 && $tcl === 200, "status=$st len=$tcl");
$c = csrf_of('/qa.php?tab=cases');
[, , $b] = http('POST', '/qa.php', ['action' => 'new_case', 'project' => '1', 'component' => '',
    'title' => str_repeat('Q', 201), 'steps' => 's', 'expected' => 'e', 'csrf' => $c]);
t('TC-30b 201-char test-case title rejected', str_contains($b, 'Title must be 200 characters or fewer'), 'no message');

/* TC-51 audit filters (admin-only 403 is asserted by the web suite) */
login('admin@bugtrail.local');
[, , $b] = http('GET', '/admin.php?key=BT-000002');
preg_match_all('#defect\.php\?id=\d+">(BT-\d{6})</a>#', $b, $mm);   // key column links only
$only2 = $mm[1] ? array_values(array_unique($mm[1])) : [];
t('TC-51 audit filter by defect key narrows rows', in_array('BT-000002', $only2, true) && count($only2) === 1, json_encode($only2));

/* TC-23/TC-08 deactivate keeps history; deactivated user cannot sign in; no self-deactivate */
$h7a = (int)q1('SELECT COUNT(*) FROM defect_history WHERE actor_id=7');
$c = csrf_of('/admin.php');
[, , $b] = http('POST', '/admin.php', ['action' => 'toggle', 'user_id' => '7', 'csrf' => $c]);
$act = (int)q1('SELECT is_active FROM users WHERE user_id=7');
[, , $b] = login('sara@bugtrail.local');
t('TC-08 deactivated user cannot sign in (generic error)',
    $act === 0 && str_contains($b, 'Email or password is incorrect'), "is_active=$act");
login('admin@bugtrail.local');                     // re-authenticate: the sara attempt replaced the session
$c = csrf_of('/admin.php');
[, , $b] = http('POST', '/admin.php', ['action' => 'toggle', 'user_id' => '1', 'csrf' => $c]);
t('TC-23a self-deactivation rejected', str_contains($b, 'cannot deactivate your own account') && (int)q1('SELECT is_active FROM users WHERE user_id=1') === 1, 'self toggle accepted');
http('POST', '/admin.php', ['action' => 'toggle', 'user_id' => '7', 'csrf' => csrf_of('/admin.php')]);
t('TC-23b deactivate/reactivate keeps audit rows, ends active',
    (int)q1('SELECT COUNT(*) FROM defect_history WHERE actor_id=7') === $h7a && (int)q1('SELECT is_active FROM users WHERE user_id=7') === 1, 'history changed');

/* TC-03 admin UI reset restores pristine seed (LAST mutator) */
$c = csrf_of('/admin.php');
[$stR3] = http('POST', '/admin.php', ['action' => 'reset', 'confirm' => 'RESET', 'csrf' => $c]);
[, , $b3] = http('GET', '/admin.php');
$counts = $db->query('SELECT (SELECT COUNT(*) FROM users) u, (SELECT COUNT(*) FROM projects) p, (SELECT COUNT(*) FROM defects) d, (SELECT COUNT(*) FROM project_members) m')->fetch(PDO::FETCH_ASSOC);
t('TC-03 admin reset restores seed (7 users / 3 projects / 17 defects / 13 members)',
    $stR3 === 302 && str_contains($b3, 'Demo data reset')
    && (int)$counts['u'] === 7 && (int)$counts['p'] === 3 && (int)$counts['d'] === 17 && (int)$counts['m'] === 13,
    json_encode($counts));

echo "\n==== $PASS passed, $FAIL failed ====\n";
foreach ($FAILED as $f) { echo '  FAIL: ', $f, "\n"; }
exit($FAIL ? 1 : 0);
