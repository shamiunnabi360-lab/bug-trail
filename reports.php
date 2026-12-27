<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$u = require_role([ROLE_PM, ROLE_QA, ROLE_ADMIN]);
[$sc, $sp] = defect_scope($u, 'd');

/* optional date window on defect creation date */
$from = get_str('from'); $to = get_str('to');
$where = [$sc]; $p = $sp;
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'd.created_at >= ?'; $p[] = $from . ' 00:00:00'; } else { $from = ''; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $where[] = 'd.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $p[] = $to; } else { $to = ''; }
$W = implode(' AND ', $where);

$k = q_one("SELECT COUNT(*) AS total,
                   COALESCE(SUM(d.is_escaped), 0) AS `escaped`,
                   COALESCE(SUM(d.reopen_count > 0), 0) AS reopened,
                   AVG(CASE WHEN d.status = 'Closed' THEN TIMESTAMPDIFF(HOUR, d.created_at, d.closed_at) END) / 24 AS avg_days
            FROM defects d WHERE $W", $p) ?? ['total' => 0, 'escaped' => 0, 'reopened' => 0, 'avg_days' => null];
$everClosed = (int)q_val("SELECT COUNT(DISTINCT h.defect_id) FROM defect_history h JOIN defects d ON d.defect_id = h.defect_id
                          WHERE h.event_type = 'status_change' AND h.new_value = 'Closed' AND $W", $p);
$reopenRate  = $everClosed > 0 ? 100 * (int)$k['reopened'] / $everClosed : 0;
$escapedRate = (int)$k['total'] > 0 ? 100 * (int)$k['escaped'] / (int)$k['total'] : 0;

$byStatus = q_all("SELECT d.status, COUNT(*) AS n FROM defects d WHERE $W GROUP BY d.status ORDER BY n DESC", $p);
$bySev    = q_all("SELECT d.severity, COUNT(*) AS n, SUM(" . open_status_sql('d') . ") AS open_n FROM defects d WHERE $W GROUP BY d.severity ORDER BY d.severity DESC", $p);
$byComp   = q_all("SELECT p.project_key, COALESCE(c.name, '(no component)') AS component, COUNT(*) AS n, SUM(" . open_status_sql('d') . ") AS open_n
                   FROM defects d JOIN projects p ON p.project_id = d.project_id LEFT JOIN components c ON c.component_id = d.component_id
                   WHERE $W GROUP BY p.project_key, c.component_id, c.name ORDER BY n DESC, p.project_key", $p);
[$in, $ids] = in_clause(accessible_project_ids($u));
$proj     = q_all("SELECT * FROM v_defect_summary_by_project WHERE project_id IN $in ORDER BY project_key", $ids);
$qa       = q_all("SELECT * FROM v_qa_failure_summary WHERE project_id IN $in AND (failed_runs > 0 OR blocked_runs > 0) ORDER BY failed_runs DESC, defect_key", $ids);

function bar_list(array $rows, string $labelKey, string $valKey, string $cls, ?callable $link = null): void
{
    $max = max(1, ...array_map(fn($r) => (int)$r[$valKey], $rows ?: [[$valKey => 1]]));
    echo '<div class="bars">';
    foreach ($rows as $r) {
        $lab = e((string)$r[$labelKey]);
        $lab = $link ? '<a href="' . e($link($r)) . '">' . $lab . '</a>' : $lab;
        echo '<div class="bar-row"><span>' . $lab . '</span><span class="bar-track"><span class="bar-fill ' . $cls . '" style="width:' . round(100 * (int)$r[$valKey] / $max) . '%"></span></span><strong>' . (int)$r[$valKey] . '</strong></div>';
    }
    echo '</div>';
}

page_header('Reports', 'reports');
?>
<form method="get" class="card" style="margin-bottom:16px;display:flex;gap:12px;align-items:end;flex-wrap:wrap" aria-label="Report date range">
  <div><label for="from">Created from</label><input id="from" type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label for="to">Created to</label><input id="to" type="date" name="to" value="<?= e($to) ?>"></div>
  <button class="btn blue" type="submit">Apply</button><a class="btn ghost" href="reports.php">Reset</a>
  <span class="muted">Every figure below is calculated by SQL at page load.</span>
</form>

<section class="metrics">
  <div class="metric c-blue"><span class="dot"></span><div class="n"><?= (int)$k['total'] ?></div><div class="l">Defects in range</div></div>
  <div class="metric c-coral"><span class="dot"></span><div class="n"><?= number_format($reopenRate, 0) ?>%</div><div class="l">Reopen rate (<?= (int)$k['reopened'] ?> of <?= $everClosed ?> ever closed)</div></div>
  <div class="metric c-green"><span class="dot"></span><div class="n"><?= $k['avg_days'] !== null ? number_format((float)$k['avg_days'], 1) : '—' ?></div><div class="l">Avg days to close</div></div>
  <div class="metric c-violet"><span class="dot"></span><div class="n"><?= number_format($escapedRate, 0) ?>%</div><div class="l">Escaped-defect rate (<?= (int)$k['escaped'] ?>)</div></div>
</section>

<div class="grid g2">
  <section class="card"><h2>By status</h2><?php if (!$byStatus) { echo empty_state('No data in this range.'); } else { bar_list($byStatus, 'status', 'n', '', fn($r) => 'defects.php?status=' . urlencode($r['status'])); } ?></section>
  <section class="card"><h2>By severity <span class="muted" style="font-weight:400">(all / open)</span></h2>
    <?php if (!$bySev) { echo empty_state('No data in this range.'); } else { ?>
    <div class="tbl-wrap"><table><thead><tr><th scope="col">Severity</th><th scope="col">Total</th><th scope="col">Open</th></tr></thead><tbody>
      <?php foreach ($bySev as $r): ?><tr><td><?= badge_sev($r['severity']) ?></td><td><?= (int)$r['n'] ?></td><td><?= (int)$r['open_n'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php } ?></section>
  <section class="card"><h2>By component</h2>
    <?php if (!$byComp) { echo empty_state('No data in this range.'); } else { ?>
    <div class="tbl-wrap"><table><thead><tr><th scope="col">Project</th><th scope="col">Component</th><th scope="col">Defects</th><th scope="col">Open</th></tr></thead><tbody>
      <?php foreach ($byComp as $r): ?><tr><td><?= e($r['project_key']) ?></td><td><?= e($r['component']) ?></td><td><?= (int)$r['n'] ?></td><td><?= (int)$r['open_n'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div><?php } ?></section>
  <section class="card"><h2>Projects <span class="muted" style="font-weight:400">(view)</span></h2>
    <div class="tbl-wrap"><table><thead><tr><th scope="col">Project</th><th scope="col">Total</th><th scope="col">Open</th><th scope="col">Critical open</th><th scope="col">Escaped</th><th scope="col">Reopened</th></tr></thead><tbody>
      <?php foreach ($proj as $r): ?><tr><td><?= e($r['project_key']) ?> · <?= e($r['project_name']) ?></td><td><?= (int)$r['total_defects'] ?></td><td><?= (int)$r['open_defects'] ?></td>
        <td><?= (int)$r['critical_open'] ?></td><td><?= (int)$r['escaped_defects'] ?></td><td><?= (int)$r['reopened_defects'] ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <p class="muted" style="font-size:12.5px;margin-bottom:0">The projects table ignores the date range (it reads <code>v_defect_summary_by_project</code>).</p></section>
</div>

<section class="card" style="margin-top:16px"><h2>QA failures &amp; blocked runs <span class="muted" style="font-weight:400">(view <code>v_qa_failure_summary</code>)</span></h2>
  <?php if (!$qa): echo empty_state('No failed or blocked runs.'); else: ?>
  <div class="tbl-wrap"><table><thead><tr><th scope="col">Defect</th><th scope="col">Status</th><th scope="col">Failed</th><th scope="col">Blocked</th><th scope="col">Passed</th><th scope="col">Last failure</th></tr></thead><tbody>
    <?php foreach ($qa as $r): ?><tr><td><a class="mono" href="defect.php?id=<?= (int)$r['defect_id'] ?>"><?= e($r['defect_key']) ?></a> <?= e($r['title']) ?></td><td><?= badge_status($r['status']) ?></td>
      <td><?= (int)$r['failed_runs'] ?></td><td><?= (int)$r['blocked_runs'] ?></td><td><?= (int)$r['passed_runs'] ?></td><td><?= e(fmt_dt($r['last_failure_at'])) ?></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<?php page_footer();
