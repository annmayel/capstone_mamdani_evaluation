<?php
declare(strict_types=1);
require_once __DIR__.'/proposal_evaluation.php';
require_once __DIR__.'/e3.php';
require_once __DIR__.'/submissions.php';

/** Panel averages for the latest submission of each stage, using assigned, complete sheets only. */
function dashboard_stage_results(PDO $pdo, int $projectId): array
{
    $results=['proposal_score'=>null,'final_score'=>null,'verdict'=>null];
    foreach (['proposal','final'] as $stage) {
        $submission=latest_stage_submission($pdo,$projectId,$stage);
        if (!$submission) continue;
        $sql=$stage==='proposal'
            ? "SELECT e.* FROM proposal_evaluations e WHERE e.project_id=? AND e.proposal_submission_id=? AND e.status='submitted' AND EXISTS (SELECT 1 FROM evaluator_assignments a WHERE a.project_id=e.project_id AND a.evaluator_id=e.evaluator_id) ORDER BY e.id"
            : "SELECT e.* FROM e3_evaluations e WHERE e.project_id=? AND e.final_submission_id=? AND e.status='submitted' AND EXISTS (SELECT 1 FROM final_defense_evaluator_assignments a WHERE a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id) ORDER BY e.id";
        $stmt=$pdo->prepare($sql);$stmt->execute([$projectId,(int)$submission['id']]);
        $criteria=$stage==='proposal'?proposal_criteria():e3_criteria();$valid=[];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $input=[];foreach($criteria as $criterion)$input[$criterion['key']]=isset($row[$criterion['key']])?(string)$row[$criterion['key']]:'';
            $check=$stage==='proposal'?proposal_validate_scores($input):e3_validate_scores($input);
            if (!$check['errors'] && count(array_filter($check['scores'],static fn($score)=>$score!==null))===count($criteria)) $valid[]=$check['scores'];
        }
        if ($valid) {
            $total=0.0;
            foreach ($criteria as $criterion) $total+=round(array_sum(array_map(static fn($scores)=>(float)$scores[$criterion['key']],$valid))/count($valid),2);
            $results[$stage==='proposal'?'proposal_score':'final_score']=round($total,2);
        }
        if ($stage==='final') {
            $verdict=$pdo->prepare('SELECT verdict_label FROM e3_final_verdicts WHERE project_id=? AND final_submission_id=? AND published_at IS NOT NULL ORDER BY id DESC LIMIT 1');
            $verdict->execute([$projectId,(int)$submission['id']]);$label=$verdict->fetchColumn();
            if ($label!==false && trim((string)$label)!=='') $results['verdict']=(string)$label;
        }
    }
    return $results;
}
