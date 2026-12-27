<?php
declare(strict_types=1);

/**
 * BugTrail bootstrap: config, safe error handling, secure session, PDO,
 * escaping/flash/CSRF helpers, authentication and project/resource scoping.
 */
define('BT_ROOT', dirname(__DIR__));
$GLOBALS['bt_config'] = require BT_ROOT . '/config/config.php';

ini_set('display_errors', '0');
error_reporting(E_ALL);
ini_set('log_errors', '1');
// Keep application errors inside the project (logs/ is protected by .htaccess)
// so a missing or unwritable PHP error_log path cannot silently drop them.
ini_set('error_log', BT_ROOT . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'app.log');

/* ------------------------------------------------------------ constants */
const ROLE_ADMIN = 'Administrator';
const ROLE_PM    = 'Project Manager';
const ROLE_DEV   = 'Developer';
const ROLE_QA    = 'QA Tester';
const ROLE_REP   = 'Reporter';

const STATUSES   = ['New', 'Triaged', 'Assigned', 'In Progress', 'Ready for QA', 'Verified', 'Closed',
                    'Reopened', 'Duplicate', 'Not Reproducible', "Won't Fix"];
const TERMINAL   = ['Closed', 'Duplicate', 'Not Reproducible', "Won't Fix"];
const SEVERITIES = ['Low', 'Medium', 'High', 'Critical'];
const PRIORITIES = ['Low', 'Medium', 'High', 'Urgent'];
const LIFECYCLE  = ['New', 'Triaged', 'Assigned', 'In Progress', 'Ready for QA', 'Verified', 'Closed'];

/* ------------------------------------------------------ error handling */
function app_cfg(string $group, string $key, $default = null)
{
    return $GLOBALS['bt_config'][$group][$key] ?? $default;
}

set_exception_handler(function (Throwable $e): void {
    error_log('[BugTrail] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $detail = app_cfg('app', 'debug', false) ? htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') : '';
    echo '<!doctype html><meta charset="utf-8"><title>BugTrail error</title>'
       . '<link rel="stylesheet" href="assets/css/style.css"><body class="center-screen"><div class="card narrow">'
       . '<h1>Something went wrong</h1><p>The request could not be completed. Check that MySQL is running in XAMPP and that '
       . '<code>database/schema.sql</code> was imported (or run <a href="install.php">install.php</a>).</p>'
       . ($detail !== '' ? '<pre class="code">' . $detail . '</pre>' : '')
       . '</div></body>';
    exit;
});

/* ---------------------------------------------------------------- session */
session_name('bugtrail_sid');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
ini_set('session.use_strict_mode', '1');
session_start();

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; script-src 'self'; frame-ancestors 'self'");

/* ------------------------------------------------------------------ PDO */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = $GLOBALS['bt_config']['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $c['host'], $c['port'], $c['name'], $c['charset']);
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Some shared MySQL/MariaDB installs (XAMPP default) run without
        // STRICT_TRANS_TABLES, which would silently truncate overlong strings
        // and coerce invalid ENUM values to ''. Enforce strict mode for every
        // application connection so validation limits and column widths line up.
        $pdo->prepare("SET SESSION sql_mode = CONCAT('STRICT_TRANS_TABLES,', @@SESSION.sql_mode)")->execute();
    }
    return $pdo;
}

/** Run a prepared statement and return all rows. */
function q_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}
function q_one(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $r = $st->fetch();
    return $r === false ? null : $r;
}
function q_val(string $sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

/* ------------------------------------------------------------- helpers */
function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function redirect(string $to)
{
    header('Location: ' . $to);
    exit;
}
function slug(string $s): string
{
    return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($s)), '-');
}
function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}
function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function normalize_title(string $t): string
{
    $t = strtolower($t);
    $t = preg_replace('/[^a-z0-9]+/', ' ', $t);
    return trim(preg_replace('/\s+/', ' ', $t));
}
function fmt_dt(?string $dt): string
{
    return $dt ? date('d M Y, H:i', strtotime($dt)) : '—';
}
function fmt_d(?string $dt): string
{
    return $dt ? date('d M Y', strtotime($dt)) : '—';
}
function ago(?string $dt): string
{
    if (!$dt) { return '—'; }
    $s = max(0, time() - strtotime($dt));
    if ($s < 3600)   { return max(1, intdiv($s, 60)) . 'm ago'; }
    if ($s < 86400)  { return intdiv($s, 3600) . 'h ago'; }
    if ($s < 86400 * 30) { return intdiv($s, 86400) . 'd ago'; }
    return fmt_d($dt);
}
function in_list(string $v, array $list): bool
{
    return in_array($v, $list, true);
}
function post(string $k, string $default = ''): string
{
    return trim((string)($_POST[$k] ?? $default));
}
function get_str(string $k, string $default = ''): string
{
    return trim((string)($_GET[$k] ?? $default));
}
function get_int(string $k): ?int
{
    $v = $_GET[$k] ?? '';
    return ctype_digit((string)$v) && $v !== '' ? (int)$v : null;
}
function post_int(string $k): ?int
{
    $v = $_POST[$k] ?? '';
    return ctype_digit((string)$v) && $v !== '' ? (int)$v : null;
}
function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}
/** Build "?a=b&c=d" from current GET with overrides (null removes a key). */
function qs(array $override = []): string
{
    $q = array_merge($_GET, $override);
    $q = array_filter($q, fn($v) => $v !== null && $v !== '');
    return $q ? '?' . http_build_query($q) : '?';
}

