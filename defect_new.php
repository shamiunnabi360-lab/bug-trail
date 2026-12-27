<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/workflow.php';

$u = require_role([ROLE_REP, ROLE_QA, ROLE_PM]);
$projects = projects_map($u);

$v = ['project' => (string)(get_int('project') ?? ''), 'component' => '', 'title' => '', 'description' => '', 'severity' => 'Medium',
      'priority' => 'Medium', 'steps' => '', 'expected' => '', 'actual' => '', 'environment' => '', 'confirm_dup' => ''];
$errors = [];
$dups = [];

if (is_post()) {
    csrf_verify();
    foreach ($v as $k => $_) { $v[$k] = post($k); }

    $pid = ctype_digit($v['project']) ? (int)$v['project'] : 0;
    $cid = ctype_digit($v['component']) && $v['component'] !== '' ? (int)$v['component'] : null;

    if ($pid === 0 || !isset($projects[$pid]) || !can_access_project($u, $pid)) { $errors['project'] = 'Choose a project you belong to.'; }
    if ($v['title'] === '' || mb_strlen($v['title']) < 5) { $errors['title'] = 'Title is required (at least 5 characters).'; }
    elseif (mb_strlen($v['title']) > 200) { $errors['title'] = 'Title must be 200 characters or fewer.'; }
    if ($v['description'] === '') { $errors['description'] = 'Description is required.'; }
    elseif (mb_strlen($v['description']) > 5000) { $errors['description'] = 'Description is too long (max 5000 characters).'; }
    if (mb_strlen($v['steps']) > 5000) { $errors['steps'] = 'Steps to reproduce must be 5000 characters or fewer.'; }
    if (mb_strlen($v['expected']) > 5000) { $errors['expected'] = 'Expected result must be 5000 characters or fewer.'; }
    if (mb_strlen($v['actual']) > 5000) { $errors['actual'] = 'Actual result must be 5000 characters or fewer.'; }
    if (!in_list($v['severity'], SEVERITIES)) { $errors['severity'] = 'Choose a valid severity.'; }
    if (!in_list($v['priority'], PRIORITIES)) { $errors['priority'] = 'Choose a valid priority.'; }
    if (mb_strlen($v['environment']) > 200) { $errors['environment'] = 'Environment must be 200 characters or fewer.'; }
    if ($cid !== null && !$errors) {
        $ok = q_val('SELECT COUNT(*) FROM components WHERE component_id = ? AND project_id = ?', [$cid, $pid]);
        if (!$ok) { $errors['component'] = 'That component does not belong to the selected project.'; }
    }

    if (!$errors) {
        $dups = find_duplicates($pid, $cid, $v['title']);
        if ($dups && $v['confirm_dup'] !== '1') {
            $errors['dup'] = 'Possible duplicates found (advisory, matched on project, component and normalised title). Tick the box to file anyway.';
        }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('INSERT INTO defects (defect_key, project_id, component_id, reporter_id, title, title_norm, description,
                    reproduction_steps, expected_result, actual_result, environment, severity, priority, status)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,\'New\')');
            // Temporary key is exactly 12 characters (defects.defect_key is VARCHAR(12))
            // and is replaced by e.g. BT-000018 right after the insert.
            $st->execute(['TMP' . bin2hex(random_bytes(4)), $pid, $cid, $u['user_id'], $v['title'], normalize_title($v['title']), $v['description'],
                $v['steps'] ?: null, $v['expected'] ?: null, $v['actual'] ?: null, $v['environment'] ?: null, $v['severity'], $v['priority']]);
            $id  = (int)$pdo->lastInsertId();
            $key = make_defect_key($id);
            $pdo->prepare('UPDATE defects SET defect_key = ? WHERE defect_id = ?')->execute([$key, $id]);
            add_history($id, (int)$u['user_id'], 'created', null, 'New', 'Defect reported');
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        flash('success', "Defect $key created.");
        redirect('defect.php?id=' . $id);
    }
}

