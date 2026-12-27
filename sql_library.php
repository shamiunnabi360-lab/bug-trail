<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/sql_queries.php';

$u = require_role([ROLE_ADMIN]);

/*
 * Every example here runs across ALL projects on purpose: this is an
 * administrator-wide teaching demonstration (joins, GROUP BY, views,
 * EXPLAIN ...). Project-scoped roles must not read other projects' defect
 * data, so the page itself is Administrator-only — hiding the nav link is
 * not enough, this server-side gate is the actual control.
 */

/* ---- helper: run one fixed SELECT and return [columns, rows] */
function run_fixed(string $sql): array
{
    $st = db()->query($sql);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    return [$rows ? array_keys($rows[0]) : [], $rows];
}
function render_table(array $cols, array $rows, int $limit = 25): void
{
    if (!$rows) { echo '<p class="muted">0 rows.</p>'; return; }
    echo '<div class="tbl-wrap"><table><thead><tr>';
    foreach ($cols as $c) { echo '<th scope="col">' . e($c) . '</th>'; }
    echo '</tr></thead><tbody>';
    foreach (array_slice($rows, 0, $limit) as $r) {
        echo '<tr>';
        foreach ($r as $v) { echo '<td>' . ($v === null ? '<span class="muted">NULL</span>' : e((string)$v)) . '</td>'; }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    if (count($rows) > $limit) { echo '<p class="muted">Showing first ' . $limit . ' of ' . count($rows) . ' rows.</p>'; }
}

/* ---- live sandbox: DDL + DML on a TEMPORARY table (dropped with the connection) */
function run_sandbox(): array
{
    $pdo = db();
    $steps = [];
    $run = function (string $label, string $sql, bool $select = false, bool $expectFail = false) use ($pdo, &$steps): void {
        try {
            $st = $pdo->query($sql);
            if ($select) {
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);
                $sample = array_map(
                    fn($r) => implode(' | ', array_map(fn($v) => $v === null ? 'NULL' : (string)$v, $r)),
                    array_slice($rows, 0, 5)
                );
                $steps[] = [$label, $expectFail ? 'warn' : 'ok',
                    ($expectFail ? 'ACCEPTED (unexpected) — ' : '') . count($rows) . ' row(s)' . ($sample ? "\n" . implode("\n", $sample) : '')];
            } else {
                $steps[] = [$label, $expectFail ? 'warn' : 'ok', $expectFail ? 'ACCEPTED (unexpected)' : 'OK'];
            }
        } catch (PDOException $e) {
            $msg = (string)($e->errorInfo[2] ?? $e->getMessage()) . ' (SQLSTATE ' . (string)$e->getCode() . ')';
            $steps[] = [$label, $expectFail ? 'ok' : 'err', ($expectFail ? 'Rejected as expected → ' : 'Unexpected error → ') . $msg];
        }
    };
    try {
        $run('CREATE TEMPORARY TABLE bt_sandbox', "CREATE TEMPORARY TABLE bt_sandbox (\n  sandbox_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,\n  item VARCHAR(60) NOT NULL,\n  qty INT NOT NULL DEFAULT 0,\n  price DECIMAL(8,2) NULL,\n  CONSTRAINT chk_bt_sandbox_qty CHECK (qty >= 0)\n) ENGINE=InnoDB");
        $run('INSERT (multi-row)', "INSERT INTO bt_sandbox (item, qty, price) VALUES ('Keyboard', 2, 49.90), ('Mouse', 5, 19.50), ('Monitor', 1, 189.00)");
        $run('SELECT after INSERT', 'SELECT sandbox_id, item, qty, price FROM bt_sandbox ORDER BY sandbox_id', true);
        $run('UPDATE qty', "UPDATE bt_sandbox SET qty = qty + 1 WHERE item = 'Mouse'");
        $run('ALTER TABLE ADD COLUMN', 'ALTER TABLE bt_sandbox ADD COLUMN note VARCHAR(80) NULL');
        $run('ALTER TABLE MODIFY COLUMN', 'ALTER TABLE bt_sandbox MODIFY COLUMN item VARCHAR(80) NOT NULL');
        $run('ALTER TABLE CHANGE COLUMN (rename)', 'ALTER TABLE bt_sandbox CHANGE COLUMN note remark VARCHAR(80) NULL');
        $run('CREATE INDEX', 'CREATE INDEX idx_bt_sandbox_item ON bt_sandbox (item)');
        $run('CHECK: UPDATE qty = -1', "UPDATE bt_sandbox SET qty = -1 WHERE item = 'Keyboard'", false, true);
        $run('DELETE', "DELETE FROM bt_sandbox WHERE item = 'Monitor'");
        $run('SELECT final state', 'SELECT * FROM bt_sandbox ORDER BY sandbox_id', true);
        $run('DESCRIBE bt_sandbox', 'DESCRIBE bt_sandbox', true);
        $run('ALTER TABLE DROP COLUMN', 'ALTER TABLE bt_sandbox DROP COLUMN remark');
        $run('DROP TEMPORARY TABLE', 'DROP TEMPORARY TABLE bt_sandbox');
        $run('SELECT after DROP', 'SELECT * FROM bt_sandbox', true, true);
    } finally {
        try { $pdo->exec('DROP TEMPORARY TABLE IF EXISTS bt_sandbox'); } catch (Throwable $e) { }
    }
    return $steps;
}

