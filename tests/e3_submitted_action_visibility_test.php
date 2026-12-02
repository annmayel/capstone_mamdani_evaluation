<?php
declare(strict_types=1);

// Render the actual action-panel template with synthetic submitted/draft data.
$source=file_get_contents(__DIR__.'/../evaluator/evaluate_e3.php');
$start=strpos($source,"<?php if(\$existing && \$existing['status']==='submitted'):?>");
if($start===false)throw new RuntimeException('Submitted action condition missing.');
if(!preg_match('~</div>\s*</div>\s*<\?php endif;\?>~', $source, $end, PREG_OFFSET_CAPTURE, $start))throw new RuntimeException('Submitted action block is incomplete.');
$template=substr($source,$start,$end[0][1]+strlen($end[0][0])-$start);
function esc($value): string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
$headerStart=strpos($source,'<header class="main-header e3-header proposal-page-header">');
$headerEnd=$headerStart===false?false:strpos($source,'</header>',$headerStart);
if($headerStart===false||$headerEnd===false)throw new RuntimeException('E3 header missing.');
$header=substr($source,$headerStart,$headerEnd+strlen('</header>')-$headerStart);
$renderHeader=static function(bool $submittedViewRequested)use($header):string{
    $isSummary=false;$finalSubmission=['id'=>456,'original_filename'=>'final.pdf'];
    ob_start();try{eval('?>'.$header);return (string)ob_get_contents();}finally{ob_end_clean();}
};
$submittedHeader=$renderHeader(true);
if(!str_contains($submittedHeader,'View Submitted Evaluation')||!str_contains($submittedHeader,'Review your submitted Final Hearing score sheet and feedback.')||str_contains($submittedHeader,'Open Final Paper PDF'))throw new RuntimeException('Submitted header is incorrect.');
if(!str_contains($renderHeader(false),'Open Final Paper PDF'))throw new RuntimeException('Regular evaluation must retain its final paper link.');
$projectId=123;$finalSubmission=['id'=>456];$submittedAt=null;
$render=static function($existing)use($template,$projectId,$finalSubmission,$submittedAt):string{
    ob_start();try{eval('?>'.$template);return (string)ob_get_contents();}finally{ob_end_clean();}
};
$html=$render(['status'=>'submitted']);
foreach(['Download Score Sheet (PDF)','Print Score Sheet','View Previously Submitted Score Sheet'] as $label)if(!str_contains($html,$label))throw new RuntimeException('Submitted action missing: '.$label);
if(substr_count($html,'project_id=123&amp;final_submission_id=456')!==3||substr_count($html,'download=1')!==1)throw new RuntimeException('PDF actions do not use the selected project and submission.');
foreach([null,['status'=>'draft']] as $evaluation)if(str_contains($render($evaluation),'download_e3_score_sheet.php'))throw new RuntimeException('Unsubmitted evaluation exposes a score sheet action.');
$statusStart=strpos($source,"<?php if(\$panelCompletion['assigned_count']>0):?>");
$statusEnd=$statusStart===false?false:strpos($source,'<section class="e3-panel-compact"',$statusStart);
if($statusStart===false||$statusEnd===false)throw new RuntimeException('Panel completion status block is missing.');
$statusTemplate=substr($source,$statusStart,$statusEnd-$statusStart);
$renderStatus=static function(array $panelCompletion)use($statusTemplate):string{
    ob_start();try{eval('?>'.$statusTemplate);return (string)ob_get_contents();}finally{ob_end_clean();}
};
$partialStatus=$renderStatus(['assigned_count'=>2,'submitted_count'=>1,'ready'=>false]);
if(!str_contains($partialStatus,'1 of 2 assigned evaluators')||str_contains($partialStatus,'Panel Evaluation Complete'))throw new RuntimeException('Incomplete evaluator submissions were reported as complete.');
$completeStatus=$renderStatus(['assigned_count'=>2,'submitted_count'=>2,'ready'=>true]);
if(!str_contains($completeStatus,'Panel Evaluation Complete'))throw new RuntimeException('Complete assigned panel submissions were not reported.');
if($renderStatus(['assigned_count'=>0,'submitted_count'=>0,'ready'=>false])!=='')throw new RuntimeException('An empty panel was reported as complete or in progress.');
if(str_contains($source,'e3-score-sheet-preview')||str_contains($source,'e3-score-sheet-frame')||str_contains($source,'<iframe'))throw new RuntimeException('Submitted evaluation must not embed a score sheet viewer.');
if(!str_contains($source,'Submitted Final Paper PDF')||!str_contains($source,'view_submission.php?id='))throw new RuntimeException('Final paper resource must remain available.');
echo "e3_submitted_action_visibility: ok\n";
