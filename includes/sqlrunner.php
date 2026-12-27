<?php
declare(strict_types=1);

/**
 * Split a SQL script into single statements, respecting quotes and comments.
 * Good enough for BugTrail's own schema.sql / seed.sql (no DELIMITER blocks).
 *
 * @return string[]
 */
function sql_split(string $sql): array
{
    $stmts = [];
    $buf = '';
    $len = strlen($sql);
    $quote = null;               // current quote char or null
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        $n = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($quote !== null) {
            $buf .= $c;
            if ($c === '\\' && $quote !== '`' && $n !== '') {      // escaped char
                $buf .= $n;
                $i++;
            } elseif ($c === $quote) {
                if ($n === $quote) {                              // doubled quote
                    $buf .= $n;
                    $i++;
                } else {
                    $quote = null;
                }
            }
            continue;
        }
        if ($c === '-' && $n === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]))) {   // -- comment
            while ($i < $len && $sql[$i] !== "\n") { $i++; }
            continue;
        }
        if ($c === '#') {                                          // # comment
            while ($i < $len && $sql[$i] !== "\n") { $i++; }
            continue;
        }
        if ($c === '/' && $n === '*') {                            // /* comment */
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $len : $end + 1;
            continue;
        }
        if ($c === "'" || $c === '"' || $c === '`') {
            $quote = $c;
            $buf .= $c;
            continue;
        }
        if ($c === ';') {
            if (trim($buf) !== '') { $stmts[] = trim($buf); }
            $buf = '';
            continue;
        }
        $buf .= $c;
    }
    if (trim($buf) !== '') { $stmts[] = trim($buf); }
    return $stmts;
}

/** Execute every statement of a script; returns the number of statements run. */
function sql_run_script(PDO $pdo, string $sql): int
{
    $n = 0;
    foreach (sql_split($sql) as $stmt) {
        $pdo->exec($stmt);
        $n++;
    }
    return $n;
}

/**
 * Point a shipped schema/seed script at the configured database name.
 * Without this, a config with a different db.name still creates and seeds the
 * hard-coded `bugtrail` database — reset could wipe the wrong data set.
 */
function sql_retarget(string $script, string $dbName): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
        throw new InvalidArgumentException('Invalid database name in config.');
    }
    $script = preg_replace('/\bCREATE DATABASE IF NOT EXISTS `?\w+`?/i', 'CREATE DATABASE IF NOT EXISTS `' . $dbName . '`', $script);
    return preg_replace('/^\s*USE\s+`?\w+`?\s*;/mi', 'USE `' . $dbName . '`;', $script);
}