/* ---- live demo: constraints + transaction (always rolled back) */
$demo = null;
$sandbox = null;
if (is_post() && ($_POST['action'] ?? 'demo') === 'sandbox') {
    csrf_verify();
    $sandbox = run_sandbox();
}
if (is_post() && ($_POST['action'] ?? 'demo') !== 'sandbox') {
    csrf_verify();
    $pdo = db();
    $steps = [];
    $count = fn(): int => (int)q_val("SELECT COUNT(*) FROM projects WHERE project_key = 'ZZ'");
    $try = function (string $label, string $sql, array $params = []) use ($pdo, &$steps): void {
        try {
            $pdo->prepare($sql)->execute($params);
            $steps[] = [$label, 'warn', 'ACCEPTED (unexpected: the database did not reject it; it will be rolled back)'];
        } catch (PDOException $e) {
            $steps[] = [$label, 'ok', 'Rejected by the database → ' . (string)($e->errorInfo[2] ?? $e->getMessage()) . ' (SQLSTATE ' . (string)$e->getCode() . ')'];
        }
    };
    $pdo->beginTransaction();
    try {
        $steps[] = ['START TRANSACTION; rows with project_key = ZZ', 'info', (string)$count()];
        $pdo->prepare("INSERT INTO projects (project_key, name, description, created_by) VALUES ('ZZ', 'Scratch (demo)', 'transaction demo', ?)")->execute([$u['user_id']]);
        $steps[] = ['INSERT INTO projects … (ZZ); rows with project_key = ZZ', 'info', (string)$count()];
        $pdo->exec("UPDATE projects SET name = 'Scratch (renamed)' WHERE project_key = 'ZZ'");
        $steps[] = ['UPDATE projects SET name = … WHERE project_key = ZZ', 'info', (string)q_val("SELECT name FROM projects WHERE project_key = 'ZZ'")];
        $try('UNIQUE: INSERT a second project with key ZZ', "INSERT INTO projects (project_key, name, created_by) VALUES ('ZZ', 'Duplicate key', ?)", [$u['user_id']]);
        $try('FOREIGN KEY: INSERT a defect with project_id = 999999', "INSERT INTO defects (defect_key, project_id, reporter_id, title, title_norm, description) VALUES ('X-000001', 999999, ?, 'x', 'x', 'x')", [$u['user_id']]);
        $try('NOT NULL: INSERT a defect with a NULL title', "INSERT INTO defects (defect_key, project_id, reporter_id, title, title_norm, description) VALUES ('X-000002', 1, ?, NULL, 'x', 'x')", [$u['user_id']]);
        $try('ENUM / domain check: severity = Blocker', "INSERT INTO defects (defect_key, project_id, reporter_id, title, title_norm, description, severity) VALUES ('X-000003', 1, ?, 'x', 'x', 'x', 'Blocker')", [$u['user_id']]);
        $try('CHECK: a Released release without released_at', "INSERT INTO releases (project_id, version, status) VALUES (1, 'ZZ-demo', 'Released')");
        $try('Immutable history: UPDATE defect_history', "UPDATE defect_history SET note = 'tampered' ORDER BY history_id LIMIT 1");
        $try('Immutable history: DELETE FROM defect_history', "DELETE FROM defect_history ORDER BY history_id LIMIT 1");
    } finally {
        $pdo->rollBack();
    }
    $steps[] = ['ROLLBACK; rows with project_key = ZZ', 'info', (string)$count()];
    $demo = $steps;
}

