<?php
/**
 * BugTrail configuration template.
 * Copy this file to config/config.php and fill in your local values.
 * config/config.php is ignored by git (.gitignore) so real credentials
 * never enter version control.
 *
 * Defaults below match a standard XAMPP install (root, empty password).
 * For least-privilege settings see database/grants_demo.sql.
 */
return [
    'db' => [
        'host'    => '127.0.0.1',
        'port'    => 3306,
        'name'    => 'bugtrail',
        'user'    => 'root',     // XAMPP default; see grants_demo.sql for bt_app
        'pass'    => '',         // XAMPP default (empty)
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'name'          => 'BugTrail',
        'debug'         => false,   // true shows error messages on the 500 page (never on a shared host)
        'allow_reset'   => false,   // admin "reset demo data" button; keep false for presentations
        'page_size'     => 10,
    ],
];
