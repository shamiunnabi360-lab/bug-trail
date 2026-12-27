<?php
declare(strict_types=1);

function nav_items(array $u): array
{
    $r = $u['role'];
    $items = [
        ['index.php',      'dashboard', 'Dashboard',   [], 'M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z'],
        ['defects.php',    'defects',   'Defects',     [], 'M12 2a5 5 0 0 0-5 5v1H5v2h2v2H5v2h2v1a5 5 0 0 0 10 0v-1h2v-2h-2v-2h2V8h-2V7a5 5 0 0 0-5-5z'],
        ['defect_new.php', 'new',       'Report defect', [ROLE_REP, ROLE_QA, ROLE_PM], 'M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z'],
        ['qa.php',         'qa',        'QA lab',      [ROLE_QA, ROLE_PM], 'M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4z'],
        ['releases.php',   'releases',  'Releases',    [ROLE_QA, ROLE_PM, ROLE_DEV, ROLE_ADMIN], 'M12 2 4 6v6c0 5 3.4 9.7 8 10 4.6-.3 8-5 8-10V6l-8-4z'],
        ['projects.php',   'projects',  'Projects',    [ROLE_PM, ROLE_ADMIN], 'M10 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-8l-2-2z'],
        ['reports.php',    'reports',   'Reports',     [ROLE_PM, ROLE_QA, ROLE_ADMIN], 'M5 9h3v10H5zm5-5h3v15h-3zm5 8h3v7h-3z'],
        ['sql_library.php','sql',       'SQL library', [ROLE_ADMIN], 'M12 3C7 3 3 4.8 3 7v10c0 2.2 4 4 9 4s9-1.8 9-4V7c0-2.2-4-4-9-4z'],
        ['admin.php',      'admin',     'Admin',       [ROLE_ADMIN], 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zm9 4-2-.6a7 7 0 0 0-.7-1.7l1-1.8-2-2-1.8 1a7 7 0 0 0-.7-.7L13 3h-2l-.6 2.2a7 7 0 0 0-.7.7l-1.8-1-2 2 1 1.8a7 7 0 0 0-.7 1.7L3 11v2l2.2.6c.1.6.4 1.2.7 1.7l-1 1.8 2 2 1.8-1c.5.3 1.1.6 1.7.7L11 21h2l.6-2.2c.6-.1 1.2-.4 1.7-.7l1.8 1 2-2-1-1.8c.3-.5.6-1.1.7-1.7L21 13v-2z'],
    ];
    return array_values(array_filter($items, fn($i) => !$i[3] || in_array($r, $i[3], true)));
}

function page_header(string $title, string $active = '', string $actions = ''): void
{
    $u = require_login();
    $name = app_cfg('app', 'name', 'BugTrail');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width,initial-scale=1">'
       . '<title>' . e($title) . ' – ' . e($name) . '</title>'
       . '<link rel="icon" href="assets/favicon.svg" type="image/svg+xml">'
       . '<link rel="stylesheet" href="assets/css/style.css"></head><body>'
       . '<a class="skip" href="#main">Skip to content</a>'
       . '<div class="shell"><aside class="side" aria-label="Main navigation">'
       . '<a class="brand" href="index.php"><svg viewBox="0 0 32 32" width="30" height="30" aria-hidden="true">'
       . '<circle cx="6" cy="24" r="3.2" fill="#2ee59d"/><circle cx="16" cy="16" r="3.2" fill="#5aa9ff"/><circle cx="26" cy="8" r="3.2" fill="#ffd166"/>'
       . '<path d="M8.5 22 13.7 18M18.5 14 23.6 10" stroke="#ffffff55" stroke-width="2" stroke-linecap="round" stroke-dasharray="1 4"/></svg>'
       . '<span>Bug<b>Trail</b></span></a><nav><ul>';
    foreach (nav_items($u) as [$href, $key, $label, , $path]) {
        echo '<li><a href="' . e($href) . '" class="' . ($active === $key ? 'on' : '') . '"' . ($active === $key ? ' aria-current="page"' : '') . '>'
           . '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path fill="currentColor" d="' . e($path) . '"/></svg>'
           . '<span>' . e($label) . '</span></a></li>';
    }
    echo '</ul></nav><div class="side-foot"><div class="who"><span class="avatar">' . e(mb_strtoupper(mb_substr($u['display_name'], 0, 1))) . '</span>'
       . '<div><strong>' . e($u['display_name']) . '</strong><small>' . e($u['role']) . '</small></div></div>'
       . '<form method="post" action="logout.php">' . csrf_field() . '<button class="btn ghost sm" type="submit">Log out</button></form></div></aside>'
       . '<main id="main" class="main" tabindex="-1"><header class="top"><h1>' . e($title) . '</h1><div class="top-actions">' . $actions . '</div></header>';
    foreach (take_flashes() as $f) {
        echo '<div class="flash ' . e($f['type']) . '" role="' . ($f['type'] === 'error' ? 'alert' : 'status') . '">' . e($f['msg']) . '</div>';
    }
}

function page_footer(): void
{
    echo '<footer class="foot">BugTrail – local demo on XAMPP – demo data is labelled “(DEMO)”</footer></main></div>'
       . '<script src="assets/js/app.js"></script></body></html>';
}

/** Helpers for forms */
function options(array $values, ?string $selected, bool $blank = false, string $blankLabel = '— any —'): string
{
    $h = $blank ? '<option value="">' . e($blankLabel) . '</option>' : '';
    foreach ($values as $v) {
        $h .= '<option value="' . e($v) . '"' . ((string)$selected === (string)$v ? ' selected' : '') . '>' . e($v) . '</option>';
    }
    return $h;
}
/** options from rows [id => label] */
function options_map(array $rows, $selected, bool $blank = false, string $blankLabel = '— none —'): string
{
    $h = $blank ? '<option value="">' . e($blankLabel) . '</option>' : '';
    foreach ($rows as $id => $label) {
        $h .= '<option value="' . e((string)$id) . '"' . ((string)$selected === (string)$id ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $h;
}
function empty_state(string $text): string
{
    return '<div class="empty"><svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true"><circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="1.6" stroke-dasharray="2 3"/></svg><p>' . e($text) . '</p></div>';
}
function projects_map(array $u): array
{
    [$in, $ids] = in_clause(accessible_project_ids($u));
    $out = [];
    foreach (q_all("SELECT project_id, CONCAT(project_key, ' – ', name) AS label FROM projects WHERE project_id IN $in ORDER BY name", $ids) as $r) {
        $out[$r['project_id']] = $r['label'];
    }
    return $out;
}
