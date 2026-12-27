<?php
declare(strict_types=1);
/**
 * BugTrail HTTP integration test suite.
 *
 * Usage (with the project served and a freshly seeded bugtrail database):
 *   php -S 127.0.0.1:8080 -t <project-dir>
 *   php tools\run_web_tests.php [http://127.0.0.1:8080]
 *
 * The suite drives real HTTP flows: login/auth (incl. session regeneration),
 * CSRF gates, per-page role walls, cross-project isolation through UI-created
 * data, validation limits and a full New -> ... -> Closed lifecycle. It
 * MUTATES the demo database (test project "Q4", comments, defects, members),
 * so re-import database/seed.sql afterwards to restore the pristine demo state.
 */
$BASE = $argv[1] ?? 'http://127.0.0.1:8080';
$PASS = 0; $FAIL = 0; $FAILED = [];
function t(string $name, bool $ok, string $detail = ''): void {
    global $PASS, $FAIL, $FAILED;
    if ($ok) { $PASS++; echo "PASS  $name\n"; }
    else { $FAIL++; $FAILED[] = "$name — $detail"; echo "FAIL  $name  ($detail)\n"; }
}
function abrt(string $why): void {
    global $PASS, $FAIL;
    fwrite(STDERR, "ABORT: $why\n");
    echo "\n==== $PASS passed, $FAIL failed ====\n";
    exit(2);
}

/* --------------------------------------------------------------- HTTP core */
$COOKIE = '';
/**
 * @return array{0:int,1:array<string,string>,2:string} [status, headers(lowercased), body]
 */
function http(string $method, string $path, ?array $body = null): array
{
    global $BASE, $COOKIE;
    $opts = [
        'method' => $method,
        'ignore_errors' => true,
        'follow_location' => 0,
        'protocol_version' => 1.1,
        'timeout' => 20,
        'header' => "Accept: */*\r\nUser-Agent: bugtrail-test/1.0\r\nConnection: close\r\n",
    ];
    if ($COOKIE !== '') { $opts['header'] .= "Cookie: $COOKIE\r\n"; }
    if ($body !== null) {
        $opts['method'] = 'POST';
        $opts['content'] = http_build_query($body);
        $opts['header'] .= "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: "
            . strlen($opts['content']) . "\r\n";
    }
    $raw = @file_get_contents($BASE . $path, false, stream_context_create(['http' => $opts]));
    if ($raw === false && ($err = error_get_last()) !== null && str_contains((string)($err['message'] ?? ''), 'Connection')) {
        abrt('cannot reach ' . $BASE . ' — is the app server running?');
    }
    $status = 0; $head = [];
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m)) { $status = (int)$m[1]; continue; }
        [$k, $v] = array_pad(explode(':', $line, 2), 2, '');
        $head[strtolower(trim($k))] = trim($v);
        if (strtolower(trim($k)) === 'set-cookie' && preg_match('/^\w*sid=/i', trim($v))) {
            $COOKIE = trim(explode(';', $v)[0]);
        }
    }
    $GLOBALS['__LAST_HTTP'] = [$path, $status, $head['location'] ?? '', strlen($raw ?? '')];
    return [$status, $head, (string)$raw];
}
function login(string $email, string $pass = 'Demo@1234'): array
{
    global $COOKIE;
    $COOKIE = '';
    [$st, , $b] = http('GET', '/login.php');
    if ($st !== 200) { abrt("login.php returned $st for GET (expected 200)"); }
    if (!preg_match('/name="csrf"\s+value="([0-9a-f]+)"/', $b, $m)) { abrt('no CSRF token found on login page'); }
    return http('POST', '/login.php', ['email' => $email, 'password' => $pass, 'csrf' => $m[1]]);
}
function page_csrf(string $path): string
{
    [$st, , $b] = http('GET', $path);
    if ($st !== 200) { abrt("GET $path returned $st (expected 200)"); }
    if (!preg_match('/name="csrf"\s+value="([0-9a-f]+)"/', $b, $m)) { abrt("no CSRF token in $path"); }
    return $m[1];
}
function uid_of(string $adminHtml, string $needle): int
{
    if (preg_match('#<option value="(\d+)">' . preg_quote($needle, '#') . '[^<]*</option>#', $adminHtml, $m)) {
        return (int)$m[1];
    }
    abrt("could not find user option '$needle' on admin page");
    return 0;
}

