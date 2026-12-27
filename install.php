<?php
declare(strict_types=1);
/**
 * One-time installer for localhost. Creates the database, tables, views and demo seed
 * by running database/schema.sql and database/seed.sql. Refuses to run when users
 * already exist, and only accepts requests from the local machine.
 * You can instead import both SQL files with phpMyAdmin.
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/sqlrunner.php';

$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    render_error('Local only', 'The installer only runs from localhost.', 403);
}

function installed(): bool
{
    try {
        return (int)q_val('SELECT COUNT(*) FROM users') > 0;
    } catch (Throwable $e) {
        return false;
    }
}

$done = null;
$problem = null;
if (is_post()) {
    csrf_verify();
    if (installed()) {
        $problem = 'BugTrail is already installed. Use Admin → Reset demo data if you want a clean slate.';
    } else {
        try {
            $c = $GLOBALS['bt_config']['db'];
            $pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=%s', $c['host'], $c['port'], $c['charset']), $c['user'], $c['pass'],
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]);
            $dbName = (string)$c['name'];
            $schema = sql_retarget((string)file_get_contents(BT_ROOT . '/database/schema.sql'), $dbName);
            $seed   = sql_retarget((string)file_get_contents(BT_ROOT . '/database/seed.sql'), $dbName);
            $n1 = sql_run_script($pdo, $schema);
            $n2 = sql_run_script($pdo, $seed);
            $done = "Schema ($n1 statements) and demo seed ($n2 statements) imported.";
        } catch (Throwable $e) {
            error_log('[BugTrail install] ' . $e->getMessage());
            $problem = 'Install failed: ' . (app_cfg('app', 'debug', false) ? $e->getMessage() : 'check the PHP error log and that MySQL is running.');
        }
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install · BugTrail</title><link rel="stylesheet" href="assets/css/style.css"></head>
<body class="center-screen"><main class="card narrow" style="width:100%">
<h1>BugTrail installer</h1>
<?php if ($done): ?>
  <div class="flash success"><?= e($done) ?></div>
  <p><a class="btn" href="login.php">Go to sign in</a></p>
<?php else: ?>
  <?php if ($problem): ?><div class="flash error" role="alert"><?= e($problem) ?></div><?php endif; ?>
  <p>This creates the <code>bugtrail</code> database, all tables and views, and loads clearly labelled demo data.</p>
  <p class="flash warn">Warning: <code>schema.sql</code> drops existing BugTrail tables. Only run this on a fresh setup.</p>
  <form method="post" data-confirm="Create the BugTrail database now?">
    <?= csrf_field() ?>
    <button class="btn" type="submit">Create database &amp; load demo data</button>
  </form>
<?php endif; ?>
</main><script src="assets/js/app.js"></script></body></html>
