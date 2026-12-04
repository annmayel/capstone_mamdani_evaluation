<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/student_auth.php';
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
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Official CEIT-UR-E4</title><link rel="stylesheet" href="../assets/style.css?v=20261203"></head><body><main class="main-content" style="margin-left:0;width:100%"><div class="evaluation-content"><a class="btn ghost" href="student_dashboard.php?view=results">← Back to Evaluation Results</a>
<?php if(!$record):?><section class="evaluation-card"><h1>CEIT-UR-E4 Pending Publication</h1><p>The official CEIT-UR-E4 is not yet available.</p></section><?php else:$gate=json_decode((string)$record['gate_check_json'],true)?:[];$hearing=json_decode((string)$record['hearing_json'],true)?:[];$revisions=json_decode((string)$record['revisions_json'],true)?:[];?>
<header class="main-header"><div class="main-header-text"><h1>CEIT-UR-E4 — Panel's Consolidated Verdict</h1><p><?=esc($project['title'])?></p></div></header>
<section class="evaluation-card"><p><strong>Publication status:</strong> Published</p><p><strong>Proposal Evaluation Score (reference only):</strong> <?=is_numeric($project['proposal_official_score']??null)?number_format((float)$project['proposal_official_score'],2).' / 100':'Not available'?> <small>Does not affect the Final Hearing verdict.</small></p><p><strong>Final Hearing Average Score:</strong> <?=number_format((float)$record['final_score'],2)?> / 100</p><p><strong>Official Verdict:</strong> <?=esc($record['verdict_label'])?></p><p><strong>Published Date:</strong> <?=esc(date('M d, Y g:i A',strtotime($record['published_at'])))?></p><div style="margin-top:12px"><a class="btn primary" href="view_e4_pdf.php?project_id=<?=(int)$project['id']?>" target="_blank">View / Print PDF</a> <a class="btn ghost" href="view_e4_pdf.php?project_id=<?=(int)$project['id']?>&amp;download=1">Download PDF</a></div></section>
<section class="evaluation-card"><h2>Revisions, Comments and Recommendations</h2><p><?=nl2br(esc($revisions['items']??'None'))?></p><?php if(trim((string)($record['chairperson_comments']??''))!==''):?><p><strong>Chairperson comments:</strong><br><?=nl2br(esc($record['chairperson_comments']))?></p><?php endif;?></section>
<?php endif;?></div></main></body></html>