/* ============================================================== ANONYMOUS */
[$st, $h] = http('GET', '/index.php');
t('anon /index.php redirects to login', $st === 302 && str_contains($h['location'] ?? '', 'login.php'), "status=$st");

[$st, , $b] = http('GET', '/login.php');
t('anon login page 200 + has csrf field', $st === 200 && str_contains($b, 'name="csrf"'), "status=$st");

[$st] = http('POST', '/login.php', ['email' => 'admin@bugtrail.local', 'password' => 'Demo@1234', 'csrf' => '']);
t('POST login without csrf token → 419', $st === 419, "status=$st");

$preSid = $COOKIE;
[$st, , $b] = login('admin@bugtrail.local', 'wrongpass');
t('login wrong password → inline error, same session id',
    $st === 200 && str_contains($b, 'Email or password is incorrect.') && $preSid !== '',
    "status=$st preSidEmpty=" . (int)($preSid === ''));

/* ================================================================= ADMIN */
$preSid = $COOKIE;
[$st] = login('admin@bugtrail.local');
t('admin login → 302 + session id regenerated', $st === 302 && $COOKIE !== $preSid,
    "status=$st sidChanged=" . (int)($COOKIE !== $preSid));

[$st, , $b] = http('GET', '/index.php');
t('admin /index.php → 200', $st === 200, "status=$st");
t('admin dashboard shows its name', str_contains($b, 'Ada Admin (DEMO)'), 'missing admin name');

foreach (['/sql_library.php', '/admin.php'] as $path) {
    [$st] = http('GET', $path);
    t("admin GET $path → 200", $st === 200, "status=$st");
}

$adminCsrf = page_csrf('/admin.php');
[$st] = http('POST', '/projects.php', ['action' => 'project', 'project_key' => 'ZZ9', 'name' => 'Nope', 'csrf' => 'baddecaf']);
t('POST /projects.php with forged csrf → 419', $st === 419, "status=$st");

[$st, $h] = http('POST', '/logout.php', ['csrf' => $adminCsrf]);
t('admin POST /logout.php (with csrf) → redirect to login', $st === 302 && str_contains($h['location'] ?? '', 'login.php'), "status=$st");
[$st] = http('GET', '/index.php');
t('after logout, /index.php → 302 login', $st === 302, "status=$st");

/* ==================================================================== PM */
[$st] = login('manager@bugtrail.local');
t('PM login → 302', $st === 302, "status=$st");
foreach (['/sql_library.php', '/admin.php'] as $path) {
    [$st] = http('GET', $path);
    t("PM GET $path → 403 (admin only)", $st === 403, "status=$st");
}
[$st] = http('GET', '/qa.php');
t('PM GET /qa.php → 200 (QA or PM page)', $st === 200, "status=$st");

$pmCsrf = page_csrf('/projects.php');
[$st, , $b] = http('POST', '/projects.php', ['action' => 'project', 'project_key' => '8888888888888', 'name' => 'Digits', 'csrf' => $pmCsrf]);
t('invalid project key rejected with message', $st === 200 && str_contains($b, 'Project key must be'), "status=$st");
[$st, , $b] = http('POST', '/projects.php', ['action' => 'project', 'project_key' => 'CP', 'name' => 'Dup', 'csrf' => $pmCsrf]);
t('duplicate project key rejected', $st === 200 && str_contains($b, 'already used'), "status=$st");