page_header('SQL library', 'sql');
$lib = sql_library();
$topics = array_values(array_unique(array_column($lib, 'topic')));
?>
<div class="flash info">Every example below is a fixed query defined in <code>includes/sql_queries.php</code>, run live against the demo database, with an independent verification query. DDL/DML topics run in the temporary-table sandbox; anything destructive is shown as copy-ready SQL instead. There is no free-form SQL box on purpose: an editor would execute with the application account.</div>

<div class="card" style="margin-bottom:16px"><h2>Live demo: transaction &amp; constraints <span class="topic">Transactions · Constraints</span></h2>
  <p class="muted" style="margin-top:0">Starts an InnoDB transaction, inserts and updates a scratch project, tries seven statements the schema must reject, then <b>rolls everything back</b>. Nothing is saved.</p>
  <form method="post" data-confirm="Run the transaction demo? It always rolls back."><?= csrf_field() ?><input type="hidden" name="action" value="demo"><button class="btn blue" type="submit">Run demo (rolls back)</button></form>
  <?php if ($demo !== null): ?>
  <div class="tbl-wrap" style="margin-top:12px"><table><thead><tr><th scope="col">Step</th><th scope="col">Outcome</th></tr></thead><tbody>
  <?php foreach ($demo as [$label, $kind, $out]): ?>
    <tr><td><?= e($label) ?></td><td><?= $kind === 'ok' ? '<span class="stat-pill pill-g">✓ rejected</span> ' : ($kind === 'warn' ? '<span class="stat-pill pill-a">!</span> ' : '') ?><?= e($out) ?></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<div class="card" style="margin-bottom:16px"><h2>Live sandbox: DDL &amp; DML on a temporary table <span class="topic">CREATE · INSERT · ALTER · UPDATE · DELETE · DROP</span></h2>
  <p class="muted" style="margin-top:0">Creates <code>bt_sandbox</code> as a <b>TEMPORARY</b> table, inserts three rows, runs every ALTER variant (add / modify / rename / drop column), tries a CHECK violation, deletes a row and drops the table. A temporary table lives only in this request's connection: application tables are never touched, and it disappears when the request ends even if a step fails.</p>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sandbox"><button class="btn blue" type="submit">Run sandbox</button></form>
  <?php if ($sandbox !== null): ?>
  <div class="tbl-wrap" style="margin-top:12px"><table><thead><tr><th scope="col">Step</th><th scope="col">Outcome</th></tr></thead><tbody>
  <?php foreach ($sandbox as [$label, $kind, $out]): ?>
    <tr><td><?= e($label) ?></td><td><?= $kind === 'ok' ? '<span class="stat-pill pill-g">✓</span> ' : ($kind === 'warn' ? '<span class="stat-pill pill-a">!</span> ' : '<span class="stat-pill pill-c">✗</span> ') ?><pre class="code" style="margin:0;white-space:pre-wrap"><?= e($out) ?></pre></td></tr>
  <?php endforeach; ?></tbody></table></div><?php endif; ?>
</div>

<h2 style="margin:18px 0 10px">Topic index</h2>
<p><?php foreach ($topics as $t): ?><span class="topic" style="margin-right:6px"><?= e($t) ?></span><?php endforeach; ?></p>

<h2 style="margin:22px 0 10px">Course coverage matrix <span class="muted" style="font-size:13px;font-weight:400">(SQL EasyLab → BugTrail)</span></h2>
<p class="muted" style="margin-top:0">Every lesson category from the companion SQL EasyLab course and where BugTrail demonstrates it. “Live query cards” execute below on every page load; “sandbox” executes against the temporary table above; “copy-ready” items are in the DDL/DML section; “schema” rules are enforced by <code>database/schema.sql</code>.</p>
<div class="tbl-wrap"><table><thead><tr><th scope="col">Course category</th><th scope="col">Topics covered</th><th scope="col">Where it runs in BugTrail</th></tr></thead><tbody>
<?php foreach (sql_topic_coverage() as [$cat, $covered, $where]): ?>
  <tr><td><strong><?= e($cat) ?></strong></td><td><?= e($covered) ?></td><td><?= e($where) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div>

