<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/workflow.php';

$u = require_role([ROLE_PM, ROLE_ADMIN]);
$isPm = $u['role'] === ROLE_PM;
$formError = '';
$old = [];

if (is_post()) {
    csrf_verify();
    require_role([ROLE_PM]);
    $old = $_POST;
    $pdo = db();
    try {
        $action = post('action');
        if ($action === 'project') {
            $key = strtoupper(post('project_key')); $name = post('name');
            if (!preg_match('/^[A-Z][A-Z0-9]{1,9}$/', $key)) { throw new RuleException('Project key must be 2–10 letters/digits starting with a letter (e.g. CP).'); }
            if ($name === '' || mb_strlen($name) > 100) { throw new RuleException('Project name is required (max 100 characters).'); }
            if (mb_strlen(post('description')) > 5000) { throw new RuleException('Description is too long (max 5000 characters).'); }
            if (q_val('SELECT COUNT(*) FROM projects WHERE project_key = ?', [$key])) { throw new RuleException("Project key $key is already used."); }
            $pdo->beginTransaction();
            $pdo->prepare('INSERT INTO projects (project_key, name, description, created_by) VALUES (?,?,?,?)')->execute([$key, $name, post('description') ?: null, $u['user_id']]);
            $pid = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO project_members (project_id, user_id, project_role) VALUES (?,?,'Owner')")->execute([$pid, $u['user_id']]);
            $pdo->commit();
            flash('success', "Project $key created. Ask an administrator to add team members.");
            redirect('projects.php');
        }
        if ($action === 'component') {
            $pid = post_int('project'); $name = post('name');
            if ($pid === null || !can_access_project($u, $pid)) { throw new RuleException('Choose one of your projects.'); }
            if ($name === '' || mb_strlen($name) > 80) { throw new RuleException('Component name is required (max 80 characters).'); }
            if (q_val('SELECT COUNT(*) FROM components WHERE project_id = ? AND name = ?', [$pid, $name])) { throw new RuleException('That component already exists in the project.'); }
            $pdo->prepare('INSERT INTO components (project_id, name) VALUES (?,?)')->execute([$pid, $name]);
            flash('success', "Component “{$name}” added.");
            redirect('projects.php');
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

[$in, $ids] = in_clause(accessible_project_ids($u));
$rows = q_all("SELECT * FROM v_defect_summary_by_project WHERE project_id IN $in ORDER BY project_key", $ids);
$compBy = [];
foreach (q_all("SELECT project_id, name FROM components WHERE project_id IN $in ORDER BY name", $ids) as $c) { $compBy[$c['project_id']][] = $c['name']; }
$memBy = [];
foreach (q_all("SELECT m.project_id, u.display_name, u.role FROM project_members m JOIN users u ON u.user_id = m.user_id WHERE m.project_id IN $in ORDER BY u.display_name", $ids) as $m) { $memBy[$m['project_id']][] = $m['display_name']; }
$projects = projects_map($u);

page_header('Projects', 'projects');
if ($formError) { echo '<div class="flash error" role="alert">' . e($formError) . '</div>'; }
?>
<div class="grid g-main">
  <section class="stack">
    <?php if (!$rows): echo '<div class="card">' . empty_state('No projects yet.') . '</div>'; endif;
    foreach ($rows as $r): ?>
    <article class="card">
      <h2><span class="badge st-new mono"><?= e($r['project_key']) ?></span> <?= e($r['project_name']) ?></h2>
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
        <span class="stat-pill pill-b"><?= (int)$r['total_defects'] ?> total</span><span class="stat-pill pill-a"><?= (int)$r['open_defects'] ?> open</span>
        <span class="stat-pill pill-g"><?= (int)$r['closed_defects'] ?> closed</span><span class="stat-pill pill-c"><?= (int)$r['critical_open'] ?> critical open</span>
        <span class="stat-pill pill-v"><?= (int)$r['escaped_defects'] ?> escaped</span></div>
      <dl class="kv"><dt>Components</dt><dd><?= isset($compBy[$r['project_id']]) ? e(implode(', ', $compBy[$r['project_id']])) : '<span class="muted">none</span>' ?></dd>
        <dt>Members</dt><dd><?= isset($memBy[$r['project_id']]) ? e(implode(', ', $memBy[$r['project_id']])) : '<span class="muted">none</span>' ?></dd></dl>
      <p style="margin-bottom:0"><a href="defects.php?project=<?= (int)$r['project_id'] ?>">View defects →</a></p>
    </article>
    <?php endforeach; ?>
    <p class="muted" style="font-size:12.5px">Source: view <code>v_defect_summary_by_project</code>.</p>
  </section>
  <?php if ($isPm): ?>
  <section class="stack">
    <div class="card"><h2>New project</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="project">
        <div class="field"><label class="req" for="p_k">Key</label><input id="p_k" name="project_key" type="text" maxlength="10" value="<?= e((string)($old['project_key'] ?? '')) ?>" placeholder="CP"></div>
        <div class="field"><label class="req" for="p_n">Name</label><input id="p_n" name="name" type="text" maxlength="100" value="<?= e((string)($old['name'] ?? '')) ?>"></div>
        <div class="field"><label for="p_d">Description</label><textarea id="p_d" name="description"><?= e((string)($old['description'] ?? '')) ?></textarea></div>
        <button class="btn" type="submit">Create project</button></form></div>
    <div class="card"><h2>New component</h2>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="component">
        <div class="field"><label class="req" for="c_p">Project</label><select id="c_p" name="project"><?= options_map($projects, (string)($old['project'] ?? ''), true, '— choose —') ?></select></div>
        <div class="field"><label class="req" for="c_n">Name</label><input id="c_n" name="name" type="text" maxlength="80"></div>
        <button class="btn blue" type="submit">Add component</button></form></div>
  </section>
  <?php endif; ?>
</div>
<?php page_footer();
