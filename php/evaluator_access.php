<?php

declare(strict_types=1);

/**
 * An evaluator assignment is a capability, not a second primary account role.
 *
 * Regular evaluator accounts may open their workspace even before receiving an
 * assignment. A Chairperson may do so only while their account is eligible to
 * evaluate and has at least one current Proposal or Final Hearing assignment.
 */
function user_has_evaluator_workspace_access(PDO $pdo, array $user): bool
{
    $userId = (int) ($user['id'] ?? 0);
    $role = (string) ($user['role'] ?? '');

    if ($userId < 1) {
        return false;
    }

    if ($role === 'evaluator') {
        return true;
    }

    if ($role !== 'dean') {
        return false;
    }

    // Re-read eligibility from the account record so a stale session cannot
    // retain evaluator workspace access after it has been revoked.
    $eligible = $pdo->prepare("SELECT can_evaluate FROM users WHERE id = ? AND role = 'dean' LIMIT 1");
    $eligible->execute([$userId]);
    if (!(bool) $eligible->fetchColumn()) {
        return false;
    }

    try {
        $assignment = $pdo->prepare(
            'SELECT EXISTS(SELECT 1 FROM evaluator_assignments WHERE evaluator_id = ?)
             OR EXISTS(SELECT 1 FROM final_defense_evaluator_assignments WHERE evaluator_id = ?)'
        );
        $assignment->execute([$userId, $userId]);
    } catch (PDOException $exception) {
        // Older installations without migration 024 can still authorize a
        // Chairperson for their Proposal assignments.
        $assignment = $pdo->prepare('SELECT EXISTS(SELECT 1 FROM evaluator_assignments WHERE evaluator_id = ?)');
        $assignment->execute([$userId]);
    }

    return (bool) $assignment->fetchColumn();
}

function require_evaluator_workspace_access(PDO $pdo, bool $forbiddenResponse = false): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!empty($_SESSION['user']) && user_has_evaluator_workspace_access($pdo, $_SESSION['user'])) {
        return;
    }

    if ($forbiddenResponse) {
        http_response_code(403);
        exit('Evaluator workspace access is required.');
    }

    header('Location: ../index.php');
    exit;
}
