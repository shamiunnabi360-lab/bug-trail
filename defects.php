<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$u = require_login();
[$sc, $sp] = defect_scope($u, 'd');

/* ---------------------------------------------------------- read filters */
$f = [
    'q'         => get_str('q'),
    'project'   => get_int('project'),
    'status'    => get_str('status'),
    'severity'  => get_str('severity'),
    'priority'  => get_str('priority'),
    'assignee'  => get_str('assignee'),         // user id or "none"
    'component' => get_int('component'),
    'from'      => get_str('from'),
    'to'        => get_str('to'),
    'open'      => get_str('open') === '1',
    'escaped'   => get_str('escaped') === '1',
    'reopened'  => get_str('reopened') === '1',
];
$sorts = [
    'key' => 'd.defect_id', 'title' => 'd.title', 'status' => 'd.status', 'severity' => 'd.severity',
    'priority' => 'd.priority', 'created' => 'd.created_at', 'updated' => 'd.updated_at',
];
$sort = isset($sorts[get_str('sort')]) ? get_str('sort') : 'created';
$dir  = get_str('dir') === 'asc' ? 'ASC' : 'DESC';
$page = max(1, get_int('page') ?? 1);
$size = (int)app_cfg('app', 'page_size', 10);

/* ----------------------------------------------------------- build query */
$where = [$sc];
$p = $sp;
if ($f['q'] !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
    $where[] = '(d.title LIKE ? OR d.defect_key LIKE ? OR d.description LIKE ?)';
    array_push($p, $like, $like, $like);
}
if ($f['project'] !== null)  { $where[] = 'd.project_id = ?';   $p[] = $f['project']; }
if (in_list($f['status'], STATUSES))     { $where[] = 'd.status = ?';   $p[] = $f['status']; }
if (in_list($f['severity'], SEVERITIES)) { $where[] = 'd.severity = ?'; $p[] = $f['severity']; }
if (in_list($f['priority'], PRIORITIES)) { $where[] = 'd.priority = ?'; $p[] = $f['priority']; }
if ($f['assignee'] === 'none')           { $where[] = 'd.assignee_id IS NULL'; }
elseif (ctype_digit($f['assignee']) && $f['assignee'] !== '') { $where[] = 'd.assignee_id = ?'; $p[] = (int)$f['assignee']; }
if ($f['component'] !== null) { $where[] = 'd.component_id = ?'; $p[] = $f['component']; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) { $where[] = 'd.created_at >= ?'; $p[] = $f['from'] . ' 00:00:00'; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to']))   { $where[] = 'd.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $p[] = $f['to']; }
if ($f['open'])     { $where[] = open_status_sql('d'); }
if ($f['escaped'])  { $where[] = 'd.is_escaped = 1'; }
if ($f['reopened']) { $where[] = 'd.reopen_count > 0'; }
$W = implode(' AND ', $where);

$total = (int)q_val("SELECT COUNT(*) FROM defects d WHERE $W", $p);
$pages = max(1, (int)ceil($total / $size));
$page  = min($page, $pages);
$offset = ($page - 1) * $size;
$order = $sorts[$sort] . ' ' . $dir . ', d.defect_id DESC';        // whitelisted identifiers only

