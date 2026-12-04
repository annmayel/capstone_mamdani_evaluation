<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/e3.php';
require_once __DIR__ . '/../php/e4.php';
require_once __DIR__ . '/../php/submissions.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$chairpersonId = (int) ($_SESSION['user']['id'] ?? 0);
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'dean') {
    header('Location: ../index.php');
    exit;
}

$projectId = (int) ($_GET['project_id'] ?? 0);
$projectStmt = $pdo->prepare('SELECT * FROM projects WHERE id=? LIMIT 1');
$projectStmt->execute([$projectId]);
$project = $projectStmt->fetch(PDO::FETCH_ASSOC);
$errors = [];
$success = '';
$record = null;
$finalSubmission = $project ? latest_stage_submission($pdo, $projectId, 'final') : null;
$schemaReady = e4_table_available($pdo);
if (!$schemaReady) {
    http_response_code(503);
    exit('CEIT-UR-E4 storage is not ready. Apply migration 026 in this environment first.');
}
try {
    $panel = $finalSubmission ? e4_panel_data($pdo, $projectId, (int) $finalSubmission['id']) : ['assignments'=>[], 'evaluations'=>[], 'complete'=>false, 'calculated_score'=>null];
    $proposalDetails = $project ? e4_proposal_data($pdo, $project) : ['submission_id'=>null,'official_score'=>null,'calculated_score'=>null,'evaluations'=>[]];
} catch (Throwable $error) {
    log_workflow_database_error('ceit_ur_e4','load_source_evaluator_details',$error,'021/024/025/026');
    http_response_code(503);
    exit('E4 evaluator score/comment data is unavailable. Apply workflow migrations 021, 024, 025, and 026, then retry.');
}
$authorized = $finalSubmission ? e4_authorized_chairperson($pdo, $projectId, (int) $finalSubmission['id'], $chairpersonId) : false;
if ($project && $finalSubmission && !$authorized) {
    http_response_code(403);
    exit('Only the assigned Final Hearing Chairperson may access this CEIT-UR-E4.');
}