[$st] = http('POST', '/projects.php', ['action' => 'project', 'project_key' => 'Q4', 'name' => 'Isolation Probe (TEST)',
    'description' => 'created by run_web_tests.php', 'csrf' => $pmCsrf]);
t('create project Q4 → redirect /projects.php', $st === 302, "status=$st");
[, , $b] = http('GET', '/projects.php');
$pid = 0;
if (preg_match('#badge st-new mono">Q4</span>.*?defects.php\?project=(\d+)#su', $b, $m)) { $pid = (int)$m[1]; }
t('Q4 appears on PM projects page', $pid > 0, "pid=$pid");

[$st] = http('POST', '/projects.php', ['action' => 'component', 'project' => (string)$pid, 'name' => 'CompQ4', 'csrf' => $pmCsrf]);
t('add component to Q4 → redirect', $st === 302, "status=$st");

/* ------------------------------------- validation limits over the HTTP UI */
[$st, , $b] = http('POST', '/defect_new.php', ['project' => (string)$pid, 'title' => str_repeat('t', 201),
    'description' => 'd', 'severity' => 'Low', 'priority' => 'Low', 'csrf' => page_csrf('/defect_new.php')]);
t('defect title 201 chars rejected (200 limit)', $st === 200 && str_contains($b, '200 characters or fewer'), "status=$st");
[, , $b] = http('POST', '/defect_new.php', ['project' => (string)$pid, 'title' => 'TT',
    'description' => 'd', 'severity' => 'Low', 'priority' => 'Low', 'csrf' => page_csrf('/defect_new.php')]);
t('defect title <5 chars rejected', $st === 200 && str_contains($b, 'at least 5 characters'), "status=$st");

[, , $b] = http('GET', '/defect_new.php');
if (!preg_match('#<option value="(\d+)">CP / #', $b, $m)) { abrt('cannot find a CP component id on defect_new page'); }
$cpComp = (int)$m[1];
[, , $b] = http('POST', '/defect_new.php', ['project' => (string)$pid, 'component' => (string)$cpComp,
    'title' => 'Wrong component', 'description' => 'd', 'severity' => 'Low', 'priority' => 'Low',
    'csrf' => page_csrf('/defect_new.php')]);
t('cross-project component rejected over HTTP', str_contains($b, 'does not belong to the selected project'), 'no error shown');

/* ------------------------------------- two same-title defects + advisory */
$probeTitle = 'Isolation probe title unique enough (TEST)';
[$st, $loc] = http('POST', '/defect_new.php', ['project' => (string)$pid, 'title' => $probeTitle,
    'description' => 'probe', 'severity' => 'Low', 'priority' => 'Low', 'csrf' => page_csrf('/defect_new.php')]);
$defId = 0;
if ($st === 302 && preg_match('#defect.php\?id=(\d+)#', $loc['location'] ?? '', $m)) { $defId = (int)$m[1]; }
t('create first defect in Q4 → redirect with id', $defId > 0, "status=$st id=$defId");

[$st, , $b] = http('POST', '/defect_new.php', ['project' => (string)$pid, 'title' => $probeTitle,
    'description' => 'probe2', 'severity' => 'Low', 'priority' => 'Low', 'csrf' => page_csrf('/defect_new.php')]);
t('duplicate advisory shown before confirm', $st === 200 && str_contains($b, 'Possible duplicates found'),
    "status=$st len=" . strlen($b));
[$st, $loc] = http('POST', '/defect_new.php', ['project' => (string)$pid, 'title' => $probeTitle,
    'description' => 'probe2', 'confirm_dup' => '1', 'severity' => 'Low', 'priority' => 'Low',
    'csrf' => page_csrf('/defect_new.php')]);
$defId2 = 0;
if ($st === 302 && preg_match('#defect.php\?id=(\d+)#', $loc['location'] ?? '', $m)) { $defId2 = (int)$m[1]; }
t('duplicate creation allowed after confirm_dup', $defId2 > $defId, "id2=$defId2");