$rows = q_all("SELECT d.defect_id, d.defect_key, d.title, d.status, d.severity, d.priority, d.is_escaped, d.reopen_count, d.created_at,
                      p.project_key, c.name AS component, asg.display_name AS assignee
               FROM defects d
               JOIN projects p ON p.project_id = d.project_id
               LEFT JOIN components c ON c.component_id = d.component_id
               LEFT JOIN users asg ON asg.user_id = d.assignee_id
               WHERE $W ORDER BY $order LIMIT $size OFFSET $offset", $p);

/* lookup lists for the filter bar */
$projects = projects_map($u);
[$in, $ids] = in_clause(accessible_project_ids($u));
$compRows = q_all("SELECT component_id, CONCAT(name) AS label FROM components WHERE project_id IN $in ORDER BY name", $ids);
$comps = [];
foreach ($compRows as $r) { $comps[$r['component_id']] = $r['label']; }
$devs = [];
foreach (q_all("SELECT u.user_id, u.display_name FROM users u
                WHERE u.role = 'Developer' AND u.is_active = 1
                  AND u.user_id IN (SELECT m.user_id FROM project_members m WHERE m.project_id IN $in)
                ORDER BY u.display_name", $ids) as $r) {
    $devs[$r['user_id']] = $r['display_name'];
}

function sort_link(string $key, string $label, string $cur, string $dir): string
{
    $nd = ($cur === $key && $dir === 'ASC') ? 'desc' : 'asc';
    $arrow = $cur === $key ? ($dir === 'ASC' ? ' ▲' : ' ▼') : '';
    return '<a href="' . e(qs(['sort' => $key, 'dir' => $nd, 'page' => null])) . '">' . e($label) . $arrow . '</a>';
}

page_header('Defects', 'defects');
?>
<form class="card" method="get" aria-label="Filter defects" style="margin-bottom:16px">
  <div class="filters">
    <div><label for="q">Search</label><input id="q" type="text" name="q" value="<?= e($f['q']) ?>" placeholder="title, key, text"></div>
    <div><label for="project">Project</label><select id="project" name="project"><?= options_map($projects, (string)$f['project'], true, '— all —') ?></select></div>
    <div><label for="status">Status</label><select id="status" name="status"><?= options(STATUSES, $f['status'], true) ?></select></div>
    <div><label for="severity">Severity</label><select id="severity" name="severity"><?= options(SEVERITIES, $f['severity'], true) ?></select></div>
    <div><label for="priority">Priority</label><select id="priority" name="priority"><?= options(PRIORITIES, $f['priority'], true) ?></select></div>
    <div><label for="assignee">Assignee</label>
      <select id="assignee" name="assignee"><option value="">— any —</option><option value="none"<?= $f['assignee'] === 'none' ? ' selected' : '' ?>>Unassigned</option><?= options_map($devs, $f['assignee']) ?></select></div>
    <div><label for="component">Component</label><select id="component" name="component"><?= options_map($comps, (string)$f['component'], true, '— any —') ?></select></div>
    <div><label for="from">Created from</label><input id="from" type="date" name="from" value="<?= e($f['from']) ?>"></div>
    <div><label for="to">Created to</label><input id="to" type="date" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="chk"><input id="open" type="checkbox" name="open" value="1" <?= $f['open'] ? 'checked' : '' ?>><label for="open" style="margin:0">Open only</label></div>
    <div class="chk"><input id="escaped" type="checkbox" name="escaped" value="1" <?= $f['escaped'] ? 'checked' : '' ?>><label for="escaped" style="margin:0">Escaped</label></div>
    <div class="chk"><input id="reopened" type="checkbox" name="reopened" value="1" <?= $f['reopened'] ? 'checked' : '' ?>><label for="reopened" style="margin:0">Reopened</label></div>
  </div>
  <div style="margin-top:12px;display:flex;gap:8px"><button class="btn blue" type="submit">Apply filters</button><a class="btn ghost" href="defects.php">Clear</a></div>
</form>

<p class="muted" aria-live="polite"><?= $total ?> defect<?= $total === 1 ? '' : 's' ?> found</p>
<?php if (!$rows): echo '<div class="card">' . empty_state('No defects match these filters.') . '</div>'; else: ?>
<div class="tbl-wrap"><table>
  <thead><tr>
    <th scope="col"><?= sort_link('key', 'Key', $sort, $dir) ?></th>
    <th scope="col"><?= sort_link('title', 'Title', $sort, $dir) ?></th>
    <th scope="col">Project</th>
    <th scope="col"><?= sort_link('status', 'Status', $sort, $dir) ?></th>
    <th scope="col"><?= sort_link('severity', 'Severity', $sort, $dir) ?></th>
    <th scope="col"><?= sort_link('priority', 'Priority', $sort, $dir) ?></th>
    <th scope="col">Assignee</th>
    <th scope="col"><?= sort_link('created', 'Created', $sort, $dir) ?></th>
  </tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="key"><a href="defect.php?id=<?= (int)$r['defect_id'] ?>"><?= e($r['defect_key']) ?></a></td>
      <td><a href="defect.php?id=<?= (int)$r['defect_id'] ?>"><?= e($r['title']) ?></a>
        <?= $r['is_escaped'] ? ' <span class="badge tag-esc">escaped</span>' : '' ?>
        <?= (int)$r['reopen_count'] > 0 ? ' <span class="badge st-reopened">reopened ×' . (int)$r['reopen_count'] . '</span>' : '' ?>
        <?php if ($r['component']): ?><br><small class="muted"><?= e($r['component']) ?></small><?php endif; ?></td>
      <td><?= e($r['project_key']) ?></td>
      <td><?= badge_status($r['status']) ?></td>
      <td><?= badge_sev($r['severity']) ?></td>
      <td><?= badge_pri($r['priority']) ?></td>
      <td><?= $r['assignee'] ? e($r['assignee']) : '<span class="muted">Unassigned</span>' ?></td>
      <td><?= e(fmt_d($r['created_at'])) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<nav class="pager" aria-label="Pagination">
  <span class="muted">Page <?= $page ?> of <?= $pages ?></span>
  <span class="pages">
    <?php if ($page > 1): ?><a href="<?= e(qs(['page' => $page - 1])) ?>">‹ Prev</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++):
        echo $i === $page ? '<span class="cur" aria-current="page">' . $i . '</span>' : '<a href="' . e(qs(['page' => $i])) . '">' . $i . '</a>';
    endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e(qs(['page' => $page + 1])) ?>">Next ›</a><?php endif; ?>
  </span>
</nav>
<?php endif;
page_footer();