/* ----------------------------------------------------------------- CSRF */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}
/** Call at the top of every state-changing POST handler. */
function csrf_verify(): void
{
    $sent = (string)($_POST['csrf'] ?? '');
    if (!is_post() || $sent === '' || !hash_equals(csrf_token(), $sent)) {
        render_error('Security check failed', 'Your form token is missing or expired. Go back, reload the page and try again.', 419);
    }
}

/* ------------------------------------------------------ error rendering */
function render_error(string $title, string $message, int $code = 0)
{
    if ($code > 0 && !headers_sent()) {
        // Send the status line directly: http_response_code() silently maps
        // non-standard codes (the 419 CSRF failure) to 500 on this PHP/Apache
        // build, hiding the real cause from tooling clients.
        $phrases = [403 => 'Forbidden', 419 => 'Authentication Timeout', 500 => 'Internal Server Error'];
        header(($_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1') . ' ' . $code . ' ' . ($phrases[$code] ?? 'Error'));
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . e($title) . ' · BugTrail</title><link rel="stylesheet" href="assets/css/style.css"></head>'
       . '<body class="center-screen"><div class="card narrow"><h1>' . e($title) . '</h1><p>' . e($message) . '</p>'
       . '<p><a class="btn" href="index.php">Back to dashboard</a></p></div></body></html>';
    exit;
}

/* --------------------------------------------------------------- auth */
function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $user = q_one('SELECT user_id, display_name, email, role FROM users WHERE user_id = ? AND is_active = 1',
                [(int)$_SESSION['user_id']]);
            if ($user === null) {
                unset($_SESSION['user_id']);
            }
        }
    }
    return $user;
}
function require_login(): array
{
    $u = current_user();
    if ($u === null) {
        redirect('login.php');
    }
    return $u;
}
/** Server-side role gate for every protected page / action. */
function require_role(array $roles): array
{
    $u = require_login();
    if (!in_array($u['role'], $roles, true)) {
        render_error('Not allowed', 'Your role (' . $u['role'] . ') is not permitted to perform this action.', 403);
    }
    return $u;
}
function has_role(array $u, array $roles): bool
{
    return in_array($u['role'], $roles, true);
}

/** Project ids the user may access. Administrator = all. */
function accessible_project_ids(array $u): array
{
    static $cache = [];
    $k = $u['user_id'];
    if (!isset($cache[$k])) {
        $rows = $u['role'] === ROLE_ADMIN
            ? q_all('SELECT project_id FROM projects')
            : q_all('SELECT project_id FROM project_members WHERE user_id = ?', [$u['user_id']]);
        $cache[$k] = array_map('intval', array_column($rows, 'project_id'));
    }
    return $cache[$k];
}
function can_access_project(array $u, int $projectId): bool
{
    return in_array($projectId, accessible_project_ids($u), true);
}
/** "IN (?,?,?)" placeholder list; returns ['(?,?)', [ids]] (never empty). */
function in_clause(array $ids): array
{
    if (!$ids) { $ids = [0]; }
    return ['(' . implode(',', array_fill(0, count($ids), '?')) . ')', array_values($ids)];
}
/**
 * WHERE fragment limiting defects to what this user may see.
 * Developers only see defects assigned to or reported by them.
 * @return array{0:string,1:array}
 */
function defect_scope(array $u, string $a = 'd'): array
{
    [$in, $ids] = in_clause(accessible_project_ids($u));
    $sql = "$a.project_id IN $in";
    if ($u['role'] === ROLE_DEV) {
        $sql .= " AND ($a.assignee_id = ? OR $a.reporter_id = ?)";
        $ids[] = $u['user_id'];
        $ids[] = $u['user_id'];
    }
    return [$sql, $ids];
}
/** Fetch a defect row only if the user may see it. */
function fetch_defect_for(array $u, int $id): ?array
{
    [$sc, $p] = defect_scope($u, 'd');
    return q_one("SELECT d.* FROM defects d WHERE d.defect_id = ? AND $sc", array_merge([$id], $p));
}

/* ------------------------------------------------------------- audit */
function add_history(int $defectId, int $actorId, string $event, ?string $old, ?string $new, ?string $note = null): void
{
    $st = db()->prepare('INSERT INTO defect_history (defect_id, actor_id, event_type, old_value, new_value, note) VALUES (?,?,?,?,?,?)');
    $st->execute([$defectId, $actorId, $event, $old, $new, $note !== '' ? $note : null]);
}

/* ------------------------------------------------------------- badges */
function badge_status(string $s): string
{
    return '<span class="badge st-' . e(slug($s)) . '">' . e($s) . '</span>';
}
function badge_sev(string $s): string
{
    return '<span class="badge sev-' . e(strtolower($s)) . '">' . e($s) . '</span>';
}
function badge_pri(string $s): string
{
    return '<span class="badge pri-' . e(strtolower($s)) . '">' . e($s) . '</span>';
}
function badge_result(string $s): string
{
    return '<span class="badge res-' . e(strtolower($s)) . '">' . e($s) . '</span>';
}
function open_status_sql(string $a = 'd'): string
{
    return "$a.status NOT IN ('Closed','Duplicate','Not Reproducible','Won''t Fix')";
}