$comps = [];
foreach (q_all('SELECT c.component_id, CONCAT(p.project_key, \' / \', c.name) AS label FROM components c JOIN projects p ON p.project_id = c.project_id
                WHERE c.project_id IN ' . in_clause(accessible_project_ids($u))[0] . ' ORDER BY p.project_key, c.name', in_clause(accessible_project_ids($u))[1]) as $r) {
    $comps[$r['component_id']] = $r['label'];
}

function field_err(array $errors, string $k): string
{
    return isset($errors[$k]) ? '<div class="err" role="alert">' . e($errors[$k]) . '</div>' : '';
}

page_header('Report a defect', 'new');
if ($errors) { echo '<div class="flash error" role="alert">Please fix the highlighted fields.</div>'; }
?>
<form method="post" class="card" novalidate style="max-width:860px">
  <?= csrf_field() ?>
  <fieldset><legend>Required details</legend>
    <div class="form-row">
      <div class="field"><label class="req" for="project">Project</label>
        <select id="project" name="project" required><?= options_map($projects, $v['project'], true, '— choose —') ?></select><?= field_err($errors, 'project') ?></div>
      <div class="field"><label for="component">Component</label>
        <select id="component" name="component"><?= options_map($comps, $v['component'], true, '— none —') ?></select><?= field_err($errors, 'component') ?>
        <div class="hint">Must belong to the project above.</div></div>
    </div>
    <div class="field"><label class="req" for="title">Title</label>
      <input id="title" name="title" type="text" maxlength="200" value="<?= e($v['title']) ?>" required><?= field_err($errors, 'title') ?></div>
    <div class="field"><label class="req" for="description">Description</label>
      <textarea id="description" name="description" required><?= e($v['description']) ?></textarea><?= field_err($errors, 'description') ?></div>
    <div class="form-row">
      <div class="field"><label class="req" for="severity">Severity</label><select id="severity" name="severity"><?= options(SEVERITIES, $v['severity']) ?></select><?= field_err($errors, 'severity') ?></div>
      <div class="field"><label class="req" for="priority">Priority</label><select id="priority" name="priority"><?= options(PRIORITIES, $v['priority']) ?></select><?= field_err($errors, 'priority') ?>
        <div class="hint">A manager can change this during triage.</div></div>
    </div>
  </fieldset>
  <fieldset><legend>Reproduction details (optional)</legend>
    <div class="field"><label for="steps">Steps to reproduce</label><textarea id="steps" name="steps"><?= e($v['steps']) ?></textarea></div>
    <div class="form-row">
      <div class="field"><label for="expected">Expected result</label><textarea id="expected" name="expected"><?= e($v['expected']) ?></textarea></div>
      <div class="field"><label for="actual">Actual result</label><textarea id="actual" name="actual"><?= e($v['actual']) ?></textarea></div>
    </div>
    <div class="field"><label for="environment">Environment</label><input id="environment" name="environment" type="text" maxlength="200" value="<?= e($v['environment']) ?>" placeholder="Browser, OS, build"><?= field_err($errors, 'environment') ?></div>
  </fieldset>
  <?php if (isset($errors['dup'])): ?>
    <div class="flash warn" role="alert"><?= e($errors['dup']) ?>
      <ul><?php foreach ($dups as $d): ?><li><a href="defect.php?id=<?= (int)$d['defect_id'] ?>" target="_blank" rel="noopener"><?= e($d['defect_key']) ?></a> — <?= e($d['title']) ?> (<?= e($d['status']) ?>)</li><?php endforeach; ?></ul>
      <label class="chk"><input type="checkbox" name="confirm_dup" value="1"> File it anyway</label></div>
  <?php endif; ?>
  <button class="btn" type="submit">Create defect</button>
  <a class="btn ghost" href="defects.php">Cancel</a>
</form>
<?php page_footer();
