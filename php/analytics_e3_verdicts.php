<?php
declare(strict_types=1);

/** Published official E3 labels for each project's latest final submission. */
function analytics_published_e3_verdicts(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT v.project_id, v.verdict_label
        FROM e3_final_verdicts v
        INNER JOIN student_submissions s ON s.id = v.final_submission_id AND s.project_id = v.project_id AND s.stage = 'final'
        WHERE v.published_at IS NOT NULL AND s.id = (
            SELECT MAX(latest.id) FROM student_submissions latest
            WHERE latest.project_id = v.project_id AND latest.stage = 'final'
        )
        ORDER BY v.id DESC");
    $verdicts = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $id = (int) $row['project_id'];
        if (!isset($verdicts[$id]) && trim((string) $row['verdict_label']) !== '') $verdicts[$id] = (string) $row['verdict_label'];
    }
    return $verdicts;
}
