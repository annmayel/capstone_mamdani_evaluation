<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/student_auth.php';
require_once __DIR__ . '/../php/e4.php';
$user = require_approved_student($pdo);
$projectStmt = $pdo->prepare('SELECT * FROM projects WHERE student_id=? LIMIT 1');
$projectStmt->execute([(int)$user['id']]);
$project = $projectStmt->fetch(PDO::FETCH_ASSOC);
$record = null;
$finalSubmission = null;
if ($project) {
    require_once __DIR__ . '/../php/submissions.php';
    $finalSubmission = latest_stage_submission($pdo,(int)$project['id'],'final');
    $stmt = $pdo->prepare('SELECT * FROM ceit_ur_e4_verdicts WHERE project_id=? AND final_submission_id=? AND status=? AND published_at IS NOT NULL LIMIT 1');
    $stmt->execute([(int)$project['id'],(int)($finalSubmission['id']??0),'published']);
    $record = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
if ($record && $finalSubmission) {
    try {
        $proposalDetails = e4_proposal_data($pdo, $project);
        $panel = e4_panel_data($pdo, (int) $project['id'], (int) $finalSubmission['id']);
    } catch (Throwable $error) {
        log_workflow_database_error('ceit_ur_e4','load_student_source_evaluator_details',$error,'021/024/025/026');
        http_response_code(503);
        exit('E4 evaluator score/comment data is unavailable. Apply workflow migrations 021, 024, 025, and 026, then retry.');
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Official CEIT-UR-E4</title><link rel="stylesheet" href="../assets/style.css?v=20261203"></head><body><main class="main-content" style="margin-left:0;width:100%"><div class="evaluation-content"><a class="btn ghost" href="student_dashboard.php?view=results">← Back to Evaluation Results</a>
<?php if(!$record):?><section class="evaluation-card"><h1>CEIT-UR-E4 Pending Publication</h1><p>The official CEIT-UR-E4 is not yet available.</p></section><?php else:$gate=json_decode((string)$record['gate_check_json'],true)?:[];$hearing=json_decode((string)$record['hearing_json'],true)?:[];$revisions=json_decode((string)$record['revisions_json'],true)?:[];?>
<header class="main-header"><div class="main-header-text"><h1>CEIT-UR-E4 — Panel's Consolidated Verdict</h1><p><?=esc($project['title'])?></p></div></header>
<section class="evaluation-card"><p><strong>Publication status:</strong> Published</p><p><strong>Proposal Evaluation Score (reference only):</strong> <?=is_numeric($project['proposal_official_score']??null)?number_format((float)$project['proposal_official_score'],2).' / 100':'Not available'?> <small>Does not affect the Final Hearing verdict.</small></p><p><strong>Final Hearing Average Score:</strong> <?=number_format((float)$record['final_score'],2)?> / 100</p><p><strong>Official Verdict:</strong> <?=esc($record['verdict_label'])?></p><p><strong>Published Date:</strong> <?=esc(date('M d, Y g:i A',strtotime($record['published_at'])))?></p><div style="margin-top:12px"><a class="btn primary" href="view_e4_pdf.php?project_id=<?=(int)$project['id']?>" target="_blank">View / Print PDF</a> <a class="btn ghost" href="view_e4_pdf.php?project_id=<?=(int)$project['id']?>&amp;download=1">Download PDF</a></div></section>
<section class="evaluation-card"><h2>Proposal Evaluation — Individual Evaluator Scores and Comments</h2><p>Read-only copies of submitted Proposal Evaluation sheets.</p><?php if(!$proposalDetails['evaluations']):?><p>No complete evaluator sheets were recorded for the official Proposal Evaluation.</p><?php else:foreach($proposalDetails['evaluations'] as$proposalEvaluation):?><h3><?=esc($proposalEvaluation['evaluator_name'])?> — Total: <?=number_format((float)$proposalEvaluation['total_score'],2)?> / 100</h3><table class="data-table"><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody><?php foreach($proposalEvaluation['criterion_details'] as$code=>$detail):?><tr><td><?=esc($code)?></td><td><?=esc($detail['label'])?></td><td><?=number_format($detail['score'],2)?> / <?=number_format($detail['maximum'],2)?></td><td><?=nl2br(esc($detail['comment']!==''?$detail['comment']:'No comment recorded.'))?></td></tr><?php endforeach;?></tbody></table><p><strong>Overall comments:</strong><br><?=nl2br(esc(trim((string)($proposalEvaluation['overall_comments']??''))?:'No comment recorded.'))?></p><p><strong>Recommendations:</strong><br><?=nl2br(esc(trim((string)($proposalEvaluation['recommendations']??''))?:'No recommendations recorded.'))?></p><p><strong>Required revisions:</strong><br><?=nl2br(esc(trim((string)($proposalEvaluation['required_revisions']??''))?:'No revisions recorded.'))?></p><?php endforeach;endif;?></section>
<section class="evaluation-card"><h2>Final Hearing E3 — Individual Evaluator Scores and Comments</h2><p>Read-only copies of submitted CEIT-UR-E3 sheets for this Final Hearing.</p><?php foreach($panel['evaluations'] as$evaluation):?><h3><?=esc($evaluation['full_name'])?> — Total: <?=number_format((float)$evaluation['total_score'],2)?> / 100</h3><table class="data-table"><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody><?php foreach($evaluation['criterion_details'] as$code=>$detail):?><tr><td><?=esc($code)?></td><td><?=esc($detail['label'])?></td><td><?=number_format($detail['score'],2)?> / <?=number_format($detail['maximum'],2)?></td><td><?=nl2br(esc($detail['comment']!==''?$detail['comment']:'No comment recorded.'))?></td></tr><?php endforeach;?></tbody></table><p><strong>General comments:</strong><br><?=nl2br(esc(trim((string)($evaluation['remarks']??''))?:'No comment recorded.'))?></p><p><strong>Revisions:</strong><br><?=nl2br(esc(trim((string)($evaluation['revisions']??''))?:'No revisions recorded.'))?></p><?php endforeach;?></section>
<section class="evaluation-card"><h2>Revisions, Comments and Recommendations</h2><p><?=nl2br(esc($revisions['items']??'None'))?></p><?php if(trim((string)($record['chairperson_comments']??''))!==''):?><p><strong>Chairperson comments:</strong><br><?=nl2br(esc($record['chairperson_comments']))?></p><?php endif;?></section>
<?php endif;?></div></main></body></html>
