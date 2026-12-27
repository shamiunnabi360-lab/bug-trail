<?php
declare(strict_types=1);

/**
 * Defect lifecycle engine. Every status change in BugTrail goes through
 * apply_transition(), which validates the move, the actor's role and the
 * business rules, updates the defect and writes an immutable history row.
 * Call it inside a database transaction.
 */
class RuleException extends RuntimeException {}

/**
 * from => to => [roles allowed, via]
 * via = null  : a person may trigger it from the defect page
 * via = 'fix' : only happens when a developer submits a fix attempt
 * via = 'qa'  : only happens when QA records a test run
 */
function transition_map(): array
{
    $pm  = [ROLE_PM];
    $res = ['Duplicate', 'Not Reproducible', "Won't Fix"];
    $map = [
        'New'          => ['Triaged' => [$pm, null]],
        'Triaged'      => ['Assigned' => [$pm, null]],
        'Assigned'     => ['In Progress' => [[ROLE_DEV, ROLE_PM], null]],
        'In Progress'  => ['Ready for QA' => [[ROLE_DEV], 'fix']],
        'Ready for QA' => ['Verified' => [[ROLE_QA], 'qa'], 'In Progress' => [[ROLE_QA], 'qa']],
        'Verified'     => ['Closed' => [$pm, null], 'In Progress' => [[ROLE_QA], 'qa']],
        'Closed'       => ['Reopened' => [[ROLE_PM, ROLE_QA], null]],
        'Reopened'     => ['In Progress' => [[ROLE_DEV, ROLE_PM], null], 'Assigned' => [$pm, null]],
        'Duplicate'        => ['Reopened' => [$pm, null]],
        'Not Reproducible' => ['Reopened' => [$pm, null]],
        "Won't Fix"        => ['Reopened' => [$pm, null]],
    ];
    // Reopen after a failed QA run on a closed defect
    $map['Closed']['Reopened'] = [[ROLE_PM, ROLE_QA], null];
    // Managers may record a justified outcome from any pre-verification state
    foreach (['New', 'Triaged', 'Assigned', 'In Progress', 'Reopened'] as $from) {
        foreach ($res as $to) {
            $map[$from][$to] = [$pm, null];
        }
    }
    return $map;
}

/** Transitions a person can trigger by hand from the defect page, for this role. */
function manual_transitions(string $status, array $user): array
{
    $out = [];
    foreach (transition_map()[$status] ?? [] as $to => [$roles, $via]) {
        if ($via === null && in_array($user['role'], $roles, true)) {
            $out[] = $to;
        }
    }
    return $out;
}

/**
 * Validate and perform a status change.
 * @param array       $defect current defect row (must be freshly read)
 * @param string|null $via    null for manual, 'fix' or 'qa' for system-driven flows
 * @throws RuleException with a human-readable reason when the move is rejected
 */
function apply_transition(array $defect, string $to, array $actor, ?string $note, ?string $via = null): void
{
    $from = (string)$defect['status'];
    $map  = transition_map();

    if (!isset($map[$from][$to])) {
        throw new RuleException("Invalid transition: a defect cannot go from “{$from}” to “{$to}”.");
    }
    [$roles, $requiredVia] = $map[$from][$to];
    if ($requiredVia !== $via) {
        $why = $requiredVia === 'fix' ? 'by submitting a fix attempt' : ($requiredVia === 'qa' ? 'by recording a QA test run' : 'manually');
        throw new RuleException("“{$from}” → “{$to}” can only happen {$why}.");
    }
    if (!in_array($actor['role'], $roles, true)) {
        throw new RuleException('Your role (' . $actor['role'] . ') may not move a defect from “' . $from . '” to “' . $to . '”.');
    }
    // A developer may only act on defects assigned to them
    if ($actor['role'] === ROLE_DEV && (int)$defect['assignee_id'] !== (int)$actor['user_id']) {
        throw new RuleException('Developers can only act on defects assigned to them.');
    }
    if ($to === 'Assigned' && empty($defect['assignee_id'])) {
        throw new RuleException('Choose an assignee before moving the defect to “Assigned”.');
    }
    if (in_array($to, ['Duplicate', 'Not Reproducible', "Won't Fix"], true) && trim((string)$note) === '') {
        throw new RuleException("A justification note is required for “{$to}”.");
    }
    if ($to === 'Reopened' && trim((string)$note) === '') {
        throw new RuleException('A note explaining why the defect is reopened is required.');
    }
    if ($to === 'Closed' && $from !== 'Verified') {
        throw new RuleException('A defect must be Verified before it can be Closed.');
    }

    $closes  = in_array($to, TERMINAL, true);
    $reopens = $to === 'Reopened';
    $st = db()->prepare(
        'UPDATE defects SET status = ?, closed_at = ' . ($closes ? 'NOW()' : 'NULL')
        . ($reopens ? ', reopen_count = reopen_count + 1' : '')
        . ' WHERE defect_id = ? AND status = ?'
    );
    $st->execute([$to, $defect['defect_id'], $from]);
    if ($st->rowCount() !== 1) {
        throw new RuleException('This defect was changed by someone else. Reload the page and try again.');
    }
    add_history((int)$defect['defect_id'], (int)$actor['user_id'], 'status_change', $from, $to, $note);
}

/** Allocate a human-readable key such as BT-000123 from the auto-increment id. */
function make_defect_key(int $defectId): string
{
    return sprintf('BT-%06d', $defectId);
}

/** Advisory duplicate check (same project + component + normalised title among open defects). */
function find_duplicates(int $projectId, ?int $componentId, string $title): array
{
    $params = [$projectId, normalize_title($title)];
    $sql = 'SELECT defect_id, defect_key, title, status FROM defects
            WHERE project_id = ? AND title_norm = ? AND ' . open_status_sql('defects');
    if ($componentId !== null) {
        $sql .= ' AND (component_id = ? OR component_id IS NULL)';
        $params[] = $componentId;
    }
    return q_all($sql . ' LIMIT 5', $params);
}
