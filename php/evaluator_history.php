<?php
declare(strict_types=1);

/** Build one row per currently assigned project. No other evaluator's sheets are loaded. */
function evaluator_history_load(PDO $pdo, int $evaluatorId): array
{
    if ($evaluatorId < 1) throw new InvalidArgumentException('Invalid evaluator.');
    $projects = $pdo->prepare('SELECT p.id,p.title,p.group_name FROM projects p WHERE EXISTS (SELECT 1 FROM evaluator_assignments a WHERE a.project_id=p.id AND a.evaluator_id=?) OR EXISTS (SELECT 1 FROM final_defense_evaluator_assignments a WHERE a.project_id=p.id AND a.evaluator_id=?) ORDER BY p.id DESC');
    $projects->execute([$evaluatorId,$evaluatorId]);
    $rows=[];
    foreach ($projects->fetchAll(PDO::FETCH_ASSOC) as $project) {
        $project['proposal']=null;$project['final']=null;$rows[(int)$project['id']]=$project;
    }
    $queries=[
        'proposal' => "SELECT e.id,e.project_id,e.proposal_submission_id AS submission_id,e.status,e.total_score,e.submitted_at,e.updated_at FROM proposal_evaluations e INNER JOIN student_submissions s ON s.id=e.proposal_submission_id AND s.project_id=e.project_id AND s.stage='proposal' WHERE e.evaluator_id=? AND EXISTS (SELECT 1 FROM evaluator_assignments a WHERE a.project_id=e.project_id AND a.evaluator_id=e.evaluator_id) AND e.status IN ('submitted','draft') ORDER BY CASE WHEN e.status='submitted' THEN 0 ELSE 1 END, e.submitted_at DESC, e.updated_at DESC, e.id DESC",
        'final' => "SELECT e.id,e.project_id,e.final_submission_id AS submission_id,e.status,e.total_score,e.submitted_at,e.updated_at FROM e3_evaluations e INNER JOIN student_submissions s ON s.id=e.final_submission_id AND s.project_id=e.project_id AND s.stage='final' WHERE e.evaluator_id=? AND EXISTS (SELECT 1 FROM final_defense_evaluator_assignments a WHERE a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id) AND e.status IN ('submitted','draft') ORDER BY CASE WHEN e.status='submitted' THEN 0 ELSE 1 END, e.submitted_at DESC, e.updated_at DESC, e.id DESC",
    ];
    foreach ($queries as $stage=>$sql) {
        $stmt=$pdo->prepare($sql);$stmt->execute([$evaluatorId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
            $id=(int)$record['project_id'];
            if (isset($rows[$id]) && $rows[$id][$stage]===null) $rows[$id][$stage]=$record;
        }
    }
    $counts=['proposal'=>0,'final'=>0];$scores=[];
    foreach ($rows as &$row) {
        $dates=[];$completed=0;$inProgress=0;
        foreach (['proposal','final'] as $stage) {
            $record=$row[$stage];$status=$record['status']??null;$score=null;
            if ($status==='submitted') {
                $completed++;$counts[$stage]++;
                $raw=$record['total_score']??null;
                if ($raw!==null && is_numeric($raw) && is_finite((float)$raw) && (float)$raw>=0 && (float)$raw<=100) {$score=(float)$raw;$scores[]=$score;}
                if (!empty($record['submitted_at'])) $dates[]=(string)$record['submitted_at'];
            } elseif ($status==='draft') $inProgress++;
            $row[$stage.'_state']=$status==='submitted'?'completed':($status==='draft'?'in_progress':'not_started');
            $row[$stage.'_score']=$score;
        }
        rsort($dates,SORT_STRING);$row['last_evaluated']=$dates[0]??null;
        $row['progress']=$completed===2?'completed':(($completed>0||$inProgress>0)?'ongoing':'not_started');
    }
    unset($row);
    return ['rows'=>array_values($rows),'proposal_count'=>$counts['proposal'],'final_count'=>$counts['final'],'total_count'=>array_sum($counts),'average'=>$scores?array_sum($scores)/count($scores):null];
}
