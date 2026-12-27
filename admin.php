<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/workflow.php';
require __DIR__ . '/includes/sqlrunner.php';

$u = require_role([ROLE_ADMIN]);
$roles = [ROLE_REP, ROLE_DEV, ROLE_QA, ROLE_PM, ROLE_ADMIN];
$formError = '';
$old = [];

if (is_post()) {
    csrf_verify();
    $old = $_POST;
    $action = post('action');
    $pdo = db();
    try {
        switch ($action) {
            case 'user':
                $name = post('display_name'); $email = strtolower(post('email')); $role = post('role'); $pw = (string)($_POST['password'] ?? '');
                if ($name === '' || mb_strlen($name) > 80) { throw new RuleException('Display name is required (max 80 characters).'); }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) { throw new RuleException('Enter a valid email address.'); }
                if (!in_array($role, $roles, true)) { throw new RuleException('Choose a valid role.'); }
                if (strlen($pw) < 8) { throw new RuleException('Password must be at least 8 characters.'); }
                if (q_val('SELECT COUNT(*) FROM users WHERE email = ?', [$email])) { throw new RuleException('That email is already registered.'); }
                $pdo->prepare('INSERT INTO users (display_name, email, password_hash, role) VALUES (?,?,?,?)')->execute([$name, $email, password_hash($pw, PASSWORD_DEFAULT), $role]);
                flash('success', "User $email created.");
                break;

            case 'toggle':
                $uid = post_int('user_id');
                if ($uid === null) { throw new RuleException('Unknown user.'); }
                if ($uid === (int)$u['user_id']) { throw new RuleException('You cannot deactivate your own account.'); }
                $st = $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE user_id = ?');
                $st->execute([$uid]);
                if ($st->rowCount() === 0) { throw new RuleException('User not found.'); }
                flash('success', 'User status updated. (Users are deactivated, never deleted, to keep audit history.)');
                break;

            case 'member':
                $uid = post_int('user_id'); $pid = post_int('project');
                if ($uid === null || $pid === null || !q_val('SELECT COUNT(*) FROM users WHERE user_id = ?', [$uid]) || !q_val('SELECT COUNT(*) FROM projects WHERE project_id = ?', [$pid])) {
                    throw new RuleException('Choose a user and a project.');
                }
                if (q_val('SELECT COUNT(*) FROM project_members WHERE project_id = ? AND user_id = ?', [$pid, $uid])) { throw new RuleException('That user is already a member.'); }
                $pdo->prepare("INSERT INTO project_members (project_id, user_id, project_role) VALUES (?,?,'Member')")->execute([$pid, $uid]);
                flash('success', 'Project member added.');
                break;

            case 'unmember':
                $uid = post_int('user_id'); $pid = post_int('project');
                if ($uid === null || $pid === null) { throw new RuleException('Unknown membership.'); }
                $pdo->prepare('DELETE FROM project_members WHERE project_id = ? AND user_id = ?')->execute([$pid, $uid]);
                flash('success', 'Project member removed.');
                break;

            case 'reset':
                if (!app_cfg('app', 'allow_reset', false)) { throw new RuleException('Reset is disabled in config/config.php.'); }
                if (post('confirm') !== 'RESET') { throw new RuleException('Type RESET (capitals) to confirm.'); }
                $seed = sql_retarget((string)file_get_contents(BT_ROOT . '/database/seed.sql'), (string)app_cfg('db', 'name', 'bugtrail'));
                $n = sql_run_script($pdo, $seed);
                flash('success', "Demo data reset ($n statements). All accounts use the password Demo@1234 again.");
                break;

            default:
                throw new RuleException('Unknown action.');
        }
        redirect('admin.php');
    } catch (RuleException $e) {
        $formError = $e->getMessage();
    } catch (PDOException $e) {
        error_log('[BugTrail admin] ' . $e->getMessage());
        $formError = $action === 'reset'
            ? 'Reset failed. The database account probably lacks TRUNCATE/DROP privileges (see README, “Least-privilege account”).'
            : 'The database rejected that change.';
    }
}