if ($project && $finalSubmission && e4_table_available($pdo)) {
    $recordStmt = $pdo->prepare('SELECT * FROM ceit_ur_e4_verdicts WHERE project_id=? AND final_submission_id=? LIMIT 1');
    $recordStmt->execute([$projectId, (int) $finalSubmission['id']]);
    $record = $recordStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$gate = $record ? json_decode((string) $record['gate_check_json'], true) : [];
$hearing = $record ? json_decode((string) $record['hearing_json'], true) : [];
$revisions = $record ? json_decode((string) $record['revisions_json'], true) : [
    'items' => e4_consolidated_revisions($panel['evaluations']),
    'routing' => '',
];
$signatures = $record ? json_decode((string) $record['signatures_json'], true) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $project && $finalSubmission) {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $errors[] = 'Your session could not be verified.';
    } elseif (!$authorized) {
        $errors[] = 'Only the assigned Final Hearing Chairperson may create or change this CEIT-UR-E4.';
    } elseif ($record && $record['status'] === 'published') {
        $errors[] = 'The published CEIT-UR-E4 cannot be changed.';
    } else {
        $action = (string) ($_POST['action'] ?? 'draft');
        $gate = [];
        foreach (e4_gate_requirements() as $key => $label) {
            $gate[$key] = ($_POST['gate'][$key] ?? '0') === '1';
        }
        $gate['venue'] = trim((string) ($_POST['venue'] ?? ''));
        $gate['actual_start'] = trim((string) ($_POST['actual_start'] ?? ''));
        $gate['actual_end'] = trim((string) ($_POST['actual_end'] ?? ''));

        $hearing = [
            'pack_version' => trim((string) ($_POST['pack_version'] ?? '')),
            'private_start' => trim((string) ($_POST['private_start'] ?? '')),
            'private_end' => trim((string) ($_POST['private_end'] ?? '')),
            'adviser_withdrawal_return' => trim((string) ($_POST['adviser_withdrawal_return'] ?? '')),
            'recorder_minutes' => trim((string) ($_POST['recorder_minutes'] ?? '')),
            'essential_outcome' => trim((string) ($_POST['essential_outcome'] ?? '')),
            'basis' => trim((string) ($_POST['basis'] ?? '')),
            'selected_evidence' => trim((string) ($_POST['selected_evidence'] ?? '')),
            'member_qa_record' => trim((string) ($_POST['member_qa_record'] ?? '')),
        ];
        $revisions = [
            'items' => trim((string) ($_POST['revisions_items'] ?? '')),
            'routing' => trim((string) ($_POST['revision_routing'] ?? '')),
        ];
        $signatures = [
            'proponent_1' => trim((string) ($_POST['proponent_1'] ?? '')),
            'proponent_2' => trim((string) ($_POST['proponent_2'] ?? '')),
            'adviser' => trim((string) ($_POST['adviser_signature'] ?? '')),
            'chairperson' => trim((string) ($_POST['chairperson_signature'] ?? ($_SESSION['user']['full_name'] ?? ''))),
            'member_1' => trim((string) ($_POST['member_1_signature'] ?? '')),
            'member_2' => trim((string) ($_POST['member_2_signature'] ?? '')),
            'proponent_1_date' => trim((string) ($_POST['proponent_1_date'] ?? '')),
            'proponent_2_date' => trim((string) ($_POST['proponent_2_date'] ?? '')),
            'adviser_date' => trim((string) ($_POST['adviser_date'] ?? '')),
            'chairperson_date' => trim((string) ($_POST['chairperson_date'] ?? '')),
            'member_1_date' => trim((string) ($_POST['member_1_date'] ?? '')),
            'member_2_date' => trim((string) ($_POST['member_2_date'] ?? '')),
        ];

        $calculated = $panel['calculated_score'];
        $finalScoreInput = trim((string) ($_POST['final_score'] ?? ''));
        $finalScore = $finalScoreInput === '' ? null : (is_numeric($finalScoreInput) ? (float) $finalScoreInput : NAN);
        $reason = trim((string) ($_POST['departure_reason'] ?? ''));
        $authority = trim((string) ($_POST['departure_authority'] ?? ''));
        $comments = trim((string) ($_POST['chairperson_comments'] ?? ''));
        $hasDeparture = $calculated !== null && $finalScore !== null && abs($finalScore - $calculated) > 0.009;
        if (!in_array($action, ['draft', 'publish'], true)) {
            $errors[] = 'Invalid CEIT-UR-E4 action.';
        } elseif ($action === 'publish') {
            if ($finalScore === null) {
                $errors[] = 'Enter the final score before publishing.';
            } else {
                $errors = array_merge($errors, e4_release_validation($panel, $gate, $hearing, $revisions, $signatures, $finalScore, $reason, $authority));
                if (!$proposalDetails['evaluations']) {
                    $errors[] = 'Complete submitted Proposal Evaluation score sheets for the official proposal submission before publishing E4.';
                }
            }
        } elseif ($finalScore !== null && (!is_finite($finalScore) || $finalScore < 0 || $finalScore > 100)) {
            $errors[] = 'Final score must be from 0 to 100.';
        }

        if (!$errors) {
            $verdict = $finalScore !== null && is_finite($finalScore) && $finalScore >= 0 && $finalScore <= 100
                ? e4_official_verdict($finalScore)
                : null;
            $status = $action === 'publish' ? 'published' : 'draft';
            try {
                $pdo->beginTransaction();
                $gateJson = json_encode($gate, JSON_UNESCAPED_UNICODE);
                $hearingJson = json_encode($hearing, JSON_UNESCAPED_UNICODE);
                $revisionsJson = json_encode($revisions, JSON_UNESCAPED_UNICODE);
                $signaturesJson = json_encode($signatures, JSON_UNESCAPED_UNICODE);
                $publishedAt = $status === 'published' ? date('Y-m-d H:i:s') : null;
                if ($record) {
                    $update = $pdo->prepare('UPDATE ceit_ur_e4_verdicts SET status=?, calculated_score=?, final_score=?, verdict_label=?, gate_check_json=?, hearing_json=?, revisions_json=?, signatures_json=?, has_departure=?, departure_reason=?, departure_authority=?, chairperson_comments=?, updated_by=?, released_by=?, published_at=? WHERE id=?');
                    $update->execute([$status,$calculated,$finalScore,$verdict['label']??null,$gateJson,$hearingJson,$revisionsJson,$signaturesJson,$hasDeparture?1:0,$reason?:null,$authority?:null,$comments?:null,$chairpersonId,$status==='published'?$chairpersonId:null,$publishedAt,(int)$record['id']]);
                } else {
                    $insert = $pdo->prepare('INSERT INTO ceit_ur_e4_verdicts(project_id,final_submission_id,chairperson_id,status,calculated_score,final_score,verdict_label,gate_check_json,hearing_json,revisions_json,signatures_json,has_departure,departure_reason,departure_authority,chairperson_comments,created_by,updated_by,released_by,published_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $insert->execute([$projectId,(int)$finalSubmission['id'],$chairpersonId,$status,$calculated,$finalScore,$verdict['label']??null,$gateJson,$hearingJson,$revisionsJson,$signaturesJson,$hasDeparture?1:0,$reason?:null,$authority?:null,$comments?:null,$chairpersonId,$chairpersonId,$status==='published'?$chairpersonId:null,$publishedAt]);
                }
                $pdo->commit();
                $success = $status === 'published' ? 'CEIT-UR-E4 published. Students can now view and download it.' : 'CEIT-UR-E4 draft saved.';
                header('Location: e4_verdict.php?project_id='.$projectId.'&saved=1');
                exit;
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                log_workflow_database_error('ceit_ur_e4','save_or_publish',$error);
                $errors[] = 'The CEIT-UR-E4 could not be saved.';
            }
        }
    }
}
if (isset($_GET['saved'])) $success = 'CEIT-UR-E4 saved.';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CEIT-UR-E4 Consolidated Verdict</title><link rel="stylesheet" href="../assets/style.css?v=20261203"><link rel="stylesheet" href="e3-verdict.css?v=20261203"></head><body><main class="main-content" style="margin-left:0;width:100%"><div class="evaluation-content">
<header class="main-header"><div class="main-header-text"><h1>CEIT-UR-E4 — Panel's Consolidated Verdict</h1><p><?=esc($project['title'] ?? 'Project not found')?></p><p><a href="e3_verdict.php?project_id=<?=$projectId?>">← Back to CEIT-UR-E3 review</a></p></div></header>
<?php if($success):?><div class="evaluation-notice success"><?=esc($success)?></div><?php endif; if($errors):?><div class="evaluation-notice error"><ul><?php foreach(array_unique($errors) as$error):?><li><?=esc($error)?></li><?php endforeach;?></ul></div><?php endif;?>
<?php if(!$project||!$finalSubmission):?><section class="evaluation-card"><p>Final Hearing submission not found.</p></section><?php else:?>
<section class="evaluation-card"><h2>Consolidation Overview</h2><p><strong>Official Proposal Evaluation Score:</strong> <?=is_numeric($project['proposal_official_score']??null)?number_format((float)$project['proposal_official_score'],2).' / 100':'Not available'?> <small>Reference only; does not affect the Final Hearing verdict.</small></p><p><strong>Submitted Proposal evaluator sheets:</strong> <?=count($proposalDetails['evaluations'])?><?=!empty($proposalDetails['submission_id'])?' (official proposal submission #'.(int)$proposalDetails['submission_id'].')':''?></p><p><strong>Submitted CEIT-UR-E3 sheets:</strong> <?=count($panel['evaluations'])?> / 3</p><p><strong>Final Hearing calculated average:</strong> <?= $panel['calculated_score']===null?'Pending':number_format($panel['calculated_score'],2).' / 100'?></p><p><strong>Status:</strong> <?=esc($record['status']??'Incomplete')?></p><?php if(!$authorized):?><p><strong>Access:</strong> Current user is not the assigned Chairperson.</p><?php endif;?></section>
<section class="evaluation-card"><h2>Proposal Evaluation — Individual Evaluator Scores and Comments</h2><p>Read-only copy from the submitted score sheets for the official Proposal Evaluation. These scores are shown separately and do not determine the Final Hearing verdict.</p><?php if(!$proposalDetails['evaluations']):?><p>No complete submitted evaluator sheets were found for the official proposal submission.</p><?php else:foreach($proposalDetails['evaluations'] as$proposalEvaluation):?><h3><?=esc($proposalEvaluation['evaluator_name'])?> — Total: <?=number_format((float)$proposalEvaluation['total_score'],2)?> / 100</h3><table class="data-table"><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody><?php foreach($proposalEvaluation['criterion_details'] as$code=>$detail):?><tr><td><?=esc($code)?></td><td><?=esc($detail['label'])?></td><td><?=number_format($detail['score'],2)?> / <?=number_format($detail['maximum'],2)?></td><td><?=nl2br(esc($detail['comment']!==''?$detail['comment']:'No comment recorded.'))?></td></tr><?php endforeach;?></tbody></table><p><strong>Overall comments:</strong><br><?=nl2br(esc(trim((string)($proposalEvaluation['overall_comments']??''))?:'No comment recorded.'))?></p><p><strong>Recommendations:</strong><br><?=nl2br(esc(trim((string)($proposalEvaluation['recommendations']??''))?:'No recommendations recorded.'))?></p><p><strong>Required revisions:</strong><br><?=nl2br(esc(trim((string)($proposalEvaluation['required_revisions']??''))?:'No revisions recorded.'))?></p><?php endforeach;endif;?></section>
<section class="evaluation-card"><h2>Part 2 — Final Hearing Panel Scoring Summary</h2><table class="data-table"><thead><tr><th>Role</th><th>Evaluator</th><th>Verdict</th><th>Score</th></tr></thead><tbody>
<?php $memberNo=0;foreach($panel['evaluations'] as$evaluation):$isPanelChair=(int)$evaluation['evaluator_id']===(int)$panel['chairperson_id'];$role=$isPanelChair?'Panel Chairperson':'Panel Member '.(++$memberNo);$individual=e3_verdict((float)$evaluation['total_score']);?><tr><td><?=esc($role)?></td><td><?=esc($evaluation['full_name'])?></td><td><?=esc($individual['label'])?></td><td><?=number_format((float)$evaluation['total_score'],2)?></td></tr><?php endforeach;if(count($panel['evaluations'])<3):?><tr><td colspan="4">Missing submitted CEIT-UR-E3 evaluation(s).</td></tr><?php endif;?></tbody></table></section>
<section class="evaluation-card"><h2>Final Hearing E3 — Individual Evaluator Scores and Comments</h2><p>Read-only copy from each submitted CEIT-UR-E3 sheet for this Final Hearing submission.</p><?php foreach($panel['evaluations'] as$evaluation):?><h3><?=esc($evaluation['full_name'])?> — Total: <?=number_format((float)$evaluation['total_score'],2)?> / 100</h3><table class="data-table"><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody><?php foreach($evaluation['criterion_details'] as$code=>$detail):?><tr><td><?=esc($code)?></td><td><?=esc($detail['label'])?></td><td><?=number_format($detail['score'],2)?> / <?=number_format($detail['maximum'],2)?></td><td><?=nl2br(esc($detail['comment']!==''?$detail['comment']:'No comment recorded.'))?></td></tr><?php endforeach;?></tbody></table><p><strong>General comments:</strong><br><?=nl2br(esc(trim((string)($evaluation['remarks']??''))?:'No comment recorded.'))?></p><p><strong>Revisions:</strong><br><?=nl2br(esc(trim((string)($evaluation['revisions']??''))?:'No revisions recorded.'))?></p><?php endforeach;?></section>
<form method="post" onsubmit="return confirm('Save or publish this CEIT-UR-E4? Publishing is final.');"><input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
<section class="evaluation-card"><h2>Part 1 — Gate Check</h2><?php foreach(e4_gate_requirements() as$key=>$label):?><label style="display:block;margin:8px 0"><input type="checkbox" name="gate[<?=esc($key)?>]" value="1" <?=!empty($gate[$key])?'checked':''?>> <?=esc($label)?></label><?php endforeach;?><label>Venue <input type="text" name="venue" value="<?=esc($gate['venue']??'COLB 103')?>"></label><label>Actual start <input type="text" name="actual_start" value="<?=esc($gate['actual_start']??'')?>"></label><label>Actual end <input type="text" name="actual_end" value="<?=esc($gate['actual_end']??'')?>"></label></section>
<section class="evaluation-card"><h2>Part 3 — Final Score and Verdict</h2><label>Final Calculated Average Score <input type="number" name="final_score" min="0" max="100" step="0.01" value="<?=esc((string)($record['final_score']??$panel['calculated_score']??''))?>" required></label><label>Departure reason <textarea name="departure_reason"><?=esc($record['departure_reason']??'')?></textarea></label><label>Adopted authority <textarea name="departure_authority"><?=esc($record['departure_authority']??'')?></textarea></label><p><strong>Official score band:</strong> <?=esc($panel['calculated_score']!==null?e4_official_verdict($panel['calculated_score'])['label']:'Pending')?></p></section>
<section class="evaluation-card"><h2>Part 4 — Revisions, Comments and Recommendations</h2><label>Consolidated revisions (required / optional, item codes, and evaluator sources) <textarea name="revisions_items" rows="8"><?=esc($revisions['items']??'')?></textarea></label><label>Revision routing / verifier / deadline <textarea name="revision_routing" rows="5"><?=esc($revisions['routing']??'')?></textarea></label><label>Chairperson comments <textarea name="chairperson_comments" rows="4"><?=esc($record['chairperson_comments']??'')?></textarea></label></section>
<section class="evaluation-card"><h2>Hearing Evidence and Deliberation Record</h2><label>Pack version <input type="text" name="pack_version" value="<?=esc($hearing['pack_version']??'')?>"></label><label>Private session start <input type="text" name="private_start" value="<?=esc($hearing['private_start']??'')?>"></label><label>Private session end <input type="text" name="private_end" value="<?=esc($hearing['private_end']??'')?>"></label><label>Adviser withdrawal / return <input type="text" name="adviser_withdrawal_return" value="<?=esc($hearing['adviser_withdrawal_return']??'')?>"></label><label>Recorder / minutes reference <input type="text" name="recorder_minutes" value="<?=esc($hearing['recorder_minutes']??'')?>"></label><label>Essential outcome <select name="essential_outcome"><option value="">Select</option><?php foreach(['Met','Correction','Reassessment'] as$v):?><option <?=(($hearing['essential_outcome']??'') === $v)?'selected':''?> value="<?=esc($v)?>"><?=esc($v)?></option><?php endforeach;?></select></label><label>Basis <textarea name="basis"><?=esc($hearing['basis']??'')?></textarea></label><label>Selected claims, tests, calculations or evidence <textarea name="selected_evidence"><?=esc($hearing['selected_evidence']??'')?></textarea></label><label>Member-specific Q&amp;A / examination record reference <textarea name="member_qa_record"><?=esc($hearing['member_qa_record']??'')?></textarea></label></section>
<section class="evaluation-card"><h2>Part 5 — Signatures</h2><?php foreach([['proponent_1','Proponent 1'],['proponent_2','Proponent 2'],['adviser','Adviser'],['chairperson','Panel Chairperson'],['member_1','Panel Member 1'],['member_2','Panel Member 2']] as[$key,$label]):$formKey=$key==='adviser'?'adviser_signature':($key==='chairperson'?'chairperson_signature':($key==='member_1'?'member_1_signature':($key==='member_2'?'member_2_signature':$key)));$dateKey=$key.'_date';?><label><?=esc($label)?> name / typed acknowledgement <input type="text" name="<?=esc($formKey)?>" value="<?=esc($signatures[$key]??($key==='chairperson'?($_SESSION['user']['full_name']??''):''))?>"></label><label><?=esc($label)?> date <input type="date" name="<?=esc($dateKey)?>" value="<?=esc($signatures[$dateKey]??'')?>"></label><?php endforeach;?></section>
<section class="evaluation-card"><h2>Preview and Release</h2><?php if($record&&$record['status']==='published'):?><p><strong>Published:</strong> <?=esc($record['published_at'])?></p><a class="btn ghost" href="view_e4_pdf.php?project_id=<?=$projectId?>" target="_blank">View / Print Official CEIT-UR-E4 PDF</a><?php else:?><?php if($record):?><a class="btn ghost" href="view_e4_pdf.php?project_id=<?=$projectId?>" target="_blank">Preview saved CEIT-UR-E4 draft</a><?php endif;?> <button class="btn ghost" type="submit" name="action" value="draft">Save Draft</button> <button class="btn primary" type="submit" name="action" value="publish">Confirm and Publish CEIT-UR-E4</button><?php endif;?></section>
</form><?php endif;?></div></main></body></html>
