<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/e3.php';
require_once __DIR__ . '/../php/e3_criterion_comments.php';
require_once __DIR__ . '/../php/fuzzy_engine.php';
require_once __DIR__ . '/../php/submissions.php';
require_once __DIR__ . '/../php/final_defense_assignments.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'evaluator') { header('Location: ../index.php'); exit; }
$projectId=(int)($_GET['project_id']??0);$requestedFinalSubmissionId=(int)($_GET['final_submission_id']??0);$evaluatorId=(int)$_SESSION['user']['id'];$submittedViewRequested=!empty($e3SubmittedView);
if($submittedViewRequested&&$_SERVER['REQUEST_METHOD']==='POST'){http_response_code(405);header('Allow: GET, HEAD');exit('Submitted evaluations are read-only.');}
$projectStmt=$pdo->prepare('SELECT * FROM projects WHERE id=? LIMIT 1');
$projectStmt->execute([$projectId]);$project=$projectStmt->fetch(PDO::FETCH_ASSOC);
if(!$project){header('Location: projects.php?evaluation_error=not_assigned');exit;}
$proposalSubmission=latest_stage_submission($pdo,$projectId,'proposal');
$finalSubmission=latest_stage_submission($pdo,$projectId,'final');
$finalPdf=$finalSubmission ? submission_pdf_path((string)($finalSubmission['stored_filename']??'')) : null;
if(!$finalSubmission||(int)($finalSubmission['project_id']??0)!==$projectId||($requestedFinalSubmissionId>0&&(int)$finalSubmission['id']!==$requestedFinalSubmissionId)||!in_array($finalSubmission['status'],['submitted','under_evaluation','accepted','revision_required'],true)||$finalPdf===null||!is_file($finalPdf)||!proposal_allows_final_submission($project,$proposalSubmission)){
 header('Location: evaluate_selection.php?project_id='.$projectId.'&evaluation_error=final_not_submitted');exit;
}
if(!final_defense_evaluator_is_assigned($pdo,$projectId,(int)$finalSubmission['id'],$evaluatorId)){
 header('Location: evaluate_selection.php?project_id='.$projectId.'&evaluation_error=final_not_assigned');exit;
}
if(!$submittedViewRequested&&$finalSubmission['status']==='submitted'){
 $pdo->prepare("UPDATE student_submissions SET status='under_evaluation' WHERE id=? AND status='submitted'")->execute([(int)$finalSubmission['id']]);
 $finalSubmission['status']='under_evaluation';
}
if(!$submittedViewRequested)$pdo->prepare('UPDATE final_defense_evaluator_assignments SET status=? WHERE project_id=? AND final_submission_id=? AND evaluator_id=? AND status=?')->execute(['in_evaluation',$projectId,(int)$finalSubmission['id'],$evaluatorId,'assigned']);
$criteria=e3_criteria();$errors=[];$success='';
$existingStmt=$pdo->prepare('SELECT * FROM e3_evaluations WHERE project_id=? AND evaluator_id=? AND final_submission_id=? ORDER BY id DESC LIMIT 1');$existingStmt->execute([$projectId,$evaluatorId,(int)$finalSubmission['id']]);$existing=$existingStmt->fetch(PDO::FETCH_ASSOC)?:null;
if($submittedViewRequested&&(!$existing||$existing['status']!=='submitted')){header('Location: evaluate_selection.php?project_id='.$projectId);exit;}
$panelCompletion=e3_final_defense_panel_completion($pdo,$projectId,(int)$finalSubmission['id']);$panelResult=$panelCompletion['consolidated'];
$panelRecommendation=$panelResult['calculated_score']===null?null:e3_stage_verdict_from_score((float)$panelResult['calculated_score']);
$panelScoreBandVerdict=$panelResult['calculated_score']===null?null:e3_verdict((float)$panelResult['calculated_score']);
$officialStmt=$pdo->prepare('SELECT * FROM e3_final_verdicts WHERE project_id=? AND final_submission_id=? AND published_at IS NOT NULL ORDER BY id DESC LIMIT 1');
$officialStmt->execute([$projectId,(int)$finalSubmission['id']]);$officialResult=$officialStmt->fetch(PDO::FETCH_ASSOC)?:null;
$evaluationLocked=($existing&&$existing['status']==='submitted')||$officialResult!==null;
$submittedAt=$existing&&$existing['status']==='submitted'&&!empty($existing['submitted_at'])?date('M j, Y g:i A',strtotime((string)$existing['submitted_at'])):null;
$form=$existing?:[];$commentValues=array_fill_keys(array_keys($criteria),'');
$legacyRevisions=(string)($existing['revisions']??'');
if($existing){try{$commentValues=array_replace($commentValues,e3_criterion_comments_get($pdo,(int)$existing['id'],$evaluatorId));}catch(Throwable $e){error_log('[E3 comments] '.$e->getMessage());http_response_code(503);exit('E3 criterion comments are unavailable.');}}
$isSummary=(isset($_GET['summary'])&&$_GET['summary']==='1')||($_POST['flow']??'')==='summary'||($_POST['flow']??'')==='submit';
if(isset($_GET['summary'])&&$_GET['summary']==='1'&&$_SERVER['REQUEST_METHOD']!=='POST'){
 $summaryComplete=$existing&&$existing['status']==='submitted';
 if(!$summaryComplete){$isSummary=false;}
}
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!csrf_check($_POST['csrf']??'')){$errors[]='Your session could not be verified. Refresh the page and try again.';}
  elseif($officialResult){$errors[]='The IT Chairperson has already confirmed the official verdict for this Final Paper.';}
  elseif($existing&&$existing['status']==='submitted'){$errors[]='This E3 evaluation has already been submitted and cannot be edited.';}
  elseif(($_POST['flow']??'summary')==='submit'&&!e3_evaluation_history_supports_e3($pdo)){$errors[]='The Final Hearing history schema is not ready. Apply sql/migrations/022_e3_evaluation_history_type.sql before submitting this evaluation.';}
 else{
  foreach($criteria as$code=>$criterion){$key=$criterion['key'];if(array_key_exists($key,$_POST))$form[$key]=(string)$_POST[$key];$commentKey='comment_'.$criterion['key'];$commentValues[$code]=(string)($_POST[$commentKey]??'');}
  $form['remarks']=trim((string)($_POST['remarks']??''));$action=(string)($_POST['action']??'');$isDraft=$action==='draft';$validation=e3_validate_scores($_POST,!$isDraft);
  if(($validation['errors'])){$errors=array_merge($errors,$validation['errors']);}
  $flow=(string)($_POST['flow']??'summary');
  if(!$errors&&$isDraft){
   $scores=$validation['scores'];$total=$validation['total'];
   $remarks=$form['remarks']!==''?$form['remarks']:null;
   try{$pdo->beginTransaction();$values=[];foreach($criteria as$criterion){$key=$criterion['key'];$values[]=$scores[$key]??null;}
    if($existing){e3_comment_authorize($pdo,(int)$existing['id'],$evaluatorId,true);$u=$pdo->prepare('UPDATE e3_evaluations SET fr1_1=?,fr1_2=?,fr1_3=?,fr1_4=?,arc2_1=?,arc2_2=?,arc2_3=?,dp3_1=?,dp3_2=?,pmd4_1=?,pmd4_2=?,pmd4_3=?,total_score=?,remarks=? WHERE id=? AND evaluator_id=? AND final_submission_id=? AND status=?');$u->execute(array_merge($values,[$total,$remarks,(int)$existing['id'],$evaluatorId,(int)$finalSubmission['id'],'draft']));$draftId=(int)$existing['id'];}
    else{$i=$pdo->prepare('INSERT INTO e3_evaluations(project_id,evaluator_id,final_submission_id,fr1_1,fr1_2,fr1_3,fr1_4,arc2_1,arc2_2,arc2_3,dp3_1,dp3_2,pmd4_1,pmd4_2,pmd4_3,total_score,remarks,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$i->execute(array_merge([$projectId,$evaluatorId,(int)$finalSubmission['id']],$values,[$total,$remarks,'draft']));$draftId=(int)$pdo->lastInsertId();}
    e3_criterion_comments_save($pdo,$draftId,$evaluatorId,$commentValues);
    $pdo->commit();$_SESSION['e3_flash']='E3 evaluation draft saved.';header('Location: evaluate_e3.php?project_id='.$projectId.'&final_submission_id='.(int)$finalSubmission['id']);exit;
   }catch(Throwable$e){if($pdo->inTransaction())$pdo->rollBack();log_workflow_database_error('e3_evaluation_draft','save_evaluator_draft',$e);$errors[]='The E3 evaluation draft could not be saved.';}
  }
   if(!$errors&&$flow==='submit'){
    $scores=$validation['scores'];$total=$validation['total'];
    $remarks=$form['remarks']!==''?$form['remarks']:null;
    try{
     $verdictForHistory=e3_stage_verdict_from_score($total);
     e3_submit_evaluation($pdo,$projectId,$evaluatorId,(int)$finalSubmission['id'],$scores,$total,$remarks,$verdictForHistory['label'],$commentValues);
     $_SESSION['e3_flash']='E3 evaluation submitted. Total: '.number_format($total,2).'/100.';header('Location: view_e3_evaluation.php?project_id='.$projectId.'&final_submission_id='.(int)$finalSubmission['id']);exit;
    }catch(LogicException $e){$errors[]=$e->getMessage();}catch(Throwable$e){log_workflow_database_error('e3_evaluation_submit','save_evaluator_scores_and_comments',$e);$errors[]='The E3 evaluation could not be saved.';}
  }
 }
}
if(isset($_SESSION['e3_flash'])){$success=$_SESSION['e3_flash'];unset($_SESSION['e3_flash']);}
if($errors && ($_POST['flow']??'')==='summary'){$isSummary=false;}
$fieldValue=function($key)use($form,$existing){return array_key_exists($key,$form)&&$form[$key]!==null?(string)$form[$key]:'';};
$name=trim((string)($_SESSION['user']['full_name']??'Evaluator'));$email=trim((string)($_SESSION['user']['email']??''));
$categoryTotals=['I. Functionality and Results'=>50,'II. Academic Rigour and Conclusion'=>20,'III. Defence and Presentation'=>10,'IV. Printed Manuscript and Documentation Quality'=>20];
$categoryScores=[];$rawTotal=0;
foreach($criteria as$criterion){$value=(float)($fieldValue($criterion['key'])!==''?$fieldValue($criterion['key']):0);$rawTotal+=is_finite($value)?$value:0;$cat=$criterion['category'];$categoryScores[$cat]=($categoryScores[$cat]??0)+$value;}
try{$trace=build_fuzzy_trace($rawTotal,$rawTotal);}catch(Throwable$e){$trace=null;}
$currentInput=[];
foreach($criteria as$criterion){$currentInput[$criterion['key']]=$fieldValue($criterion['key']);}
$currentValidation=e3_validate_scores($currentInput);
$verdict=!$currentValidation['errors']?e3_stage_verdict_from_score($rawTotal):null;
$scoreBandVerdict=!$currentValidation['errors']?e3_verdict($rawTotal):null;
// The published Chairperson score and official verdict are separate from the evaluator's score band.
$officialScoreBand=null;
if($officialResult!==null && isset($officialResult['final_score']) && is_numeric($officialResult['final_score'])){
 $officialScore=(float)$officialResult['final_score'];
 if(is_finite($officialScore)&&$officialScore>=0&&$officialScore<=100)$officialScoreBand=e3_verdict($officialScore);
}
$classificationDescriptions=[
 'No required correction. File E5 marked NIL; complete the remaining documentary and clearance requirements before submission.',
 'Successful research or project. Comply with cited minor revisions, including typographical, formatting, or minimal documentation adjustments.',
 'Significant correction to objectives, testing, data analysis, or prototype before documents are routed. Certified on CEIT-UR-E5.',
 'Renewed oral or technical assessment required. Correct verified project or evidence defects and repeat the hearing.',
 'Required academic criteria not met. Apply review, second-defense, and course rules before re-enrollment or a new topic.',
];
$classificationBands=array_map('e3_verdict',[95.0,80.0,60.0,50.0,0.0]);
$verdictState=$verdict===null?'pending':(str_starts_with($verdict['label'],'Passed')?'passed':'failed');
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>CEIT-UR-E3 Final Hearing Evaluation</title><link rel="stylesheet" href="../assets/style.css?v=20261202-csucc"><link rel="stylesheet" href="evaluator-content.css?v=20261202"><link rel="stylesheet" href="evaluator-typography.css?v=20261202"><link rel="stylesheet" href="evaluate_selection.css?v=20261124"><link rel="stylesheet" href="evaluator-e3.css?v=20261124"><link rel="stylesheet" href="evaluator-proposal.css?v=20261203-score-validation"><link rel="stylesheet" href="evaluator-e3-workspace.css?v=5-verdict-bands"></head>
<body class="evaluator-content-page"><div class="dashboard-layout evaluator-layout">
<?php $sidebarActive = 'projects'; $sidebarName = $name; $sidebarEmail = $email; require __DIR__ . '/sidebar.php'; ?>
<button class="sidebar-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>
<main class="main-content e3-main proposal-evaluation-main e3-workspace"><div class="evaluator-topbar"><button class="mobile-menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="evaluator-sidebar" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><div class="evaluator-topbar-end"><div class="account-avatar"><?=esc(strtoupper(substr($name,0,1)))?></div><span><?=esc($name)?></span></div></div>
<a class="selection-back" href="<?=$isSummary?'evaluate_selection.php?project_id='.$projectId:'projects.php'?>">← <?=$isSummary?'Back to Evaluation Type':'Back to Assigned Projects'?></a>
<nav class="e3-breadcrumb" aria-label="Breadcrumb"><a href="projects.php">Evaluation Workspace</a><span aria-hidden="true">›</span><span aria-current="page">Final Hearing Evaluation</span></nav>
<header class="main-header e3-header proposal-page-header"><div class="main-header-text"><span class="page-eyebrow">Final hearing · CEIT-UR-E3</span><h1><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 5h18M5 5v11h14V5M8 21l4-5 4 5M8 11l2-2 2 2 2-3 2 3"/></svg><?=$submittedViewRequested?'View Submitted Evaluation':($isSummary?'Evaluation Summary':'Final Hearing Evaluation')?></h1><p><?php if($submittedViewRequested):?>Review your submitted Final Hearing score sheet and feedback.<?php else:?>PART 1: GRADING RUBRIC — 100 POINTS · <?=esc($finalSubmission['original_filename'])?><?php endif;?></p><?php if(!$submittedViewRequested):?><a class="e3-btn secondary" href="view_submission.php?id=<?=esc($finalSubmission['id'])?>&amp;stage=final" target="_blank" rel="noopener">Open Final Paper PDF</a><?php endif;?></div></header>
<?php if($success):?><div class="e3-alert success" role="status"><?=esc($success)?></div><?php endif;if($errors):?><div class="e3-alert error" role="alert"><strong>Please review:</strong><ul><?php foreach(array_unique($errors)as$error):?><li><?=esc($error)?></li><?php endforeach;?></ul></div><?php endif;?>
<?php if($legacyRevisions!==''):?><div class="e3-alert" role="status"><strong>Legacy feedback - review required</strong><p style="white-space:pre-wrap"><?=esc($legacyRevisions)?></p></div><?php endif;?>
<?php if($existing && $existing['status']==='submitted'):?>
<div class="proposal-submitted-note" role="status"><strong>Evaluation Submitted</strong><?php if($submittedAt):?> · <?=esc($submittedAt)?><?php endif;?><br>Your submitted scores, verdict information, criterion comments, and recommendations are available below in read-only form.
<div class="proposal-score-sheet-actions" role="group" aria-label="Individual final hearing score sheet actions">
 <a class="proposal-score-sheet-button is-primary" href="download_e3_score_sheet.php?project_id=<?=esc($projectId)?>&amp;final_submission_id=<?=esc($finalSubmission['id'])?>&amp;download=1"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 17v3h16v-3"/></svg><span>Download Score Sheet (PDF)</span></a>
 <a class="proposal-score-sheet-button" href="download_e3_score_sheet.php?project_id=<?=esc($projectId)?>&amp;final_submission_id=<?=esc($finalSubmission['id'])?>" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6zM18 12h.01"/></svg><span>Print Score Sheet</span></a>
 <a class="proposal-score-sheet-button" href="download_e3_score_sheet.php?project_id=<?=esc($projectId)?>&amp;final_submission_id=<?=esc($finalSubmission['id'])?>" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h8l4 4v14H6zM14 3v5h5M9 12h6M9 16h6"/></svg><span>View Previously Submitted Score Sheet</span></a>
</div>
</div>
<?php endif;?>
<?php if($panelCompletion['assigned_count']>0):?>
<div class="proposal-submitted-note" role="status"><strong><?=$panelCompletion['ready']?'Panel Evaluation Complete':'Pending Panel Evaluation'?></strong><br><?php if($panelCompletion['ready']):?>Every assigned evaluator has submitted a complete Final Hearing evaluation.<?php else:?><?=esc((string)$panelCompletion['submitted_count'])?> of <?=esc((string)$panelCompletion['assigned_count'])?> assigned evaluators have submitted complete Final Hearing evaluations.<?php endif;?></div>
<?php endif;?>
<section class="e3-panel-compact" aria-label="Panel evaluation result"><h2>Panel evaluation result</h2><dl>
<div><dt>Panel evaluations submitted</dt><dd><?=esc($panelCompletion['submitted_count'])?> / <?=esc($panelCompletion['assigned_count'])?></dd></div>
<div><dt>Panel score</dt><dd><?=$panelResult['calculated_score']===null?'Pending':number_format((float)$panelResult['calculated_score'],2).' / 100'?></dd></div>
<div><dt>Panel CEIT-UR-E3 score band</dt><dd><?php if($panelScoreBandVerdict):?><?=esc($panelScoreBandVerdict['label'])?> (<?=esc($panelScoreBandVerdict['range'])?>)<?=$panelCompletion['ready']?'':' · Provisional'?><?php else:?>Pending evaluator submissions<?php endif;?></dd></div>
<div><dt>Mamdani recommendation</dt><dd><?=esc($panelRecommendation['label']??'Pending evaluator submissions')?></dd></div>
<div><dt>Mamdani fuzzy output</dt><dd><?=$panelRecommendation?number_format((float)$panelRecommendation['fuzzy']['defuzz'],2).' / 100':'Pending'?></dd></div>
<div><dt>IT Chairperson official verdict</dt><dd><?=esc($officialResult['verdict_label']??'Pending confirmation')?></dd></div>
<?php if($officialResult&&!empty($officialResult['revisions'])):?><div><dt>Chairperson required revisions</dt><dd><?=nl2br(esc($officialResult['revisions']))?></dd></div><?php endif;?>
</dl></section>
<?php if(!$isSummary):?>
<section class="proposal-project-card e3-project-compact" aria-label="Capstone information"><span class="proposal-project-mark" aria-hidden="true">01</span><div><h2><?=esc($project['title'])?></h2><dl class="proposal-project-meta"><div><dt>Program</dt><dd><?=esc($project['academic_year']?('BS Information Technology · '.$project['academic_year']):'BS Information Technology')?></dd></div><div><dt>Date and Time</dt><dd><?php if(!empty($project['defense_time'])): ?><?=esc(date('M j, Y',strtotime($project['defense_date'])) . ' · ' . $project['defense_time'])?><?php elseif(!empty($project['defense_date'])): ?><?=esc(date('M j, Y',strtotime($project['defense_date'])))?><?php else: ?>Not set<?php endif; ?></dd></div><div><dt>Proponents</dt><dd><?=esc(!empty($project['members'])?$project['members']:($project['group_name']?:'Not set'))?></dd></div><div><dt>Adviser</dt><dd><?=esc($project['adviser']?:'Not assigned')?></dd></div><div><dt>Panel Member Evaluating</dt><dd><?=esc($name)?></dd></div></dl></div></section>
<section class="proposal-submission-package" aria-label="Final hearing submission package">
 <div class="proposal-package-heading"><span>Submission package</span><span class="proposal-package-status"><?=esc(ucfirst(str_replace('_',' ',$finalSubmission['status'])))?></span></div>
 <article class="proposal-package-item"><span class="proposal-package-icon">PDF</span><div><h3>Submitted Final Paper PDF</h3><p><?=esc($finalSubmission['original_filename'])?><?php if(isset($finalSubmission['file_size'])):?> · <?=number_format((int)$finalSubmission['file_size'])?> bytes<?php endif;?></p><a class="btn ghost" href="view_submission.php?id=<?=esc($finalSubmission['id'])?>&amp;stage=final" target="_blank" rel="noopener">View PDF</a></div></article>
 <article class="proposal-package-item"><span class="proposal-package-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M10 13a5 5 0 0 0 7 .5l3-3a5 5 0 0 0-7-7l-2 2M14 11a5 5 0 0 0-7-.5l-3 3a5 5 0 0 0 7 7l2-2"/></svg></span><div><h3>Project Resources</h3><div class="proposal-resource-links"><?php $hasResources=false;foreach(['google_drive_url'=>'Google Drive','github_url'=>'GitHub','other_project_url'=>'Other project resource'] as $field=>$label):if(!empty($project[$field])):$hasResources=true;?><a href="<?=esc($project[$field])?>" target="_blank" rel="noopener noreferrer"><?=esc($label)?>: <?=esc($project[$field])?></a><?php endif;endforeach;if(!$hasResources):?><span class="proposal-no-resource">No project links were supplied.</span><?php endif;?></div></div></article>
</section>
<form method="post" class="rubric-form proposal-scoring-form"><input type="hidden" name="csrf" value="<?=esc(csrf_token())?>"><input type="hidden" name="flow" value="summary">
 <div class="proposal-scoring-grid">
  <section class="proposal-rubric-card" aria-labelledby="e3-rubric-title">
   <div class="proposal-section-heading"><span class="proposal-icon-circle" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4h16v16H4zM8 8h8M8 12h8M8 16h5"/></svg></span><h2 id="e3-rubric-title">Official CEIT-UR-E3 scoring rubric</h2></div>
   <?php $groups=[];foreach($criteria as $code=>$criterion){$groups[$criterion['category']][$code]=$criterion;}foreach($groups as $category=>$group):$groupMaximum=array_sum(array_column($group,'maximum'));?>
   <details class="proposal-rubric-group" open><summary class="proposal-rubric-group-heading"><h3><?=esc($category)?> (<?=esc($groupMaximum)?> pts.)</h3></summary>
    <div class="proposal-rubric-head"><span>Criteria</span><span>Description</span><span>Score</span><span>Max Points</span><span>Comments / Suggestions</span></div>
    <?php foreach($group as $code=>$criterion):?>
    <div class="proposal-criterion-row">
     <div class="proposal-criterion-name"><strong><?=esc($code)?> · <?=esc($criterion['label'])?></strong></div>
     <p class="proposal-criterion-description"><?=esc($criterion['description'])?></p>
     <label class="proposal-score-input"><span class="proposal-mobile-label">Score</span><input type="number" name="<?=esc($criterion['key'])?>" min="0" max="<?=esc($criterion['maximum'])?>" step="0.01" value="<?=esc($fieldValue($criterion['key']))?>" <?=$evaluationLocked?'disabled':'required'?> aria-label="<?=esc($criterion['label'])?> score" aria-describedby="e3-score-error-<?=esc($criterion['key'])?>"><span class="proposal-score-error" id="e3-score-error-<?=esc($criterion['key'])?>" aria-live="polite"></span></label>
     <span class="proposal-maximum"><span class="proposal-mobile-label">Max</span>/ <?=esc($criterion['maximum'])?></span>
     <label class="proposal-criterion-comment"><span class="proposal-mobile-label">Comments / Suggestions</span><textarea name="comment_<?=esc($criterion['key'])?>" aria-label="<?=esc($criterion['label'])?> comment" rows="2" placeholder="Add criterion comment" <?=$evaluationLocked?'disabled':''?>><?=esc($commentValues[$code])?></textarea></label>
    </div><?php endforeach;?>
    <div class="proposal-rubric-subtotal"><span>Subtotal</span><span><b data-e3-subtotal><?=number_format($categoryScores[$category]??0,2)?></b> / <?=esc($groupMaximum)?></span></div>
   </details><?php endforeach;?>
   <div class="proposal-total-strip"><strong>Total Score</strong><span><b id="e3-total"><?=number_format($rawTotal,2)?></b> / 100</span></div>
  </section>
  <aside class="proposal-summary-column">
   <section class="proposal-summary-card"><div class="proposal-section-heading"><span class="proposal-icon-circle" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 19V9M10 19V5M16 19v-7M22 19H2"/></svg></span><h2>Evaluation Result · Mamdani Fuzzy Logic</h2></div>
    <div class="proposal-summary-content"><div class="proposal-score-ring" id="e3-score-ring" style="--score-progress: <?=max(0,min(100,$rawTotal))?>%"><strong id="e3-ring-score"><?=number_format($rawTotal,2)?></strong><span>Raw rubric score</span></div><div class="proposal-recommendation e3-recommendation is-<?=$verdictState?>" id="e3-recommendation"><span>Mamdani recommendation</span><strong data-e3-calculated><?=esc($verdict['label']??'Complete all criteria')?></strong><p data-e3-calculated><?=esc($verdict['description']??'Score every criterion to calculate the recommendation.')?></p><dl class="proposal-fuzzy-details"><div><dt>Evaluator raw rubric score</dt><dd id="e3-raw-score"><?=number_format($rawTotal,2)?> / 100</dd></div><div><dt>Fuzzy linguistic rating</dt><dd data-e3-calculated><?=esc($verdict['fuzzy']['rating']??'Pending')?></dd></div><div><dt>Defuzzified output</dt><dd data-e3-calculated><?=isset($verdict['fuzzy']['defuzz'])?number_format((float)$verdict['fuzzy']['defuzz'],2).' / 100':'Pending'?></dd></div></dl></div></div>
   </section>
   <section class="proposal-verdict-card"><div class="proposal-section-heading"><span class="proposal-icon-circle" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2-5.6-3-5.6 3 1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg></span><h2>Verdict Classification</h2></div><p class="proposal-verdict-guidance">The Mamdani recommendation, CEIT-UR-E3 score band, and IT Chairperson official verdict are separate results.</p><div class="proposal-verdict-option e3-verdict-state is-<?=$verdictState?>" id="e3-verdict-state"><span class="proposal-verdict-mark" aria-hidden="true"><svg class="e3-icon-passed" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></svg><svg class="e3-icon-failed" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg><svg class="e3-icon-pending" viewBox="0 0 24 24"><path d="M12 7v5l3 2M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Z"/></svg></span><strong data-e3-calculated><?=esc($verdict['label']??'Pending Mamdani recommendation')?></strong></div><p class="proposal-verdict-guidance e3-score-band-verdict"><strong>CEIT-UR-E3 score band:</strong> <span data-e3-calculated><?=esc($scoreBandVerdict?$scoreBandVerdict['label'].' ('.$scoreBandVerdict['range'].')':'Complete all criteria to calculate the score band.')?></span><br><span data-e3-calculated><?php if($scoreBandVerdict):?><?=esc($scoreBandVerdict['description'].' Required action: '.$scoreBandVerdict['action'])?><?php else:?>Score every criterion to display its description and required action.<?php endif;?></span></p><div class="e3-classification-list" aria-label="Official CEIT-UR-E3 score classifications"><?php foreach($classificationBands as $index=>$classification):$isOfficialBand=$officialScoreBand!==null&&$officialScoreBand['label']===$classification['label'];?><div class="proposal-verdict-option e3-classification-option <?=$isOfficialBand?'is-recommended':''?>" <?=$isOfficialBand?'aria-current="true"':''?>><span class="proposal-verdict-mark" aria-hidden="true"><?=$isOfficialBand?'&#10003;':esc((string)($index+1))?></span><span><strong><?=esc($classification['label'])?></strong><small><?=esc($classification['range'])?> points</small><small><?=esc($classificationDescriptions[$index])?></small><?php if($isOfficialBand):?><small class="e3-confirmed-band">Band for Chairperson-confirmed score</small><?php endif;?></span></div><?php endforeach;?></div><p class="proposal-verdict-guidance"><?=$officialResult===null?'Pending Confirmation: no official verdict has been published.':($officialScoreBand===null?'The published verdict has no valid confirmed score available for classification.':'The highlighted band is based on the Chairperson-confirmed score; the official verdict is shown separately.')?></p><p class="proposal-verdict-guidance e3-official-verdict <?=$officialResult===null?'is-pending':(str_starts_with((string)$officialResult['verdict_label'],'Passed')?'is-passed':'is-failed')?>">IT Chairperson official verdict: <?=esc($officialResult['verdict_label']??'Pending confirmation')?></p></section>
  </aside>
 </div>
 <section class="proposal-comments-card"><label for="e3-remarks">Revisions, comments and recommendations</label><textarea id="e3-remarks" name="remarks" rows="5" <?=$evaluationLocked?'disabled':''?>><?=esc($fieldValue('remarks'))?></textarea><div class="proposal-comments-footer"><span>Review the entered scores before submitting.</span><div class="proposal-form-actions"><a class="e3-btn secondary" href="evaluate_selection.php?project_id=<?=$projectId?>">Cancel</a><?php if(!$evaluationLocked):?><button class="e3-btn secondary" type="submit" name="action" value="draft">Save Draft</button><button class="e3-btn primary" type="submit">Review Summary</button><?php else:?><strong class="e3-locked-message">Evaluation is locked</strong><?php endif;?></div></div></section>
</form>
<?php else:?>
<section class="summary-layout"><div class="summary-breakdown"><h2>Score Breakdown</h2><?php foreach($categoryTotals as$cat=>$max):?><div class="breakdown-row"><div><span><?=esc($cat)?></span><small>Max <?= $max ?> points</small></div><strong><?=number_format($categoryScores[$cat]??0,2)?> <small>/ <?= $max ?></small></strong></div><div class="breakdown-track"><i style="width:<?= $max?min(100,(($categoryScores[$cat]??0)/$max)*100):0?>%"></i></div><?php endforeach;?><div class="raw-score-card"><span>Total Raw Score</span><strong><?=number_format($rawTotal,2)?> <small>/ 100</small></strong></div></div>
<aside class="mamdani-card"><span class="summary-label">Mamdani Result</span><strong><?=esc($trace?$trace['defuzz']:($verdict?$rawTotal:'0.00'))?><small>/100</small></strong><p><?=esc($trace?$trace['rating']:($verdict?$verdict['label']:''))?></p></aside></section>
<section class="final-verdict <?=$verdict&&str_starts_with($verdict['label'],'PASSED')?'passing':''?>"><span>Mamdani Recommendation</span><strong><?=esc($verdict?$verdict['label']:'Pending')?></strong><p><?=esc($verdict?$verdict['description']:'Complete the rubric to generate a recommendation.')?></p></section>
<section class="final-verdict <?=$scoreBandVerdict&&str_starts_with($scoreBandVerdict['label'],'PASSED')?'passing':''?>"><span>CEIT-UR-E3 Score-Band Verdict</span><strong><?=esc($scoreBandVerdict?$scoreBandVerdict['label'].' ('.$scoreBandVerdict['range'].')':'Pending complete scores')?></strong><p><?php if($scoreBandVerdict):?><?=esc($scoreBandVerdict['description'])?> Required action: <?=esc($scoreBandVerdict['action'])?><?php else:?>Complete every rubric criterion to calculate the score-band description and required action.<?php endif;?></p></section>
<section class="revision-summary"><h2>Revisions / Comments by Criterion</h2><?php $hasComment=false;foreach($criteria as$code=>$criterion):if($commentValues[$code]!==''){$hasComment=true;}endforeach; if(!$hasComment):?><p class="muted-comment">No individual criterion comments were added.</p><?php else:foreach($criteria as$code=>$criterion):if($commentValues[$code]!==''):?><article><span><?=esc($code)?></span><div><h3><?=esc($criterion['label'])?></h3><p style="white-space:pre-wrap"><?=esc($commentValues[$code])?></p></div></article><?php endif;endforeach;endif;?></section>
<form method="post" class="summary-submit"><input type="hidden" name="csrf" value="<?=esc(csrf_token())?>"><input type="hidden" name="flow" value="submit">
<?php foreach($criteria as$code=>$criterion):?><input type="hidden" name="<?=esc($criterion['key'])?>" value="<?=esc($fieldValue($criterion['key']))?>"><input type="hidden" name="comment_<?=esc($criterion['key'])?>" value="<?=esc($commentValues[$code])?>"><?php endforeach;?> <input type="hidden" name="remarks" value="<?=esc($fieldValue('remarks'))?>"><div class="e3-actions"><a class="e3-btn secondary" href="evaluate_e3.php?project_id=<?=$projectId?>">Back</a><?php if(!$evaluationLocked):?><button class="e3-btn primary" type="submit">Submit Evaluation</button><?php else:?><strong class="e3-locked-message">Evaluation is locked</strong><?php endif;?></div></form>
<?php endif;?>
</main></div>
<script src="evaluator-content.js?v=20261124" defer></script>
<script>(()=>{const form=document.querySelector('.rubric-form');if(!form)return;
// Drafts may omit scores; review and submission require every criterion.
form.noValidate=true;
const inputs=Array.from(form.querySelectorAll('.proposal-score-input input'));
const scoreError=(input,requireComplete)=>{
 const raw=input.value.trim();
 if(input.validity.badInput)return 'Enter a valid score.';
 if(raw==='')return requireComplete?'Score is required to submit.':'';
 const value=Number(raw);
 if(!Number.isFinite(value))return 'Enter a valid score.';
 if(value<0)return 'Score must be at least 0.';
 if(value>Number(input.max))return 'Score must not exceed '+input.max+'.';
 if(!/^\d+(?:\.\d{1,2})?$/.test(raw))return 'Enter a non-negative number with up to two decimal places.';
 return '';
};
const showScoreError=(input,requireComplete)=>{
 const message=scoreError(input,requireComplete);
 document.getElementById(input.getAttribute('aria-describedby')).textContent=message;
 if(message)input.setAttribute('aria-invalid','true');else input.removeAttribute('aria-invalid');
 return !message;
};
inputs.forEach(input=>{if(!input.disabled){input.addEventListener('input',()=>showScoreError(input,true));input.addEventListener('change',()=>showScoreError(input,true));}});
form.addEventListener('submit',event=>{
 const requireComplete=!event.submitter||event.submitter.value!=='draft';
 const invalid=inputs.filter(input=>!input.disabled&&!showScoreError(input,requireComplete));
 if(invalid.length){event.preventDefault();const group=invalid[0].closest('details');if(group)group.open=true;invalid[0].focus();}
});
const update=event=>{let total=0;form.querySelectorAll('.proposal-rubric-group').forEach(group=>{let subtotal=0;group.querySelectorAll('input[type=number]').forEach(input=>{const value=parseFloat(input.value);if(Number.isFinite(value))subtotal+=value});group.querySelector('[data-e3-subtotal]').textContent=subtotal.toFixed(2);total+=subtotal});document.getElementById('e3-total').textContent=total.toFixed(2);document.getElementById('e3-ring-score').textContent=total.toFixed(2);const max=Array.from(form.querySelectorAll('input[type=number]')).reduce((sum,input)=>sum+Number(input.max||0),0);document.getElementById('e3-score-ring').style.setProperty('--score-progress',(max?Math.max(0,Math.min(100,total/max*100)):0)+'%');document.getElementById('e3-raw-score').textContent=total.toFixed(2)+' / 100';if(event&&event.target.matches('input[type=number]')){form.querySelectorAll('[data-e3-calculated]').forEach(el=>{el.textContent='Review summary to recalculate'});const state=document.getElementById('e3-verdict-state');state.classList.remove('is-passed','is-failed');state.classList.add('is-pending');const recommendation=document.getElementById('e3-recommendation');recommendation.classList.remove('is-passed','is-failed');recommendation.classList.add('is-pending')}};form.addEventListener('input',update);update()})();</script></body></html>
