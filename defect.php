<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/workflow.php';

$u  = require_login();
$id = get_int('id');
$defect = $id ? fetch_defect_for($u, $id) : null;
if ($defect === null) {
    render_error('Defect not found', 'It does not exist, or you do not have access to it.', 404);
}
$pid = (int)$defect['project_id'];
$isTerminal = in_array($defect['status'], TERMINAL, true);
$old = [];          // sticky form values after a validation error
$formError = '';

/* =========================================================== POST actions */
if (is_post()) {
    csrf_verify();
    $action = post('action');
    $old = $_POST;
    $pdo = db();
    try {
        $pdo->beginTransaction();
        // lock + re-read so rules run against the latest state
        $d = q_one('SELECT * FROM defects WHERE defect_id = ? FOR UPDATE', [$id]);
        if ($d === null) { throw new RuleException('Defect no longer exists.'); }
        $msg = '';

        switch ($action) {
            case 'comment':
                if ($u['role'] === ROLE_ADMIN) { throw new RuleException('Administrators have read-only access to defects.'); }
                $body = post('body');
                if ($body === '') { throw new RuleException('Write something before posting a comment.'); }
                if (mb_strlen($body) > 2000) { throw new RuleException('Comments are limited to 2000 characters.'); }
                $pdo->prepare('INSERT INTO comments (defect_id, author_id, body) VALUES (?,?,?)')->execute([$id, $u['user_id'], $body]);
                $msg = 'Comment added.';
                break;

            case 'edit':
                $isOwnerNew = (int)$d['reporter_id'] === (int)$u['user_id'] && $d['status'] === 'New';
                if (!($u['role'] === ROLE_PM || ($u['role'] === ROLE_REP && $isOwnerNew))) {
                    throw new RuleException('You may not edit this defect.');
                }
                if (in_array($d['status'], TERMINAL, true)) { throw new RuleException('Closed defects cannot be edited. Reopen it first.'); }
                $title = post('title'); $desc = post('description');
                if (mb_strlen($title) < 5 || mb_strlen($title) > 200) { throw new RuleException('Title must be 5–200 characters.'); }
                if ($desc === '') { throw new RuleException('Description is required.'); }
                if (mb_strlen($desc) > 5000) { throw new RuleException('Description is too long (max 5000 characters).'); }
                if (mb_strlen(post('steps')) > 5000 || mb_strlen(post('expected')) > 5000 || mb_strlen(post('actual')) > 5000) {
                    throw new RuleException('Steps, expected and actual result are limited to 5000 characters each.');
                }
                if (mb_strlen(post('environment')) > 200) { throw new RuleException('Environment must be 200 characters or fewer.'); }
                $pdo->prepare('UPDATE defects SET title=?, title_norm=?, description=?, reproduction_steps=?, expected_result=?, actual_result=?, environment=? WHERE defect_id=?')
                    ->execute([$title, normalize_title($title), $desc, post('steps') ?: null, post('expected') ?: null, post('actual') ?: null, post('environment') ?: null, $id]);
                add_history($id, (int)$u['user_id'], 'edited', null, null, 'Defect details edited');
                $msg = 'Defect updated.';
                break;

            case 'triage':
                if ($u['role'] !== ROLE_PM) { throw new RuleException('Only a Project Manager can triage or assign defects.'); }
                if (in_array($d['status'], TERMINAL, true)) { throw new RuleException('This defect is closed; reopen it before changing triage fields.'); }
                $sev = post('severity'); $pri = post('priority');
                if (!in_list($sev, SEVERITIES) || !in_list($pri, PRIORITIES)) { throw new RuleException('Choose a valid severity and priority.'); }
                $asg = post_int('assignee');
                $cmp = post_int('component');
                $rel = post_int('target_release');
                if ($asg !== null && !q_val("SELECT COUNT(*) FROM users u JOIN project_members m ON m.user_id = u.user_id
                        WHERE u.user_id = ? AND u.role = 'Developer' AND u.is_active = 1 AND m.project_id = ?", [$asg, $pid])) {
                    throw new RuleException('The assignee must be an active developer on this project.');
                }
                if ($cmp !== null && !q_val('SELECT COUNT(*) FROM components WHERE component_id = ? AND project_id = ?', [$cmp, $pid])) {
                    throw new RuleException('That component does not belong to this project.');
                }
                if ($rel !== null && !q_val("SELECT COUNT(*) FROM releases WHERE release_id = ? AND project_id = ? AND (status IN ('Planned','In QA') OR release_id = ?)",
                        [$rel, $pid, (int)$d['target_release_id']])) {
                    throw new RuleException('Pick a Planned or In QA release of this project.');
                }
                $names = fn(?int $uid) => $uid ? (string)q_val('SELECT display_name FROM users WHERE user_id = ?', [$uid]) : 'Unassigned';
                if ((int)($d['assignee_id'] ?? 0) !== (int)($asg ?? 0)) {
                    add_history($id, (int)$u['user_id'], 'assignment', $names($d['assignee_id'] ? (int)$d['assignee_id'] : null), $names($asg), post('note') ?: null);
                }
                if ($d['severity'] !== $sev) { add_history($id, (int)$u['user_id'], 'severity_change', $d['severity'], $sev, null); }
                if ($d['priority'] !== $pri) { add_history($id, (int)$u['user_id'], 'priority_change', $d['priority'], $pri, null); }
                if ((int)($d['component_id'] ?? 0) !== (int)($cmp ?? 0)) {
                    add_history($id, (int)$u['user_id'], 'component_change',
                        $d['component_id'] ? (string)q_val('SELECT name FROM components WHERE component_id = ?', [$d['component_id']]) : null,
                        $cmp ? (string)q_val('SELECT name FROM components WHERE component_id = ?', [$cmp]) : null, null);
                }
                if ((int)($d['target_release_id'] ?? 0) !== (int)($rel ?? 0)) {
                    add_history($id, (int)$u['user_id'], 'release_change',
                        $d['target_release_id'] ? (string)q_val('SELECT version FROM releases WHERE release_id = ?', [$d['target_release_id']]) : null,
                        $rel ? (string)q_val('SELECT version FROM releases WHERE release_id = ?', [$rel]) : null, null);
                }
                $pdo->prepare('UPDATE defects SET severity=?, priority=?, assignee_id=?, component_id=?, target_release_id=? WHERE defect_id=?')
                    ->execute([$sev, $pri, $asg, $cmp, $rel, $id]);
                // New -> Triaged, then Triaged -> Assigned once an owner exists
                $d = q_one('SELECT * FROM defects WHERE defect_id = ?', [$id]);
                if ($d['status'] === 'New') {
                    apply_transition($d, 'Triaged', $u, 'Triage saved');
                    $d = q_one('SELECT * FROM defects WHERE defect_id = ?', [$id]);
                }
                if ($d['status'] === 'Triaged' && $d['assignee_id']) {
                    apply_transition($d, 'Assigned', $u, 'Owner chosen during triage');
                }
                $msg = 'Triage saved.';
                break;

            case 'transition':
                $to = post('to');
                if (!in_list($to, STATUSES)) { throw new RuleException('Unknown target status.'); }
                apply_transition($d, $to, $u, post('note') ?: null);
                $msg = "Status changed to “{$to}”.";
                break;

            case 'fix':
                if ($u['role'] !== ROLE_DEV) { throw new RuleException('Only developers record fix attempts.'); }
                if ((int)$d['assignee_id'] !== (int)$u['user_id']) { throw new RuleException('Developers can only submit fixes for defects assigned to them.'); }
                if ($d['status'] !== 'In Progress') { throw new RuleException('Start work first: a fix can only be submitted while the defect is In Progress.'); }
                $sum = post('summary'); $ver = post('version_reference');
                if ($sum === '' || $ver === '') { throw new RuleException('Fix summary and build/version reference are both required.'); }
                if (mb_strlen($sum) > 5000) { throw new RuleException('Fix summary is limited to 5000 characters.'); }
                if (mb_strlen($ver) > 60) { throw new RuleException('Build/version reference is limited to 60 characters.'); }
                $pdo->prepare("INSERT INTO fix_attempts (defect_id, developer_id, summary, version_reference, status) VALUES (?,?,?,?,'Submitted')")
                    ->execute([$id, $u['user_id'], $sum, $ver]);
                add_history($id, (int)$u['user_id'], 'fix_submitted', null, $ver, $sum);
                apply_transition($d, 'Ready for QA', $u, 'Fix submitted for QA (' . $ver . ')', 'fix');
                $msg = 'Fix submitted. The defect is now Ready for QA.';
                break;

            case 'escape':
                if ($u['role'] !== ROLE_PM) { throw new RuleException('Only a Project Manager can mark a defect as escaped.'); }
                if ($d['is_escaped']) { throw new RuleException('This defect is already marked as escaped.'); }
                $rel = post_int('release');
                $r = $rel ? q_one("SELECT release_id, version FROM releases WHERE release_id = ? AND project_id = ? AND status = 'Released'", [$rel, $pid]) : null;
                if ($r === null) { throw new RuleException('Choose a Released version of this project that the defect escaped into.'); }
                $pdo->prepare('UPDATE defects SET is_escaped = 1, discovered_release_id = ? WHERE defect_id = ?')->execute([$r['release_id'], $id]);
                add_history($id, (int)$u['user_id'], 'escaped', null, 'Release ' . $r['version'], post('note') ?: 'Discovered after release');
                $msg = 'Marked as escaped to release ' . $r['version'] . '.';
                break;

            default:
                throw new RuleException('Unknown action.');
        }
        $pdo->commit();
        flash('success', $msg);
        redirect('defect.php?id=' . $id);
    } catch (RuleException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $formError = $e->getMessage();
        $defect = fetch_defect_for($u, $id) ?? $defect;
        $isTerminal = in_array($defect['status'], TERMINAL, true);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}

/* ============================================================== read data */
$row = q_one('SELECT d.*, p.project_key, p.name AS project_name, c.name AS component, rep.display_name AS reporter, asg.display_name AS assignee,
                     tr.version AS target_version, dr.version AS found_in_version
              FROM defects d JOIN projects p ON p.project_id = d.project_id
              LEFT JOIN components c ON c.component_id = d.component_id
              JOIN users rep ON rep.user_id = d.reporter_id
              LEFT JOIN users asg ON asg.user_id = d.assignee_id
              LEFT JOIN releases tr ON tr.release_id = d.target_release_id
              LEFT JOIN releases dr ON dr.release_id = d.discovered_release_id
              WHERE d.defect_id = ?', [$id]);
$history  = q_all('SELECT h.*, a.display_name AS actor FROM defect_history h JOIN users a ON a.user_id = h.actor_id
                   WHERE h.defect_id = ? ORDER BY h.created_at DESC, h.history_id DESC', [$id]);
$fixes    = q_all('SELECT f.*, u.display_name AS developer FROM fix_attempts f JOIN users u ON u.user_id = f.developer_id
                   WHERE f.defect_id = ? ORDER BY f.submitted_at DESC, f.fix_id DESC', [$id]);
$runs     = q_all('SELECT r.*, t.title AS case_title, u.display_name AS tester FROM test_runs r
                   JOIN test_cases t ON t.test_case_id = r.test_case_id JOIN users u ON u.user_id = r.tester_id
                   WHERE r.defect_id = ? ORDER BY r.executed_at DESC, r.test_run_id DESC', [$id]);
$comments = q_all('SELECT c.*, u.display_name AS author, u.role FROM comments c JOIN users u ON u.user_id = c.author_id
                   WHERE c.defect_id = ? ORDER BY c.created_at ASC, c.comment_id ASC', [$id]);

$status = $row['status'];
$val = fn(string $k, $default) => $old[$k] ?? $default;
$canTriage = $u['role'] === ROLE_PM && !$isTerminal;
$manual = manual_transitions($status, $u);
if ($u['role'] === ROLE_DEV && (int)$row['assignee_id'] !== (int)$u['user_id']) { $manual = []; }
$canFix = $u['role'] === ROLE_DEV && (int)$row['assignee_id'] === (int)$u['user_id'] && $status === 'In Progress';
$canEdit = !$isTerminal && ($u['role'] === ROLE_PM || ($u['role'] === ROLE_REP && (int)$row['reporter_id'] === (int)$u['user_id'] && $status === 'New'));

page_header($row['defect_key'], 'defects', '<a class="btn ghost" href="defects.php">← All defects</a>');
if ($formError) { echo '<div class="flash error" role="alert">' . e($formError) . '</div>'; }

/* lifecycle trail */
$idx = array_search($status, LIFECYCLE, true);
if ($status === 'Reopened') { $idx = 2; }
echo '<div class="card"><div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:6px"><h2 style="margin:0;font-size:20px">' . e($row['title']) . '</h2>'
   . badge_status($status) . badge_sev($row['severity']) . badge_pri($row['priority'])
   . ($row['is_escaped'] ? '<span class="badge tag-esc">escaped → ' . e($row['found_in_version']) . '</span>' : '')
   . ($row['reopen_count'] > 0 ? '<span class="badge st-reopened">reopened ×' . (int)$row['reopen_count'] . '</span>' : '') . '</div>';
echo '<div class="trail" role="img" aria-label="Lifecycle position: ' . e($status) . '">';
foreach (LIFECYCLE as $i => $s) {
    $cls = $idx === false ? '' : ($i < $idx ? 'done' : ($i === $idx ? 'now' : ''));
    if ($status === 'Closed' && $s === 'Closed') { $cls = 'done'; }
    echo '<div class="step ' . $cls . '"><i></i>' . e($s) . '</div>';
}
echo '</div>';
if ($idx === false) { echo '<p class="muted" style="margin:0">Resolved outcome: ' . badge_status($status) . '</p>'; }
echo '</div>';
?>
<div class="grid g-main" style="margin-top:16px">
  <div class="stack">
    <section class="card">
      <h2>Details</h2>
      <p style="white-space:pre-wrap"><?= e($row['description']) ?></p>
      <?php foreach ([['Steps to reproduce', 'reproduction_steps'], ['Expected result', 'expected_result'], ['Actual result', 'actual_result']] as [$lbl, $col]):
          if ($row[$col]): ?><h3><?= e($lbl) ?></h3><p style="white-space:pre-wrap;margin:0"><?= e($row[$col]) ?></p><?php endif; endforeach; ?>
      <?php if ($row['environment']): ?><h3>Environment</h3><p style="margin:0"><?= e($row['environment']) ?></p><?php endif; ?>
    </section>

    <section class="card">
      <h2>Fix attempts <span class="stat-pill pill-b"><?= count($fixes) ?></span></h2>
      <?php if (!$fixes): echo empty_state('No fix attempts yet.'); else: ?>
      <div class="tbl-wrap"><table><thead><tr><th scope="col">#</th><th scope="col">Summary</th><th scope="col">Build</th><th scope="col">Developer</th><th scope="col">Submitted</th><th scope="col">Status</th></tr></thead><tbody>
      <?php foreach ($fixes as $f): ?><tr><td>F<?= (int)$f['fix_id'] ?></td><td><?= e($f['summary']) ?></td><td class="mono"><?= e($f['version_reference']) ?></td>
        <td><?= e($f['developer']) ?></td><td><?= e(fmt_dt($f['submitted_at'])) ?></td>
        <td><span class="badge <?= $f['status'] === 'Passed' ? 'res-pass' : ($f['status'] === 'Failed' ? 'res-fail' : 'st-in-progress') ?>"><?= e($f['status']) ?></span></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>

    <section class="card">
      <h2>QA test runs <span class="stat-pill pill-v"><?= count($runs) ?></span></h2>
      <?php if (!$runs): echo empty_state('No test runs recorded against this defect.'); else: ?>
      <div class="tbl-wrap"><table><thead><tr><th scope="col">Run</th><th scope="col">Test case</th><th scope="col">Result</th><th scope="col">Actual result</th><th scope="col">Build</th><th scope="col">Tester</th><th scope="col">When</th></tr></thead><tbody>
      <?php foreach ($runs as $r): ?><tr><td>#<?= (int)$r['test_run_id'] ?></td><td><?= e($r['case_title']) ?></td><td><?= badge_result($r['result']) ?></td>
        <td><?= e($r['actual_result']) ?></td><td class="mono"><?= e($r['build_reference']) ?></td><td><?= e($r['tester']) ?></td><td><?= e(fmt_dt($r['executed_at'])) ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>

    <section class="card">
      <h2>Discussion <span class="stat-pill pill-g"><?= count($comments) ?></span></h2>
      <?php foreach ($comments as $c): ?>
        <div class="comment"><strong><?= e($c['author']) ?></strong> <small>· <?= e($c['role']) ?> · <?= e(fmt_dt($c['created_at'])) ?></small>
          <div style="white-space:pre-wrap"><?= e($c['body']) ?></div></div>
      <?php endforeach; if (!$comments) echo empty_state('No comments yet.'); ?>
      <?php if ($u['role'] !== ROLE_ADMIN): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="comment">
        <div class="field"><label for="body">Add a comment, reproduction detail or technical note</label>
          <textarea id="body" name="body" maxlength="2000"><?= e(($old['action'] ?? '') === 'comment' ? (string)($old['body'] ?? '') : '') ?></textarea></div>
        <button class="btn blue sm" type="submit">Post comment</button></form>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="card">
      <h2>Overview</h2>
      <dl class="kv">
        <dt>Project</dt><dd><?= e($row['project_key']) ?> · <?= e($row['project_name']) ?></dd>
        <dt>Component</dt><dd><?= $row['component'] ? e($row['component']) : '<span class="muted">—</span>' ?></dd>
        <dt>Reporter</dt><dd><?= e($row['reporter']) ?></dd>
        <dt>Assignee</dt><dd><?= $row['assignee'] ? e($row['assignee']) : '<span class="muted">Unassigned</span>' ?></dd>
        <dt>Target release</dt><dd><?= $row['target_version'] ? e($row['target_version']) : '<span class="muted">—</span>' ?></dd>
        <dt>Created</dt><dd><?= e(fmt_dt($row['created_at'])) ?></dd>
        <dt>Updated</dt><dd><?= e(fmt_dt($row['updated_at'])) ?></dd>
        <dt>Closed</dt><dd><?= e(fmt_dt($row['closed_at'])) ?></dd>
      </dl>
    </section>

    <?php if ($canTriage):
        $devs = [];
        foreach (q_all("SELECT u.user_id, u.display_name FROM users u JOIN project_members m ON m.user_id = u.user_id
                        WHERE m.project_id = ? AND u.role = 'Developer' AND u.is_active = 1 ORDER BY u.display_name", [$pid]) as $r) { $devs[$r['user_id']] = $r['display_name']; }
        $cs = []; foreach (q_all('SELECT component_id, name FROM components WHERE project_id = ? ORDER BY name', [$pid]) as $r) { $cs[$r['component_id']] = $r['name']; }
        $rs = []; foreach (q_all("SELECT release_id, CONCAT(version, ' (', status, ')') AS l FROM releases WHERE project_id = ? AND (status IN ('Planned','In QA') OR release_id = ?) ORDER BY version",
                [$pid, (int)$row['target_release_id']]) as $r) { $rs[$r['release_id']] = $r['l']; }
    ?>
    <section class="card"><h2>Triage &amp; assign</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="triage">
        <div class="field"><label for="t_asg">Owner (developer)</label><select id="t_asg" name="assignee"><?= options_map($devs, (string)$val('assignee', (string)$row['assignee_id']), true, '— unassigned —') ?></select></div>
        <div class="form-row">
          <div class="field"><label for="t_sev">Severity</label><select id="t_sev" name="severity"><?= options(SEVERITIES, (string)$val('severity', $row['severity'])) ?></select></div>
          <div class="field"><label for="t_pri">Priority</label><select id="t_pri" name="priority"><?= options(PRIORITIES, (string)$val('priority', $row['priority'])) ?></select></div>
        </div>
        <div class="field"><label for="t_cmp">Component</label><select id="t_cmp" name="component"><?= options_map($cs, (string)$val('component', (string)$row['component_id']), true) ?></select></div>
        <div class="field"><label for="t_rel">Target release</label><select id="t_rel" name="target_release"><?= options_map($rs, (string)$val('target_release', (string)$row['target_release_id']), true) ?></select></div>
        <div class="field"><label for="t_note">Note (optional)</label><input id="t_note" name="note" type="text" value="<?= e((string)$val('note', '')) ?>"></div>
        <button class="btn" type="submit">Save triage</button>
        <?php if ($status === 'New'): ?><div class="hint">Saving moves a New defect to Triaged; choosing an owner then moves it to Assigned.</div><?php endif; ?>
      </form></section>
    <?php endif; ?>

    <?php if ($manual): ?>
    <section class="card"><h2>Move on the trail</h2>
      <form method="post" data-confirm="Change the status of <?= e($row['defect_key']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="transition">
        <div class="field"><label for="x_to">New status</label><select id="x_to" name="to"><?= options($manual, (string)$val('to', '')) ?></select></div>
        <div class="field"><label for="x_note">Note <span class="muted">(required for Duplicate / Not Reproducible / Won't Fix / Reopened)</span></label>
          <textarea id="x_note" name="note"><?= e((string)$val('note', '')) ?></textarea></div>
        <button class="btn blue" type="submit">Apply transition</button></form></section>
    <?php elseif (!$isTerminal && $u['role'] !== ROLE_ADMIN): ?>
    <section class="card"><h2>Next step</h2><p class="muted" style="margin:0"><?php
        echo match ($status) {
            'New' => 'Waiting for a Project Manager to triage this defect.',
            'Triaged' => 'Waiting for a Project Manager to choose an owner.',
            'Assigned' => 'Waiting for the assigned developer to start work.',
            'In Progress' => 'Waiting for the developer to submit a fix.',
            'Ready for QA' => 'Waiting for a QA Tester to record a test run (a Pass verifies, a Fail returns it to development).',
            'Verified' => 'Waiting for a Project Manager to close it.',
            default => 'No actions available for your role.',
        }; ?></p></section>
    <?php endif; ?>

    <?php if ($canFix): ?>
    <section class="card"><h2>Submit a fix for QA</h2>
      <form method="post" data-confirm="Submit this fix and move the defect to Ready for QA?"><?= csrf_field() ?><input type="hidden" name="action" value="fix">
        <div class="field"><label class="req" for="f_sum">Fix summary</label><textarea id="f_sum" name="summary"><?= e((string)$val('summary', '')) ?></textarea></div>
        <div class="field"><label class="req" for="f_ver">Build / version reference</label><input id="f_ver" name="version_reference" type="text" maxlength="60" value="<?= e((string)$val('version_reference', '')) ?>" placeholder="v1.1.0-b5"></div>
        <button class="btn" type="submit">Submit for QA</button></form></section>
    <?php endif; ?>

    <?php if ($u['role'] === ROLE_PM && !$row['is_escaped']):
        $rels = []; foreach (q_all("SELECT release_id, version FROM releases WHERE project_id = ? AND status = 'Released' ORDER BY released_at DESC", [$pid]) as $r) { $rels[$r['release_id']] = $r['version']; }
        if ($rels): ?>
    <section class="card"><h2>Mark as escaped</h2>
      <form method="post" data-confirm="Mark this defect as escaped into the chosen release?"><?= csrf_field() ?><input type="hidden" name="action" value="escape">
        <div class="field"><label for="e_rel">Released version it escaped into</label><select id="e_rel" name="release"><?= options_map($rels, (string)$val('release', ''), true, '— choose —') ?></select></div>
        <div class="field"><label for="e_note">Note</label><input id="e_note" name="note" type="text"></div>
        <button class="btn ghost" type="submit">Mark escaped</button></form></section>
    <?php endif; endif; ?>

    <?php if ($canEdit): ?>
    <section class="card"><details><summary style="cursor:pointer;font-weight:700">Edit details</summary>
      <form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="action" value="edit">
        <div class="field"><label for="ed_t">Title</label><input id="ed_t" name="title" type="text" maxlength="200" value="<?= e((string)$val('title', $row['title'])) ?>"></div>
        <div class="field"><label for="ed_d">Description</label><textarea id="ed_d" name="description"><?= e((string)$val('description', $row['description'])) ?></textarea></div>
        <div class="field"><label for="ed_s">Steps</label><textarea id="ed_s" name="steps"><?= e((string)$val('steps', (string)$row['reproduction_steps'])) ?></textarea></div>
        <div class="field"><label for="ed_e">Expected</label><textarea id="ed_e" name="expected"><?= e((string)$val('expected', (string)$row['expected_result'])) ?></textarea></div>
        <div class="field"><label for="ed_a">Actual</label><textarea id="ed_a" name="actual"><?= e((string)$val('actual', (string)$row['actual_result'])) ?></textarea></div>
        <div class="field"><label for="ed_v">Environment</label><input id="ed_v" name="environment" type="text" maxlength="200" value="<?= e((string)$val('environment', (string)$row['environment'])) ?>"></div>
        <button class="btn blue sm" type="submit">Save changes</button></form></details></section>
    <?php endif; ?>

    <section class="card">
      <h2>History <span class="stat-pill pill-a"><?= count($history) ?></span></h2>
      <ul class="timeline">
      <?php foreach ($history as $h): ?>
        <li class="ev-<?= e($h['event_type']) ?>"><strong><?= e(str_replace('_', ' ', $h['event_type'])) ?></strong>
          <?php if ($h['old_value'] !== null || $h['new_value'] !== null): ?>
            <?= $h['old_value'] !== null ? e($h['old_value']) . ' → ' : '' ?><b><?= e((string)$h['new_value']) ?></b><?php endif; ?>
          <?php if ($h['note']): ?><br><span><?= e($h['note']) ?></span><?php endif; ?>
          <br><small><?= e($h['actor']) ?> · <?= e(fmt_dt($h['created_at'])) ?></small></li>
      <?php endforeach; ?>
      </ul>
      <p class="muted" style="margin:0;font-size:12.5px">History rows are immutable (database triggers block UPDATE and DELETE).</p>
    </section>
  </div>
</div>
<?php page_footer();
