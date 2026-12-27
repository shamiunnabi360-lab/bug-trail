<?php
declare(strict_types=1);

/* CLI-only: prints the SQL library as JSON for tools/make_complete_booklet.js.
   Requires no database connection; the query strings are static. */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("CLI only\n");
}

require __DIR__ . '/../includes/sql_queries.php';

echo json_encode([
    'library'  => sql_library(),
    'static'   => sql_static_examples(),
    'coverage' => sql_topic_coverage(),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
