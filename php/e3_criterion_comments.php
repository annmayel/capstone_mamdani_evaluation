<?php
declare(strict_types=1);

require_once __DIR__ . '/e3.php';

/** Check both ownership and the assignment for this exact final submission. */
function e3_comment_authorize(PDO $pdo, int $evaluationId, int $evaluatorId, bool $lock = false): array
{
    if ($evaluationId < 1 || $evaluatorId < 1) throw new InvalidArgumentException('Invalid evaluation or evaluator.');
    $sql = 'SELECT e.id, e.status FROM e3_evaluations e
        INNER JOIN final_defense_evaluator_assignments a ON a.project_id=e.project_id
        AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id
        INNER JOIN student_submissions s ON s.id=e.final_submission_id AND s.project_id=e.project_id AND s.stage=?
        WHERE e.id=? AND e.evaluator_id=? LIMIT 1';
    if ($lock && $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['final', $evaluationId, $evaluatorId]);
    $evaluation = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$evaluation) throw new RuntimeException('Evaluation is unavailable to this evaluator.');
    return $evaluation;
}

/** @return array<string,string> */
function e3_criterion_comments_get(PDO $pdo, int $evaluationId, int $evaluatorId): array
{
    e3_comment_authorize($pdo, $evaluationId, $evaluatorId);
    $stmt = $pdo->prepare('SELECT item_code, comment FROM e3_criterion_comments WHERE evaluation_id=? AND evaluator_id=? ORDER BY id');
    $stmt->execute([$evaluationId, $evaluatorId]);
    $comments = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (!isset(e3_criteria()[$row['item_code']])) throw new UnexpectedValueException('Invalid stored E3 item code.');
        $comments[$row['item_code']] = $row['comment'];
    }
    return $comments;
}

/** Caller must first authorize the role and access to this project/submission. */
function e3_comments_for_submission(PDO $pdo, int $projectId, int $submissionId): array
{
    $stmt = $pdo->prepare("SELECT c.evaluation_id,c.item_code,c.comment FROM e3_criterion_comments c
        INNER JOIN e3_evaluations e ON e.id=c.evaluation_id AND e.evaluator_id=c.evaluator_id
        INNER JOIN final_defense_evaluator_assignments a ON a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id
        INNER JOIN student_submissions s ON s.id=e.final_submission_id AND s.project_id=e.project_id AND s.stage='final'
        WHERE e.project_id=? AND e.final_submission_id=? AND e.status='submitted' ORDER BY c.id");
    $stmt->execute([$projectId,$submissionId]);
    $groups=[]; $valid=e3_criteria();
    foreach($stmt->fetchAll(PDO::FETCH_ASSOC) as $row){
        if(!isset($valid[$row['item_code']])) throw new UnexpectedValueException('Invalid stored E3 item code.');
        $groups[(int)$row['evaluation_id']][$row['item_code']]=$row['comment'];
    }
    return $groups;
}

/** Save supplied items atomically; empty strings clear an item without deleting records. */
function e3_criterion_comments_save(PDO $pdo, int $evaluationId, int $evaluatorId, array $comments): void
{
    $valid = e3_criteria();
    foreach ($comments as $code => $value) {
        if (!is_string($code) || !isset($valid[$code]) || !is_string($value)) throw new InvalidArgumentException('Invalid E3 item code or comment.');
    }
    $ownTransaction = !$pdo->inTransaction();
    $savepoint = 'e3_comment_save';
    if ($ownTransaction) $pdo->beginTransaction(); else $pdo->exec('SAVEPOINT ' . $savepoint);
    try {
        $evaluation = e3_comment_authorize($pdo, $evaluationId, $evaluatorId, true);
        if ($evaluation['status'] !== 'draft') throw new LogicException('Submitted evaluations cannot be edited.');
        // Validate availability even when the evaluator supplied no comments.
        if ($pdo->query('SELECT 1 FROM e3_criterion_comments WHERE 1=0') === false) throw new RuntimeException('E3 comment storage is unavailable.');
        $find = $pdo->prepare('SELECT evaluator_id FROM e3_criterion_comments WHERE evaluation_id=? AND item_code=?');
        $update = $pdo->prepare('UPDATE e3_criterion_comments SET comment=?, updated_at=CURRENT_TIMESTAMP WHERE evaluation_id=? AND evaluator_id=? AND item_code=?');
        $insert = $pdo->prepare('INSERT INTO e3_criterion_comments (evaluation_id,evaluator_id,item_code,comment) VALUES (?,?,?,?)');
        foreach ($comments as $code => $value) {
            $find->execute([$evaluationId, $code]);
            $owner = $find->fetchColumn();
            if ($owner !== false && (int) $owner !== $evaluatorId) throw new RuntimeException('Comment ownership mismatch.');
            if ($owner !== false) $update->execute([$value, $evaluationId, $evaluatorId, $code]);
            else $insert->execute([$evaluationId, $evaluatorId, $code, $value]);
        }
        if ($ownTransaction) $pdo->commit(); else $pdo->exec('RELEASE SAVEPOINT ' . $savepoint);
    } catch (Throwable $error) {
        if ($ownTransaction && $pdo->inTransaction()) $pdo->rollBack();
        elseif (!$ownTransaction && $pdo->inTransaction()) { $pdo->exec('ROLLBACK TO SAVEPOINT ' . $savepoint); $pdo->exec('RELEASE SAVEPOINT ' . $savepoint); }
        throw $error;
    }
}
