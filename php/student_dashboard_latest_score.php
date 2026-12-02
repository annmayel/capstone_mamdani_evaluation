<?php
/** Most recent completed panel score by workflow stage for this student's project. */
function student_dashboard_latest_score(PDO $pdo, int $studentId, int $projectId): ?array
{
    foreach (['final', 'proposal'] as $stage) {
        try {
            if ($stage === 'final' && !final_defense_assignment_schema_available($pdo)) continue;
            if ($stage === 'proposal' && !proposal_evaluation_schema_available($pdo)) continue;
            $stmt = $pdo->prepare("SELECT s.id FROM student_submissions s INNER JOIN projects p ON p.id = s.project_id WHERE s.project_id = ? AND s.student_id = ? AND p.student_id = ? AND s.stage = ? ORDER BY s.id DESC");
            $stmt->execute([$projectId, $studentId, $studentId, $stage]);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $submissionId) {
                $panel = $stage === 'final'
                    ? e3_final_defense_panel_completion($pdo, $projectId, (int) $submissionId)
                    : proposal_panel_completion($pdo, $projectId, (int) $submissionId);
                $score = $panel['consolidated']['calculated_score'] ?? null;
                if (!empty($panel['ready']) && $score !== null) {
                    return ['stage' => $stage, 'score' => (float) $score, 'submission_id' => (int) $submissionId];
                }
            }
        } catch (Throwable $exception) {
            error_log('[student dashboard] Could not load latest ' . $stage . ' panel score: ' . $exception->getMessage());
        }
    }
    return null;
}