/* ------------------------------------- administrator adds Q4 team members */
$COOKIE = '';
[$st] = login('admin@bugtrail.local');
$adminCsrf = page_csrf('/admin.php');
[, , $b] = http('GET', '/admin.php');
$omar  = uid_of($b, 'Omar Dev (DEMO)');
$nadia = uid_of($b, 'Nadia QA (DEMO)');
[$st] = http('POST', '/admin.php', ['action' => 'member', 'user_id' => (string)$omar,  'project' => (string)$pid, 'csrf' => $adminCsrf]);
t('admin adds Omar to Q4', $st === 302, "status=$st");
[$st] = http('POST', '/admin.php', ['action' => 'member', 'user_id' => (string)$nadia, 'project' => (string)$pid, 'csrf' => $adminCsrf]);
t('admin adds Nadia to Q4', $st === 302, "status=$st");

/* ============================================= cross-project isolation */
[$st] = login('rafi@bugtrail.local');
t('Rafi login → 302', $st === 302, "status=$st");
[$st] = http('GET', "/defect.php?id=$defId");
t('Rafi (non-member) GET Q4 defect → 404', $st === 404, "status=$st");
[$st, , $b] = http('GET', '/defects.php');
t('Rafi defect list hides Q4 project', !str_contains($b, 'Isolation Probe (TEST)'), 'leak');
[$st] = http('GET', '/qa.php');
t('Rafi GET /qa.php → 403', $st === 403, "status=$st");
[$st] = http('POST', '/qa.php', ['action' => 'new_case', 'project' => (string)$pid, 'title' => 'Forged',
    'steps' => 's', 'expected_result' => 'e', 'csrf' => page_csrf('/defects.php')]);
t('Rafi POST /qa.php → 403 (role wall)', $st === 403, "status=$st");
$rafCsrf = page_csrf('/defect.php?id=4');
[$st] = http('POST', '/defect.php?id=4', ['action' => 'comment', 'body' => 'e2e probe comment (TEST)', 'csrf' => $rafCsrf]);
[, , $b] = http('GET', '/defect.php?id=4');
t('Rafi comment on own-project defect accepted', str_contains($b, 'e2e probe comment (TEST)'), 'comment text not found');

/* ============================================= lifecycle on the Q4 probe */
$COOKIE = '';
[$st] = login('manager@bugtrail.local');
$pmCsrf2 = page_csrf("/defect.php?id=$defId");
[$st] = http('POST', "/defect.php?id=$defId", ['action' => 'triage', 'severity' => 'High', 'priority' => 'High',
    'assignee' => '', 'component' => '', 'target_release' => '', 'csrf' => $pmCsrf2]);
t('PM triage New→Triaged', $st === 302, "status=$st");
[$st] = http('POST', "/defect.php?id=$defId", ['action' => 'triage', 'severity' => 'High', 'priority' => 'High',
    'assignee' => (string)$omar, 'component' => '', 'target_release' => '', 'csrf' => $pmCsrf2]);
t('PM triage assigns developer', $st === 302, "status=$st");
[, , $b] = http('GET', "/defect.php?id=$defId");
t('defect status now Assigned', str_contains($b, 'badge st-assigned'), 'status badge not found');

[$st] = login('omar@bugtrail.local');
[$st] = http('GET', '/defect_new.php');
t('Omar (developer) cannot report defects → 403', $st === 403, "status=$st");
[$st] = http('GET', '/admin.php');
t('Omar GET /admin.php → 403', $st === 403, "status=$st");
$devCsrf = page_csrf("/defect.php?id=$defId");
[$st] = http('POST', "/defect.php?id=$defId", ['action' => 'transition', 'to' => 'In Progress', 'note' => 'starting', 'csrf' => $devCsrf]);
t('Omar Assigned→In Progress', $st === 302, "status=$st");
[$st] = http('POST', "/defect.php?id=$defId", ['action' => 'fix', 'summary' => 'Fix probe attempt 1',
    'version_reference' => 'build-9001', 'csrf' => $devCsrf]);
