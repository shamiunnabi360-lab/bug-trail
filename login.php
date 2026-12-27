<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('index.php');
}

$email = '';
$error = '';
if (is_post()) {
    csrf_verify();
    $email = post('email');
    $pass  = (string)($_POST['password'] ?? '');

    // Light throttle: 5 failures per session -> 30 s pause
    $fails = $_SESSION['login_fails'] ?? ['n' => 0, 't' => 0];
    if ($fails['n'] >= 5 && time() - $fails['t'] < 30) {
        $error = 'Too many attempts. Please wait 30 seconds.';
    } else {
        $row = q_one('SELECT user_id, password_hash FROM users WHERE email = ? AND is_active = 1', [$email]);
        // Always run password_verify to keep timing similar for unknown users
        $hash = $row['password_hash'] ?? password_hash('x', PASSWORD_DEFAULT);
        if ($row && password_verify($pass, $hash)) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$row['user_id'];
            unset($_SESSION['login_fails']);
            redirect('index.php');
        }
        $_SESSION['login_fails'] = ['n' => $fails['n'] + 1, 't' => time()];
        $error = 'Email or password is incorrect.';
    }
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign in · BugTrail</title><link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="assets/css/style.css"></head>
<body class="center-screen">
<main class="card narrow" style="width:100%">
  <div class="brand" style="color:var(--ink);padding-bottom:6px">
    <svg viewBox="0 0 32 32" width="34" height="34" aria-hidden="true"><circle cx="6" cy="24" r="3.2" fill="#12b886"/><circle cx="16" cy="16" r="3.2" fill="#3b82f6"/><circle cx="26" cy="8" r="3.2" fill="#f5a524"/></svg>
    <span>Bug<b style="color:var(--green)">Trail</b></span>
  </div>
  <p class="muted" style="margin-top:0">Trace every defect from report to release.</p>
  <?php if ($error): ?><div class="flash error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" novalidate>
    <?= csrf_field() ?>
    <div class="field"><label class="req" for="email">Email</label>
      <input id="email" name="email" type="email" value="<?= e($email) ?>" autocomplete="username" required autofocus></div>
    <div class="field"><label class="req" for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required></div>
    <button class="btn" type="submit">Sign in</button>
  </form>
  <details style="margin-top:18px"><summary class="muted">Demo accounts (password <code>Demo@1234</code>)</summary>
    <table style="margin-top:8px"><tbody>
      <tr><td>admin@bugtrail.local</td><td>Administrator</td></tr>
      <tr><td>manager@bugtrail.local</td><td>Project Manager</td></tr>
      <tr><td>omar@bugtrail.local</td><td>Developer</td></tr>
      <tr><td>lina@bugtrail.local</td><td>Developer</td></tr>
      <tr><td>qa@bugtrail.local</td><td>QA Tester</td></tr>
      <tr><td>rafi@bugtrail.local</td><td>Reporter</td></tr>
      <tr><td>sara@bugtrail.local</td><td>Reporter</td></tr>
    </tbody></table>
  </details>
</main>
<script src="assets/js/app.js"></script>
</body></html>