<?php foreach ($lib as $i => $q):
    $err = null; $cols = []; $rows = []; $vCols = []; $vRows = [];
    try {
        [$cols, $rows] = run_fixed($q['sql']);
        [$vCols, $vRows] = run_fixed($q['verify']);
    } catch (Throwable $e) {
        error_log('[BugTrail sql_library] ' . $e->getMessage());
        $err = 'This example could not run: check that schema.sql and seed.sql are imported.';
    }
    $status = '';
    if ($err === null && $q['cmp'] !== 'show') {
        $expected = (float)array_values($vRows[0] ?? [0])[0];
        if ($q['cmp'] === 'rows') { $actual = (float)count($rows); }
        else { $col = substr($q['cmp'], 4); $actual = (float)array_sum(array_map(fn($r) => (float)$r[$col], $rows)); }
        $ok = abs($actual - $expected) < 0.0001;
        $status = $ok ? '<span class="stat-pill pill-g">✓ reconciles (' . e((string)$expected) . ')</span>'
                      : '<span class="stat-pill pill-c">✗ mismatch: result ' . e((string)$actual) . ' vs verification ' . e((string)$expected) . '</span>';
    }
?>
<details class="q"<?= $i < 2 ? ' open' : '' ?>><summary><span class="topic"><?= e($q['topic']) ?></span> <?= e($q['title']) ?> <?= $status ?></summary>
  <div class="body">
    <p class="muted"><?= e($q['explain']) ?></p>
    <pre class="code" id="sq<?= $i ?>"><?= e($q['sql']) ?></pre>
    <p><button class="btn ghost sm" type="button" data-copy="#sq<?= $i ?>">Copy SQL</button></p>
    <?php if ($err): echo '<div class="flash error">' . e($err) . '</div>'; else: ?>
      <h3>Result (<?= count($rows) ?> row<?= count($rows) === 1 ? '' : 's' ?>)</h3><?php render_table($cols, $rows); ?>
      <h3>Verification query</h3><pre class="code"><?= e($q['verify']) ?></pre>
      <?php if ($q['cmp'] === 'show') { render_table($vCols, $vRows); } ?>
    <?php endif; ?>
  </div></details>
<?php endforeach; ?>

<h2 style="margin:22px 0 10px">DDL, DML, transactions &amp; authorization (copy-ready)</h2>
<?php foreach (sql_static_examples() as $j => [$label, $code]): ?>
<details class="q"><summary><?= e($label) ?></summary><div class="body"><pre class="code" id="st<?= $j ?>"><?= e($code) ?></pre>
  <button class="btn ghost sm" type="button" data-copy="#st<?= $j ?>">Copy SQL</button></div></details>
<?php endforeach;

/* ---- authorization: app roles vs MySQL privileges */
try {
    $who = (string)q_val('SELECT CURRENT_USER()');
    $grants = db()->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_NUM);
} catch (Throwable $e) { $who = '(unavailable)'; $grants = []; }
?>
<div class="card" style="margin-top:16px"><h2>Application roles vs MySQL privileges <span class="topic">Authorization</span></h2>
  <p>Two separate layers. <b>Application roles</b> (Reporter, Developer, QA Tester, Project Manager, Administrator) are enforced in PHP on every request. <b>MySQL privileges</b> control what the database account itself can do. This app currently connects as <code><?= e($who) ?></code>.</p>
  <?php if ($grants): ?><pre class="code"><?php foreach ($grants as $g) { echo e((string)$g[0]) . "\n"; } ?></pre><?php endif; ?>
  <p class="muted" style="margin-bottom:0">Run <code>database/grants_demo.sql</code> in phpMyAdmin as an administrator to create a least-privilege application account and a read-only reporting account.</p></div>
<?php page_footer();
