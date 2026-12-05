<?php
declare(strict_types=1);

require_once __DIR__ . '/e3.php';

function chairperson_schema_available(PDO $pdo): bool
{
    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type='table' AND name='chairperson_evaluations'");
            $stmt->execute();
            return (bool) $stmt->fetchColumn();
        }
        return (bool) $pdo->query("SHOW TABLES LIKE 'chairperson_evaluations'")->fetchColumn();
    } catch (Throwable $error) {
        return false;
    }
}

function chairperson_appointment(PDO $pdo, int $projectId, int $submissionId, int $chairpersonId): ?array
{
    if (!chairperson_schema_available($pdo)) return null;
    $stmt = $pdo->prepare(
        "SELECT * FROM final_hearing_chairperson_appointments
         WHERE project_id=? AND final_submission_id=? AND chairperson_id=? AND status='active'
         LIMIT 1"
    );
    $stmt->execute([$projectId, $submissionId, $chairpersonId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function chairperson_evaluation(PDO $pdo, int $projectId, int $submissionId, int $chairpersonId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM chairperson_evaluations
         WHERE project_id=? AND final_submission_id=? AND chairperson_id=? ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$projectId, $submissionId, $chairpersonId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function chairperson_save_evaluation(
    PDO $pdo,
    int $projectId,
    int $submissionId,
    int $chairpersonId,
    array $scores,
    float $total,
    array $comments,
    ?string $remarks,
    ?string $revisions,
    ?string $suggestions,
    ?string $recommendations,
    bool $submit
): int {
    $appointment = chairperson_appointment($pdo, $projectId, $submissionId, $chairpersonId);
    if (!$appointment) throw new RuntimeException('A valid active Chairperson appointment is required.');
    foreach (e3_criteria() as $criterion) {
        if (!array_key_exists($criterion['key'], $scores) || $scores[$criterion['key']] === null) {
            throw new InvalidArgumentException('Every Chairperson criterion must be scored before submission.');
        }
    }

    $pdo->beginTransaction();
    try {
        $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $stmt = $pdo->prepare(
            'SELECT id,status FROM chairperson_evaluations
             WHERE project_id=? AND final_submission_id=? AND chairperson_id=? ORDER BY id DESC LIMIT 1' . $lock
        );
        $stmt->execute([$projectId, $submissionId, $chairpersonId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($existing && $existing['status'] === 'submitted') {
            throw new LogicException('This Chairperson evaluation has already been submitted.');
        }

        $values = [];
        foreach (e3_criteria() as $criterion) $values[] = $scores[$criterion['key']];
        $status = $submit ? 'submitted' : 'draft';
        $submittedAt = $submit ? date('Y-m-d H:i:s') : null;

        if ($existing) {
            $update = $pdo->prepare(
                'UPDATE chairperson_evaluations SET
                 fr1_1=?,fr1_2=?,fr1_3=?,fr1_4=?,arc2_1=?,arc2_2=?,arc2_3=?,
                 dp3_1=?,dp3_2=?,pmd4_1=?,pmd4_2=?,pmd4_3=?,
                 total_score=?,remarks=?,revisions=?,suggestions=?,recommendations=?,
                 status=?,submitted_at=? WHERE id=? AND status=?'
            );
            $update->execute(array_merge($values, [
                $total, $remarks, $revisions, $suggestions, $recommendations,
                $status, $submittedAt, (int) $existing['id'], 'draft'
            ]));
            $evaluationId = (int) $existing['id'];
        } else {
            $insert = $pdo->prepare(
                'INSERT INTO chairperson_evaluations(
                 project_id,final_submission_id,chairperson_id,appointment_id,
                 fr1_1,fr1_2,fr1_3,fr1_4,arc2_1,arc2_2,arc2_3,
                 dp3_1,dp3_2,pmd4_1,pmd4_2,pmd4_3,
                 total_score,remarks,revisions,suggestions,recommendations,status,submitted_at
                ) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
            );
            $insert->execute(array_merge(
                [$projectId, $submissionId, $chairpersonId, (int) $appointment['id']],
                $values,
                [$total, $remarks, $revisions, $suggestions, $recommendations, $status, $submittedAt]
            ));
            $evaluationId = (int) $pdo->lastInsertId();
        }

        foreach (e3_criteria() as $code => $criterion) {
            $comment = trim((string) ($comments[$code] ?? ''));
            $find = $pdo->prepare('SELECT id FROM chairperson_evaluation_comments WHERE evaluation_id=? AND chairperson_id=? AND item_code=?');
            $find->execute([$evaluationId, $chairpersonId, $code]);
            $commentId = $find->fetchColumn();
            if ($commentId) {
                $pdo->prepare('UPDATE chairperson_evaluation_comments SET comment=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')
                    ->execute([$comment ?: null, (int) $commentId]);
            } else {
                $pdo->prepare('INSERT INTO chairperson_evaluation_comments(evaluation_id,chairperson_id,item_code,comment) VALUES(?,?,?,?)')
                    ->execute([$evaluationId, $chairpersonId, $code, $comment ?: null]);
            }
        }

        $pdo->commit();
        if ($submit) {
            try {
                require_once __DIR__ . '/e4.php';
                e4_auto_generate($pdo, $projectId, $submissionId);
            } catch (Throwable $error) {
                error_log('[chairperson e4 auto-generation] ' . $error->getMessage());
            }
        }
        return $evaluationId;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
