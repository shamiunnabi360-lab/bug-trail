<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$u = require_login();
[$sc, $sp] = defect_scope($u, 'd');
$open = open_status_sql('d');

/* ---- headline metrics (one aggregate query, scoped to what this user may see) */
$m = q_one("SELECT COUNT(*) AS total,
        COALESCE(SUM($open), 0) AS open_n,
        COALESCE(SUM($open AND d.severity = 'Critical'), 0) AS critical_open,
        COALESCE(SUM(d.status = 'Ready for QA'), 0) AS ready_qa,
        COALESCE(SUM(d.reopen_count > 0), 0) AS reopened,
        COALESCE(SUM(d.is_escaped), 0) AS `escaped`,
        COALESCE(SUM($open AND d.assignee_id IS NULL), 0) AS unassigned
    FROM defects d WHERE $sc", $sp) ?? [];
$failed = (int)q_val("SELECT COUNT(*) FROM test_runs tr JOIN defects d ON d.defect_id = tr.defect_id WHERE tr.result = 'Fail' AND $sc", $sp);

/* ---- by status / severity */
$byStatus = array_fill_keys(STATUSES, 0);
foreach (q_all("SELECT d.status, COUNT(*) AS n FROM defects d WHERE $sc GROUP BY d.status", $sp) as $r) {
    $byStatus[$r['status']] = (int)$r['n'];
}
$bySev = array_fill_keys(array_reverse(SEVERITIES), 0);
foreach (q_all("SELECT d.severity, COUNT(*) AS n FROM defects d WHERE $open AND $sc GROUP BY d.severity", $sp) as $r) {
    $bySev[$r['severity']] = (int)$r['n'];
}

/* ---- 14-day trend: reported vs closed */
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $days[date('Y-m-d', strtotime("-$i day"))] = ['c' => 0, 'x' => 0];
}
foreach (q_all("SELECT DATE(d.created_at) AS day, COUNT(*) AS n FROM defects d
                WHERE d.created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) AND $sc GROUP BY DATE(d.created_at)", $sp) as $r) {
    if (isset($days[$r['day']])) { $days[$r['day']]['c'] = (int)$r['n']; }
}
foreach (q_all("SELECT DATE(d.closed_at) AS day, COUNT(*) AS n FROM defects d
                WHERE d.closed_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY) AND $sc GROUP BY DATE(d.closed_at)", $sp) as $r) {
    if (isset($days[$r['day']])) { $days[$r['day']]['x'] = (int)$r['n']; }
}

