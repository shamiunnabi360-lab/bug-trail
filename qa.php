<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/workflow.php';

$u = require_role([ROLE_QA, ROLE_PM]);
$tab = in_array(get_str('tab'), ['cases', 'run', 'history'], true) ? get_str('tab') : 'cases';
if ($tab === 'run' && $u['role'] !== ROLE_QA) { $tab = 'cases'; }
$projects = projects_map($u);
[$in, $ids] = in_clause(accessible_project_ids($u));
$old = [];
$formError = '';

/* ============================================================ POST */
if (is_post()) {
    csrf_verify();
    $old = $_POST;
    $action = post('action');
    $pdo = db();
    try {
        if ($action === 'new_case') {
            $tab = 'cases';
            $pid = post_int('project'); $cid = post_int('component');
            if ($pid === null || !can_access_project($u, $pid)) { throw new RuleException('Choose one of your projects.'); }
            if (post('title') === '' || post('steps') === '' || post('expected') === '') { throw new RuleException('Title, steps and expected result are required.'); }
            if (mb_strlen(post('title')) > 200) { throw new RuleException('Title must be 200 characters or fewer.'); }
            if (mb_strlen(post('preconditions')) > 5000 || mb_strlen(post('steps')) > 5000 || mb_strlen(post('expected')) > 5000) {
                throw new RuleException('Preconditions, steps and expected result are limited to 5000 characters each.');
            }
            if ($cid !== null && !q_val('SELECT COUNT(*) FROM components WHERE component_id = ? AND project_id = ?', [$cid, $pid])) {
                throw new RuleException('That component does not belong to the project.');
            }
            $pdo->prepare('INSERT INTO test_cases (project_id, component_id, title, preconditions, steps, expected_result, created_by) VALUES (?,?,?,?,?,?,?)')
                ->execute([$pid, $cid, post('title'), post('preconditions') ?: null, post('steps'), post('expected'), $u['user_id']]);
            flash('success', 'Test case TC-' . $pdo->lastInsertId() . ' created.');
            redirect('qa.php?tab=cases');
        }

        if ($action === 'run') {
            $tab = 'run';
            if ($u['role'] !== ROLE_QA) { throw new RuleException('Only QA Testers can record test runs.'); }
            $tcId = post_int('test_case'); $defId = post_int('defect'); $res = post('result');
            $build = post('build'); $actual = post('actual');
            if (!in_array($res, ['Pass', 'Fail', 'Blocked'], true)) { throw new RuleException('Choose Pass, Fail or Blocked.'); }
            if ($build === '' || mb_strlen($build) > 60) { throw new RuleException('Build reference is required (max 60 characters).'); }
            if ($res !== 'Pass' && $actual === '') { throw new RuleException('Describe the actual result for a Fail or Blocked run.'); }
            if (mb_strlen($actual) > 5000) { throw new RuleException('Actual result is limited to 5000 characters.'); }
            $tc = $tcId ? q_one('SELECT * FROM test_cases WHERE test_case_id = ? AND is_active = 1', [$tcId]) : null;
            if ($tc === null || !can_access_project($u, (int)$tc['project_id'])) { throw new RuleException('Choose an active test case from one of your projects.'); }

            $pdo->beginTransaction();
            $d = null; $fixId = null;
            if ($defId !== null) {
                $d = q_one('SELECT * FROM defects WHERE defect_id = ? FOR UPDATE', [$defId]);
                if ($d === null || (int)$d['project_id'] !== (int)$tc['project_id']) { throw new RuleException('The defect must belong to the same project as the test case.'); }
                $fix = q_one("SELECT fix_id FROM fix_attempts WHERE defect_id = ? ORDER BY (status = 'Submitted') DESC, submitted_at DESC, fix_id DESC LIMIT 1", [$defId]);
                $fixId = $fix['fix_id'] ?? null;
            }
            $pdo->prepare('INSERT INTO test_runs (test_case_id, defect_id, fix_id, tester_id, result, actual_result, build_reference) VALUES (?,?,?,?,?,?,?)')
                ->execute([$tcId, $defId, $fixId, $u['user_id'], $res, $actual, $build]);
            $runId = (int)$pdo->lastInsertId();
            $msg = "Test run #$runId recorded as $res.";

            if ($d !== null) {
                add_history((int)$d['defect_id'], (int)$u['user_id'], 'qa_result', null, $res, "Run #$runId ($build)" . ($actual !== '' ? ': ' . $actual : ''));
                $ready = $d['status'] === 'Ready for QA';
                if ($res === 'Pass') {
                    if ($ready) {
                        if ($fixId) { $pdo->prepare("UPDATE fix_attempts SET status = 'Passed' WHERE fix_id = ?")->execute([$fixId]); }
                        apply_transition($d, 'Verified', $u, "QA Pass (run #$runId)", 'qa');
                        $msg .= ' The defect is now Verified.';
                    } else {
                        $msg .= ' The defect was not Ready for QA, so its status is unchanged.';
                    }
                } elseif ($res === 'Fail') {
                    if ($ready || $d['status'] === 'Verified') {
                        if ($fixId) { $pdo->prepare("UPDATE fix_attempts SET status = 'Failed' WHERE fix_id = ?")->execute([$fixId]); }
                        apply_transition($d, 'In Progress', $u, "QA run #$runId failed: returned to development", 'qa');
                        $msg .= ' The defect was returned to development (In Progress).';
                    } elseif ($d['status'] === 'Closed') {
                        apply_transition($d, 'Reopened', $u, "QA run #$runId failed on a closed defect");
                        $msg .= ' The closed defect was reopened.';
                    } else {
                        $msg .= ' The defect status is unchanged.';
                    }
                }
            }
            $pdo->commit();
            flash($res === 'Fail' ? 'warn' : 'success', $msg);
            redirect('qa.php?tab=history');
        }
        throw new RuleException('Unknown action.');
    } catch (RuleException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $formError = $e->getMessage();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}
$val = fn(string $k, string $d = '') => (string)($old[$k] ?? $d);

page_header('QA lab', 'qa');
if ($formError) { echo '<div class="flash error" role="alert">' . e($formError) . '</div>'; }
$tabs = ['cases' => 'Test cases', 'run' => 'Run a test', 'history' => 'Results & failures'];
if ($u['role'] !== ROLE_QA) { unset($tabs['run']); }
echo '<nav class="top-actions" style="margin-bottom:14px" aria-label="QA sections">';
foreach ($tabs as $k => $l) { echo '<a class="btn ' . ($tab === $k ? 'blue' : 'ghost') . '" href="qa.php?tab=' . $k . '">' . e($l) . '</a>'; }
echo '</nav>';

/* ======================================================== TAB: cases */
if ($tab === 'cases'):
    $fp = get_int('project');
    $params = $ids; $where = "tc.project_id IN $in";
    if ($fp) { $where .= ' AND tc.project_id = ?'; $params[] = $fp; }
    $cases = q_all("SELECT tc.*, p.project_key, c.name AS component, u.display_name AS author,
                           (SELECT COUNT(*) FROM test_runs r WHERE r.test_case_id = tc.test_case_id) AS runs,
                           (SELECT r.result FROM test_runs r WHERE r.test_case_id = tc.test_case_id ORDER BY r.executed_at DESC, r.test_run_id DESC LIMIT 1) AS last_result
                    FROM test_cases tc JOIN projects p ON p.project_id = tc.project_id
                    LEFT JOIN components c ON c.component_id = tc.component_id JOIN users u ON u.user_id = tc.created_by
                    WHERE $where ORDER BY tc.test_case_id DESC", $params);
    $comps = [];
    foreach (q_all("SELECT c.component_id, CONCAT(p.project_key, ' / ', c.name) AS l FROM components c JOIN projects p ON p.project_id = c.project_id WHERE c.project_id IN $in ORDER BY p.project_key, c.name", $ids) as $r) { $comps[$r['component_id']] = $r['l']; }
?>
<div class="grid g-main">
  <section class="card"><h2>Test case library <span class="stat-pill pill-b"><?= count($cases) ?></span></h2>
    <form method="get" style="margin-bottom:12px;display:flex;gap:8px;align-items:end;flex-wrap:wrap"><input type="hidden" name="tab" value="cases">
      <div><label for="fp">Project</label><select id="fp" name="project"><?= options_map($projects, (string)$fp, true, '— all —') ?></select></div>
      <button class="btn ghost sm" type="submit">Filter</button></form>
    <?php if (!$cases): echo empty_state('No test cases yet.'); else: ?>
    <div class="tbl-wrap"><table><thead><tr><th scope="col">ID</th><th scope="col">Title</th><th scope="col">Project</th><th scope="col">Runs</th><th scope="col">Last result</th></tr></thead><tbody>
    <?php foreach ($cases as $c): ?>
      <tr><td class="mono">TC-<?= (int)$c['test_case_id'] ?></td>
        <td><details><summary style="cursor:pointer"><?= e($c['title']) ?></summary>
          <p class="muted" style="margin:6px 0 0"><b>Preconditions:</b> <?= e($c['preconditions'] ?? '—') ?></p>
          <p style="white-space:pre-wrap;margin:6px 0 0"><b>Steps:</b>
<?= e($c['steps']) ?></p><p style="margin:6px 0 0"><b>Expected:</b> <?= e($c['expected_result']) ?></p>
          <small class="muted">By <?= e($c['author']) ?><?= $c['component'] ? ' · ' . e($c['component']) : '' ?></small></details></td>
        <td><?= e($c['project_key']) ?></td><td><?= (int)$c['runs'] ?></td>
        <td><?= $c['last_result'] ? badge_result($c['last_result']) : '<span class="muted">never run</span>' ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>
  <section class="card"><h2>New test case</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="new_case">
      <div class="field"><label class="req" for="n_p">Project</label><select id="n_p" name="project"><?= options_map($projects, $val('project'), true, '— choose —') ?></select></div>
      <div class="field"><label for="n_c">Component</label><select id="n_c" name="component"><?= options_map($comps, $val('component'), true) ?></select></div>
      <div class="field"><label class="req" for="n_t">Title</label><input id="n_t" name="title" type="text" maxlength="200" value="<?= e($val('title')) ?>"></div>
      <div class="field"><label for="n_pre">Preconditions</label><textarea id="n_pre" name="preconditions"><?= e($val('preconditions')) ?></textarea></div>
      <div class="field"><label class="req" for="n_s">Steps</label><textarea id="n_s" name="steps"><?= e($val('steps')) ?></textarea></div>
      <div class="field"><label class="req" for="n_e">Expected result</label><textarea id="n_e" name="expected"><?= e($val('expected')) ?></textarea></div>
      <button class="btn" type="submit">Save test case</button></form></section>
</div>
<?php
/* =========================================================== TAB: run */
elseif ($tab === 'run'):
    $tcs = [];
    foreach (q_all("SELECT tc.test_case_id, CONCAT('TC-', tc.test_case_id, ' · ', p.project_key, ' · ', tc.title) AS l
                    FROM test_cases tc JOIN projects p ON p.project_id = tc.project_id WHERE tc.is_active = 1 AND tc.project_id IN $in ORDER BY tc.test_case_id", $ids) as $r) { $tcs[$r['test_case_id']] = $r['l']; }
    $defs = [];
    foreach (q_all("SELECT d.defect_id, CONCAT(d.defect_key, ' [', d.status, '] ', d.title) AS l FROM defects d
                    WHERE d.project_id IN $in AND d.status IN ('In Progress','Ready for QA','Verified','Closed','Reopened')
                    ORDER BY (d.status = 'Ready for QA') DESC, d.defect_id DESC", $ids) as $r) { $defs[$r['defect_id']] = $r['l']; }
?>
<section class="card" style="max-width:760px"><h2>Record a test run</h2>
  <p class="muted" style="margin-top:0">A <b>Pass</b> on a Ready-for-QA defect verifies it. A <b>Fail</b> returns it to development (or reopens a closed defect). <b>Blocked</b> only records the run.</p>
  <form method="post" data-confirm="Record this test run? Pass and Fail change the defect status."><?= csrf_field() ?><input type="hidden" name="action" value="run">
    <div class="field"><label class="req" for="r_tc">Test case</label><select id="r_tc" name="test_case"><?= options_map($tcs, $val('test_case'), true, '— choose —') ?></select></div>
    <div class="field"><label for="r_d">Defect being verified (optional)</label><select id="r_d" name="defect"><?= options_map($defs, $val('defect'), true, '— none (regression run) —') ?></select>
      <div class="hint">The defect must belong to the same project as the test case. The latest submitted fix is linked automatically.</div></div>
    <div class="form-row">
      <div class="field"><label class="req" for="r_r">Result</label><select id="r_r" name="result"><?= options(['Pass', 'Fail', 'Blocked'], $val('result', 'Pass')) ?></select></div>
      <div class="field"><label class="req" for="r_b">Build reference</label><input id="r_b" name="build" type="text" maxlength="60" value="<?= e($val('build')) ?>" placeholder="v1.1.0-b5"></div>
    </div>
    <div class="field"><label for="r_a">Actual result <span class="muted">(required for Fail / Blocked)</span></label><textarea id="r_a" name="actual"><?= e($val('actual')) ?></textarea></div>
    <button class="btn" type="submit">Record run</button></form></section>
<?php
/* ======================================================= TAB: history */
else:
    $fr = get_str('result');
    $fr = in_array($fr, ['Pass', 'Fail', 'Blocked'], true) ? $fr : '';
    $params = $ids; $where = "tc.project_id IN $in";
    if ($fr !== '') { $where .= ' AND r.result = ?'; $params[] = $fr; }
    $runs = q_all("SELECT r.*, tc.title AS case_title, p.project_key, d.defect_key, d.defect_id AS did, d.status AS dstatus, u.display_name AS tester
                   FROM test_runs r JOIN test_cases tc ON tc.test_case_id = r.test_case_id JOIN projects p ON p.project_id = tc.project_id
                   LEFT JOIN defects d ON d.defect_id = r.defect_id JOIN users u ON u.user_id = r.tester_id
                   WHERE $where ORDER BY r.executed_at DESC, r.test_run_id DESC LIMIT 100", $params);
    $sum = q_one("SELECT COALESCE(SUM(r.result='Pass'),0) AS p, COALESCE(SUM(r.result='Fail'),0) AS f, COALESCE(SUM(r.result='Blocked'),0) AS b
                  FROM test_runs r JOIN test_cases tc ON tc.test_case_id = r.test_case_id WHERE tc.project_id IN $in", $ids);
    $fail = q_all("SELECT * FROM v_qa_failure_summary WHERE project_id IN $in AND failed_runs > 0 ORDER BY failed_runs DESC, last_failure_at DESC", $ids);
?>
<section class="metrics">
  <a class="metric c-green" href="qa.php?tab=history&amp;result=Pass"><span class="dot"></span><div class="n"><?= (int)$sum['p'] ?></div><div class="l">Passed runs</div></a>
  <a class="metric c-coral" href="qa.php?tab=history&amp;result=Fail"><span class="dot"></span><div class="n"><?= (int)$sum['f'] ?></div><div class="l">Failed runs</div></a>
  <a class="metric c-amber" href="qa.php?tab=history&amp;result=Blocked"><span class="dot"></span><div class="n"><?= (int)$sum['b'] ?></div><div class="l">Blocked runs</div></a>
</section>
<div class="grid g-main">
  <section class="card"><h2>Test run history <?= $fr ? badge_result($fr) : '' ?></h2>
    <?php if ($fr): ?><p><a href="qa.php?tab=history">Show all results</a></p><?php endif; ?>
    <?php if (!$runs): echo empty_state('No test runs match.'); else: ?>
    <div class="tbl-wrap"><table><thead><tr><th scope="col">Run</th><th scope="col">Test case</th><th scope="col">Defect</th><th scope="col">Result</th><th scope="col">Build</th><th scope="col">Tester</th><th scope="col">When</th></tr></thead><tbody>
    <?php foreach ($runs as $r): ?><tr><td>#<?= (int)$r['test_run_id'] ?></td>
      <td><?= e($r['project_key']) ?> · <?= e($r['case_title']) ?><?= $r['actual_result'] ? '<br><small class="muted">' . e($r['actual_result']) . '</small>' : '' ?></td>
      <td><?= $r['did'] ? '<a class="mono" href="defect.php?id=' . (int)$r['did'] . '">' . e($r['defect_key']) . '</a><br>' . badge_status($r['dstatus']) : '<span class="muted">—</span>' ?></td>
      <td><?= badge_result($r['result']) ?></td><td class="mono"><?= e($r['build_reference']) ?></td><td><?= e($r['tester']) ?></td><td><?= e(fmt_dt($r['executed_at'])) ?></td></tr>
    <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>
  <section class="card"><h2>Defects with QA failures</h2>
    <?php if (!$fail): echo empty_state('No failures recorded.'); else: foreach ($fail as $f): ?>
      <div class="comment"><a class="mono" href="defect.php?id=<?= (int)$f['defect_id'] ?>"><?= e($f['defect_key']) ?></a> <?= badge_status($f['status']) ?><br>
        <?= e($f['title']) ?><br><span class="stat-pill pill-c"><?= (int)$f['failed_runs'] ?> failed</span>
        <span class="stat-pill pill-g"><?= (int)$f['passed_runs'] ?> passed</span> <small class="muted">last failure <?= e(ago($f['last_failure_at'])) ?></small></div>
    <?php endforeach; endif; ?>
    <p class="muted" style="font-size:12.5px;margin-bottom:0">Source: view <code>v_qa_failure_summary</code>.</p>
  </section>
</div>
<?php endif;
page_footer();
