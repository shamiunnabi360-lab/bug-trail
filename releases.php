<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/workflow.php';

$u = require_role([ROLE_PM, ROLE_QA, ROLE_DEV, ROLE_ADMIN]);
$isPm = $u['role'] === ROLE_PM;
$projects = projects_map($u);
[$in, $ids] = in_clause(accessible_project_ids($u));
$formError = '';
$old = [];

/* ============================================================ POST (PM) */
if (is_post()) {
    csrf_verify();
    require_role([ROLE_PM]);
    $old = $_POST;
    $action = post('action');
    $pdo = db();
    try {
        if ($action === 'create') {
            $pid = post_int('project'); $ver = post('version'); $target = post('target_date'); $st = post('status', 'Planned');
            if ($pid === null || !can_access_project($u, $pid)) { throw new RuleException('Choose one of your projects.'); }
            if ($ver === '' || mb_strlen($ver) > 30) { throw new RuleException('Version is required (max 30 characters).'); }
            if ($target !== '') {
                $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $target);
                if ($dt === false || $dt->format('Y-m-d') !== $target) { throw new RuleException('Target date must be a valid date.'); }
            }
            if (!in_array($st, ['Planned', 'In QA'], true)) { throw new RuleException('New releases start as Planned or In QA.'); }
            if (q_val('SELECT COUNT(*) FROM releases WHERE project_id = ? AND version = ?', [$pid, $ver])) { throw new RuleException("Version $ver already exists in this project."); }
            $pdo->prepare('INSERT INTO releases (project_id, version, target_date, status) VALUES (?,?,?,?)')->execute([$pid, $ver, $target ?: null, $st]);
            flash('success', "Release $ver created.");
            redirect('releases.php');
        }
        if ($action === 'status') {
            $rid = post_int('release_id'); $st = post('status');
            $rel = $rid ? q_one('SELECT * FROM releases WHERE release_id = ?', [$rid]) : null;
            if ($rel === null || !can_access_project($u, (int)$rel['project_id'])) { throw new RuleException('Release not found.'); }
            if (!in_array($st, ['Planned', 'In QA', 'Released', 'Cancelled'], true)) { throw new RuleException('Unknown release status.'); }
            if ($rel['status'] === 'Released') { throw new RuleException('A released version cannot change status.'); }
            if ($st === 'Released') {
                $blockers = (int)q_val('SELECT unresolved_high_critical FROM v_release_readiness WHERE release_id = ?', [$rid]);
                if ($blockers > 0 && post('force') !== '1') {
                    throw new RuleException("Release {$rel['version']} still has $blockers unresolved High/Critical defect(s). Tick “release anyway” to override.");
                }
                $pdo->prepare("UPDATE releases SET status = 'Released', released_at = NOW() WHERE release_id = ?")->execute([$rid]);
            } else {
                $pdo->prepare('UPDATE releases SET status = ?, released_at = NULL WHERE release_id = ?')->execute([$st, $rid]);
            }
            flash('success', "Release {$rel['version']} is now $st.");
            redirect('releases.php');
        }
        throw new RuleException('Unknown action.');
    } catch (RuleException $e) {
        $formError = $e->getMessage();
    }
}

/* ============================================================ read */
$rels = q_all("SELECT * FROM v_release_readiness WHERE project_id IN $in ORDER BY project_key, FIELD(status,'In QA','Planned','Released','Cancelled'), target_date", $ids);
$selId = get_int('id');
$sel = null;
foreach ($rels as $r) { if ($selId !== null && (int)$r['release_id'] === $selId) { $sel = $r; } }

page_header('Releases', 'releases');
if ($formError) { echo '<div class="flash error" role="alert">' . e($formError) . '</div>'; }
?>
<div class="grid g-main">
  <section class="card"><h2>Release readiness <span class="stat-pill pill-b"><?= count($rels) ?></span></h2>
    <?php if (!$rels): echo empty_state('No releases yet.'); else: ?>
    <div class="tbl-wrap"><table><thead><tr><th scope="col">Release</th><th scope="col">Status</th><th scope="col">Target</th><th scope="col">Targeted</th>
      <th scope="col">High/Crit open</th><th scope="col">Failed QA</th><th scope="col">Escaped</th><th scope="col">Verdict</th><?= $isPm ? '<th scope="col">Change</th>' : '' ?></tr></thead><tbody>
    <?php foreach ($rels as $r):
        $ready = (int)$r['unresolved_high_critical'] === 0;
        $stCls = ['Planned' => 'st-new', 'In QA' => 'st-in-progress', 'Released' => 'st-verified', 'Cancelled' => 'st-duplicate'][$r['status']]; ?>
      <tr><td><a href="releases.php?id=<?= (int)$r['release_id'] ?>#detail"><strong><?= e($r['project_key']) ?> <?= e($r['version']) ?></strong></a></td>
        <td><span class="badge <?= $stCls ?>"><?= e($r['status']) ?></span></td>
        <td><?= e(fmt_d($r['target_date'])) ?></td><td><?= (int)$r['targeted_defects'] ?></td>
        <td><span class="stat-pill <?= $ready ? 'pill-g' : 'pill-c' ?>"><?= (int)$r['unresolved_high_critical'] ?></span></td>
        <td><?= (int)$r['failed_qa_runs'] ?></td><td><?= (int)$r['escaped_defects'] ?></td>
        <td><?php if (in_array($r['status'], ['Released', 'Cancelled'], true)) { echo '<span class="muted">—</span>'; }
                  else { echo $ready ? '<span class="ready-yes">Ready</span>' : '<span class="ready-no">Not ready</span>'; } ?></td>
        <?php if ($isPm): ?><td>
          <?php if ($r['status'] !== 'Released'): ?>
          <form method="post" data-confirm="Change the status of release <?= e($r['version']) ?>?" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
            <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="release_id" value="<?= (int)$r['release_id'] ?>">
            <label class="sr" for="s<?= (int)$r['release_id'] ?>" style="position:absolute;left:-999px">Status</label>
            <select id="s<?= (int)$r['release_id'] ?>" name="status" style="width:auto"><?= options(['Planned', 'In QA', 'Released', 'Cancelled'], $r['status']) ?></select>
            <label class="chk" style="font-size:12px"><input type="checkbox" name="force" value="1">release anyway</label>
            <button class="btn ghost sm" type="submit">Set</button></form>
          <?php else: ?><span class="muted">locked</span><?php endif; ?></td><?php endif; ?></tr>
    <?php endforeach; ?></tbody></table></div>
    <p class="muted" style="font-size:12.5px;margin-bottom:0">Source: view <code>v_release_readiness</code>. “Ready” means no unresolved High/Critical defect remains (Verified and Closed count as resolved).</p>
    <?php endif; ?>
  </section>

  <?php if ($isPm): ?>
  <section class="card"><h2>New release</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="field"><label class="req" for="n_p">Project</label><select id="n_p" name="project"><?= options_map($projects, (string)($old['project'] ?? ''), true, '— choose —') ?></select></div>
      <div class="field"><label class="req" for="n_v">Version</label><input id="n_v" name="version" type="text" maxlength="30" value="<?= e((string)($old['version'] ?? '')) ?>" placeholder="1.3.0"></div>
      <div class="field"><label for="n_d">Target date</label><input id="n_d" name="target_date" type="date" value="<?= e((string)($old['target_date'] ?? '')) ?>"></div>
      <div class="field"><label for="n_s">Status</label><select id="n_s" name="status"><?= options(['Planned', 'In QA'], (string)($old['status'] ?? 'Planned')) ?></select></div>
      <button class="btn" type="submit">Create release</button></form></section>
  <?php endif; ?>