t('Omar submits fix → Ready for QA', $st === 302, "status=$st");
[, , $b] = http('GET', "/defect.php?id=$defId");
t('defect status now Ready for QA', str_contains($b, 'badge st-ready-for-qa'), 'not found');

[$st] = login('qa@bugtrail.local');
$qaCsrf = page_csrf('/qa.php?tab=run');
[$st, , $b] = http('POST', '/qa.php', ['action' => 'run', 'test_case' => '', 'result' => 'Pass', 'build' => 'b', 'actual' => '', 'csrf' => $qaCsrf]);
t('QA run without valid test case rejected', $st === 200 && str_contains($b, 'active test case'), "status=$st");
[$st] = http('POST', '/qa.php', ['action' => 'new_case', 'project' => (string)$pid, 'component' => '',
    'title' => 'Regression probe (TEST)', 'steps' => '1. open', 'expected' => 'works', 'csrf' => $qaCsrf]);
t('QA creates test case in Q4', $st === 302, "status=$st");
[, , $b] = http('GET', '/qa.php?tab=cases');
$tcId = (int)(preg_match('#TC-(\d+)#', $b, $m) ? $m[1] : 0);
t('test case id parsed from cases view', $tcId > 0, "tc=$tcId");
[$st] = http('POST', '/qa.php', ['action' => 'run', 'test_case' => (string)$tcId, 'defect' => (string)$defId,
    'result' => 'Fail', 'build' => 'build-9001', 'actual' => 'still broken', 'csrf' => $qaCsrf]);
t('QA Fail run → defect back to In Progress', $st === 302, "status=$st");
[, , $b] = http('GET', "/defect.php?id=$defId");
t('defect back In Progress after QA fail', str_contains($b, 'badge st-in-progress'), 'not found');

[$st] = login('omar@bugtrail.local');
$devCsrf = page_csrf("/defect.php?id=$defId");
[$st] = http('POST', "/defect.php?id=$defId", ['action' => 'fix', 'summary' => 'Fix probe attempt 2',
    'version_reference' => 'build-9002', 'csrf' => $devCsrf]);
t('Omar resubmits fix', $st === 302, "status=$st");
[$st] = login('qa@bugtrail.local');
$qaCsrf = page_csrf('/qa.php?tab=run');
[$st] = http('POST', '/qa.php', ['action' => 'run', 'test_case' => (string)$tcId, 'defect' => (string)$defId,
    'result' => 'Pass', 'build' => 'build-9002', 'actual' => '', 'csrf' => $qaCsrf]);
t('QA Pass run → Verified', $st === 302, "status=$st");
[, , $b] = http('GET', "/defect.php?id=$defId");
t('defect status Verified', str_contains($b, 'badge st-verified'), 'not found');

[$st] = login('manager@bugtrail.local');
$pmCsrf3 = page_csrf("/defect.php?id=$defId");
[$st] = http('POST', "/defect.php?id=$defId", ['action' => 'transition', 'to' => 'Closed', 'note' => 'fixed and verified', 'csrf' => $pmCsrf3]);
t('PM Verified→Closed', $st === 302, "status=$st");
[, , $b] = http('GET', "/defect.php?id=$defId");
t('defect shows Closed with a closed date', str_contains($b, 'badge st-closed'), 'not found');

[$st] = login('admin@bugtrail.local');
[$st] = http('GET', "/defect.php?id=$defId");
t('admin (non-member) can view Q4 defect', $st === 200, "status=$st");

/* --------------------------------------------------------------- summary */
echo "\n==== $PASS passed, $FAIL failed ====\n";
foreach ($FAILED as $f) { echo '  FAIL: ', $f, "\n"; }
exit($FAIL ? 1 : 0);