/* ---- recent activity */
$recent = q_all("SELECT h.history_id, h.event_type, h.old_value, h.new_value, h.note, h.created_at,
                        d.defect_id, d.defect_key, d.title, a.display_name AS actor
                 FROM defect_history h
                 JOIN defects d ON d.defect_id = h.defect_id
                 JOIN users a ON a.user_id = h.actor_id
                 WHERE $sc
                 ORDER BY h.created_at DESC, h.history_id DESC LIMIT 8", $sp);

page_header('Dashboard', 'dashboard');

$tiles = [
    ['Open defects',     $m['open_n'] ?? 0,        'defects.php?open=1',                  'c-blue'],
    ['Critical & open',  $m['critical_open'] ?? 0, 'defects.php?open=1&severity=Critical','c-coral'],
    ['Ready for QA',     $m['ready_qa'] ?? 0,      'defects.php?status=Ready+for+QA',     'c-violet'],
    ['Failed QA runs',   $failed,                  'qa.php?tab=history&result=Fail',      'c-amber'],
    ['Reopened',         $m['reopened'] ?? 0,      'defects.php?reopened=1',              'c-cyan'],
    ['Escaped to release', $m['escaped'] ?? 0,     'defects.php?escaped=1',               'c-green'],
    ['Unassigned',       $m['unassigned'] ?? 0,    'defects.php?open=1&assignee=none',    'c-amber'],
];
echo '<section class="metrics" aria-label="Key metrics">';
foreach ($tiles as [$label, $n, $href, $cls]) {
    if ($label === 'Failed QA runs' && !has_role($u, [ROLE_QA, ROLE_PM, ROLE_ADMIN])) { $href = 'defects.php'; }
    echo '<a class="metric ' . $cls . '" href="' . e($href) . '"><span class="dot"></span><div class="n">' . (int)$n . '</div><div class="l">' . e($label) . '</div></a>';
}
echo '</section>';

$maxStatus = max(1, max($byStatus));
$statusCls = ['New' => '', 'Triaged' => '', 'Assigned' => 'violet', 'In Progress' => 'amber', 'Ready for QA' => 'violet', 'Verified' => '',
              'Closed' => '', 'Reopened' => 'coral', 'Duplicate' => 'amber', 'Not Reproducible' => 'amber', "Won't Fix" => 'amber'];
?>
<div class="grid g-main">
  <div class="stack">
    <section class="card trend" aria-labelledby="trend-h">
      <h2 id="trend-h">Last 14 days <span class="muted" style="font-weight:400">reported vs closed</span></h2>
      <?php
      $maxDay = 1;
      foreach ($days as $d) { $maxDay = max($maxDay, $d['c'], $d['x']); }
      $w = 640; $h = 170; $bw = 18; $gap = ($w - 40) / 14;
      echo '<svg viewBox="0 0 ' . $w . ' ' . ($h + 22) . '" role="img" aria-label="Daily reported and closed defects over the last 14 days">';
      for ($g = 0; $g <= 4; $g++) {
          $y = 10 + ($h - 20) * $g / 4;
          echo '<line x1="30" x2="' . ($w - 6) . '" y1="' . $y . '" y2="' . $y . '" stroke="#e0eae7"/>';
      }
      $i = 0;
      foreach ($days as $date => $d) {
          $x = 36 + $i * $gap;
          $hc = ($h - 20) * $d['c'] / $maxDay;
          $hx = ($h - 20) * $d['x'] / $maxDay;
          echo '<rect x="' . $x . '" y="' . (10 + ($h - 20) - $hc) . '" width="' . $bw / 2 . '" height="' . $hc . '" rx="3" fill="#3b82f6"><title>' . e($date) . ': ' . $d['c'] . ' reported</title></rect>';
          echo '<rect x="' . ($x + $bw / 2 + 2) . '" y="' . (10 + ($h - 20) - $hx) . '" width="' . $bw / 2 . '" height="' . $hx . '" rx="3" fill="#12b886"><title>' . e($date) . ': ' . $d['x'] . ' closed</title></rect>';
          if ($i % 2 === 0) {
              echo '<text x="' . ($x + 2) . '" y="' . ($h + 14) . '" font-size="10" fill="#5d7478">' . e(date('d M', strtotime($date))) . '</text>';
          }
          $i++;
      }
      echo '<text x="2" y="16" font-size="10" fill="#5d7478">' . $maxDay . '</text><text x="2" y="' . ($h - 8) . '" font-size="10" fill="#5d7478">0</text></svg>';
      ?>
      <div class="legend"><span><i style="background:#3b82f6"></i>Reported</span><span><i style="background:#12b886"></i>Closed / resolved</span></div>
    </section>

    <section class="card" aria-labelledby="act-h">
      <h2 id="act-h">Recent activity</h2>
      <?php if (!$recent): echo empty_state('No activity yet.'); else: ?>
      <ul class="timeline">
        <?php foreach ($recent as $r): ?>
        <li class="ev-<?= e($r['event_type']) ?>">
          <a href="defect.php?id=<?= (int)$r['defect_id'] ?>"><strong class="mono"><?= e($r['defect_key']) ?></strong></a>
          <?php
          $what = match ($r['event_type']) {
              'status_change' => 'moved ' . e((string)$r['old_value']) . ' → <b>' . e((string)$r['new_value']) . '</b>',
              'created'       => 'reported the defect',
              'assignment'    => 'assigned to <b>' . e((string)$r['new_value']) . '</b>',
              'qa_result'     => 'QA result <b>' . e((string)$r['new_value']) . '</b>',
              'escaped'       => 'marked as <b>escaped</b>',
              default         => e(str_replace('_', ' ', $r['event_type'])) . ($r['new_value'] ? ' → <b>' . e($r['new_value']) . '</b>' : ''),
          };
          ?>
          <?= e($r['actor']) ?> <?= $what ?>
          <br><small><?= e(ago($r['created_at'])) ?> · <?= e($r['title']) ?></small>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>

  <div class="stack">
    <section class="card" aria-labelledby="st-h">
      <h2 id="st-h">By status</h2>
      <div class="bars">
        <?php foreach ($byStatus as $s => $n): ?>
        <div class="bar-row">
          <a href="defects.php?status=<?= urlencode($s) ?>"><?= e($s) ?></a>
          <span class="bar-track"><span class="bar-fill <?= e($statusCls[$s] ?? '') ?>" style="width:<?= round(100 * $n / $maxStatus) ?>%"></span></span>
          <strong><?= $n ?></strong>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <section class="card" aria-labelledby="sv-h">
      <h2 id="sv-h">Open by severity</h2>
      <div class="bars">
        <?php $maxSev = max(1, max($bySev)); $svCls = ['Critical' => 'coral', 'High' => 'amber', 'Medium' => '', 'Low' => 'violet'];
        foreach ($bySev as $s => $n): ?>
        <div class="bar-row">
          <a href="defects.php?open=1&amp;severity=<?= urlencode($s) ?>"><?= e($s) ?></a>
          <span class="bar-track"><span class="bar-fill <?= e($svCls[$s]) ?>" style="width:<?= round(100 * $n / $maxSev) ?>%"></span></span>
          <strong><?= $n ?></strong>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php if ($u['role'] === ROLE_DEV): ?><p class="muted">Developers see defects assigned to them or reported by them.</p><?php endif; ?>
  </div>
</div>
<?php page_footer();