</div>

<?php if ($sel):
    [$sc, $sp] = defect_scope($u, 'd');
    $blockers = q_all("SELECT d.defect_id, d.defect_key, d.title, d.severity, d.status, a.display_name AS assignee FROM defects d
                       LEFT JOIN users a ON a.user_id = d.assignee_id
                       WHERE d.target_release_id = ? AND d.severity IN ('High','Critical')
                         AND d.status NOT IN ('Verified','Closed','Duplicate','Not Reproducible','Won''t Fix') AND $sc
                       ORDER BY d.severity DESC, d.defect_id", array_merge([$sel['release_id']], $sp));
    $fails = q_all("SELECT tr.test_run_id, tr.build_reference, tr.actual_result, tr.executed_at, d.defect_id, d.defect_key, d.title, d.status
                    FROM test_runs tr JOIN defects d ON d.defect_id = tr.defect_id
                    WHERE d.target_release_id = ? AND tr.result = 'Fail' AND $sc ORDER BY tr.executed_at DESC", array_merge([$sel['release_id']], $sp));
    $esc = q_all("SELECT d.defect_id, d.defect_key, d.title, d.severity, d.status FROM defects d
                  WHERE d.discovered_release_id = ? AND d.is_escaped = 1 AND $sc ORDER BY d.defect_id", array_merge([$sel['release_id']], $sp));
?>
<section id="detail" class="card" style="margin-top:16px"><h2>Release <?= e($sel['project_key']) ?> <?= e($sel['version']) ?> — detail</h2>
  <div class="grid g3">
    <div><h3>Unresolved High / Critical <span class="stat-pill <?= $blockers ? 'pill-c' : 'pill-g' ?>"><?= count($blockers) ?></span></h3>
      <?php if (!$blockers): echo empty_state('None. Nothing blocks this release.'); else: foreach ($blockers as $b): ?>
        <div class="comment"><a class="mono" href="defect.php?id=<?= (int)$b['defect_id'] ?>"><?= e($b['defect_key']) ?></a> <?= badge_sev($b['severity']) ?> <?= badge_status($b['status']) ?><br><?= e($b['title']) ?>
        <br><small class="muted"><?= $b['assignee'] ? e($b['assignee']) : 'Unassigned' ?></small></div>
      <?php endforeach; endif; ?></div>
    <div><h3>Failed QA items <span class="stat-pill pill-a"><?= count($fails) ?></span></h3>
      <?php if (!$fails): echo empty_state('No failed QA runs.'); else: foreach ($fails as $f): ?>
        <div class="comment"><a class="mono" href="defect.php?id=<?= (int)$f['defect_id'] ?>"><?= e($f['defect_key']) ?></a> run #<?= (int)$f['test_run_id'] ?> <span class="mono"><?= e($f['build_reference']) ?></span><br>
        <?= e($f['title']) ?><br><small class="muted"><?= e((string)$f['actual_result']) ?></small></div>
      <?php endforeach; endif; ?></div>
    <div><h3>Escaped into this release <span class="stat-pill pill-v"><?= count($esc) ?></span></h3>
      <?php if (!$esc): echo empty_state('No escaped defects.'); else: foreach ($esc as $x): ?>
        <div class="comment"><a class="mono" href="defect.php?id=<?= (int)$x['defect_id'] ?>"><?= e($x['defect_key']) ?></a> <?= badge_sev($x['severity']) ?> <?= badge_status($x['status']) ?><br><?= e($x['title']) ?></div>
      <?php endforeach; endif; ?></div>
  </div>
</section>
<?php endif;
page_footer();