$users = q_all('SELECT user_id, display_name, email, role, is_active, created_at FROM users ORDER BY user_id');
$projects = [];
foreach (q_all('SELECT project_id, CONCAT(project_key, \' · \', name) AS l FROM projects ORDER BY project_key') as $r) { $projects[$r['project_id']] = $r['l']; }
$userMap = [];
foreach ($users as $r) { $userMap[$r['user_id']] = $r['display_name'] . ' (' . $r['role'] . ')'; }
$members = q_all('SELECT m.project_id, m.user_id, u.display_name, p.project_key FROM project_members m
                  JOIN users u ON u.user_id = m.user_id JOIN projects p ON p.project_id = m.project_id ORDER BY p.project_key, u.display_name');

$fe = get_str('event'); $fk = strtoupper(get_str('key'));
$aw = []; $ap = [];
if ($fe !== '' && preg_match('/^[a-z_]{1,30}$/', $fe)) { $aw[] = 'h.event_type = ?'; $ap[] = $fe; }
if ($fk !== '' && preg_match('/^[A-Z0-9-]{1,20}$/', $fk)) { $aw[] = 'd.defect_key = ?'; $ap[] = $fk; }
$audit = q_all('SELECT h.history_id, h.event_type, h.old_value, h.new_value, h.note, h.created_at, d.defect_id, d.defect_key, a.display_name AS actor
                FROM defect_history h JOIN defects d ON d.defect_id = h.defect_id JOIN users a ON a.user_id = h.actor_id'
                . ($aw ? ' WHERE ' . implode(' AND ', $aw) : '') . ' ORDER BY h.created_at DESC, h.history_id DESC LIMIT 60', $ap);
$events = array_column(q_all('SELECT DISTINCT event_type FROM defect_history ORDER BY event_type'), 'event_type');

page_header('Administration', 'admin');
if ($formError) { echo '<div class="flash error" role="alert">' . e($formError) . '</div>'; }
?>
<div class="grid g-main">
  <section class="card"><h2>Demo users <span class="stat-pill pill-b"><?= count($users) ?></span></h2>
    <div class="tbl-wrap"><table><thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Active</th><th scope="col"></th></tr></thead><tbody>
    <?php foreach ($users as $r): ?><tr><td><?= e($r['display_name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['role']) ?></td>
      <td><?= $r['is_active'] ? '<span class="stat-pill pill-g">active</span>' : '<span class="stat-pill pill-c">inactive</span>' ?></td>
      <td><?php if ((int)$r['user_id'] !== (int)$u['user_id']): ?>
        <form method="post" data-confirm="<?= $r['is_active'] ? 'Deactivate' : 'Reactivate' ?> this user?"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= (int)$r['user_id'] ?>">
          <button class="btn ghost sm" type="submit"><?= $r['is_active'] ? 'Deactivate' : 'Reactivate' ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  </section>
  <section class="card"><h2>New user</h2>
    <form method="post" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="user">
      <div class="field"><label class="req" for="u_n">Display name</label><input id="u_n" name="display_name" type="text" maxlength="80" value="<?= e((string)($old['display_name'] ?? '')) ?>"></div>
      <div class="field"><label class="req" for="u_e">Email</label><input id="u_e" name="email" type="email" maxlength="120" value="<?= e((string)($old['email'] ?? '')) ?>"></div>
      <div class="field"><label class="req" for="u_r">Role</label><select id="u_r" name="role"><?= options($roles, (string)($old['role'] ?? ROLE_REP)) ?></select></div>
      <div class="field"><label class="req" for="u_p">Password</label><input id="u_p" name="password" type="password" minlength="8" autocomplete="new-password"><div class="hint">Stored with password_hash (bcrypt); never in plain text.</div></div>
      <button class="btn" type="submit">Create user</button></form></section>
</div>

<div class="grid g2" style="margin-top:16px">
  <section class="card"><h2>Project membership</h2>
    <form method="post" style="display:grid;gap:10px;grid-template-columns:1fr 1fr auto;align-items:end"><?= csrf_field() ?><input type="hidden" name="action" value="member">
      <div><label for="m_p">Project</label><select id="m_p" name="project"><?= options_map($projects, '', true, '— choose —') ?></select></div>
      <div><label for="m_u">User</label><select id="m_u" name="user_id"><?= options_map($userMap, '', true, '— choose —') ?></select></div>
      <button class="btn blue" type="submit">Add</button></form>
    <div class="tbl-wrap" style="margin-top:12px"><table><thead><tr><th scope="col">Project</th><th scope="col">Member</th><th scope="col"></th></tr></thead><tbody>
    <?php foreach ($members as $m): ?><tr><td><?= e($m['project_key']) ?></td><td><?= e($m['display_name']) ?></td>
      <td><form method="post" data-confirm="Remove this member from the project?"><?= csrf_field() ?><input type="hidden" name="action" value="unmember"><input type="hidden" name="user_id" value="<?= (int)$m['user_id'] ?>"><input type="hidden" name="project" value="<?= (int)$m['project_id'] ?>">
        <button class="btn ghost sm" type="submit">Remove</button></form></td></tr><?php endforeach; ?></tbody></table></div></section>

  <section class="card"><h2>Reset demo data</h2>
    <div class="flash warn"><b>Warning:</b> this deletes <b>all</b> defects, history, test data, users and projects, then reloads the labelled demo seed.</div>
    <?php if (app_cfg('app', 'allow_reset', false)): ?>
    <form method="post" data-confirm="This permanently erases all BugTrail data and reloads the demo seed. Continue?"><?= csrf_field() ?><input type="hidden" name="action" value="reset">
      <div class="field"><label for="r_c">Type <code>RESET</code> to confirm</label><input id="r_c" name="confirm" type="text" autocomplete="off"></div>
      <button class="btn danger" type="submit">Reset to demo seed</button></form>
    <?php else: ?><p class="muted">Disabled in <code>config/config.php</code> (<code>allow_reset</code>).</p><?php endif; ?></section>
</div>

<section class="card" style="margin-top:16px"><h2>Audit trail <span class="muted" style="font-weight:400">latest 60 events across all projects</span></h2>
  <form method="get" style="display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-bottom:12px">
    <div><label for="a_k">Defect key</label><input id="a_k" name="key" type="text" value="<?= e($fk) ?>" placeholder="BT-000003"></div>
    <div><label for="a_e">Event</label><select id="a_e" name="event"><?= options($events, $fe, true) ?></select></div>
    <button class="btn blue sm" type="submit">Filter</button><a class="btn ghost sm" href="admin.php">Clear</a></form>
  <?php if (!$audit): echo empty_state('No history events match.'); else: ?>
  <div class="tbl-wrap"><table><thead><tr><th scope="col">When</th><th scope="col">Defect</th><th scope="col">Event</th><th scope="col">Change</th><th scope="col">Actor</th><th scope="col">Note</th></tr></thead><tbody>
  <?php foreach ($audit as $h): ?><tr><td><?= e(fmt_dt($h['created_at'])) ?></td><td><a class="mono" href="defect.php?id=<?= (int)$h['defect_id'] ?>"><?= e($h['defect_key']) ?></a></td>
    <td><?= e(str_replace('_', ' ', $h['event_type'])) ?></td><td><?= $h['old_value'] !== null ? e($h['old_value']) . ' → ' : '' ?><b><?= e((string)$h['new_value']) ?></b></td>
    <td><?= e($h['actor']) ?></td><td><?= e((string)$h['note']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<?php page_footer();
