<?php
declare(strict_types=1);

// Render the actual action-panel template with synthetic submitted/draft data.
$source=file_get_contents(__DIR__.'/../evaluator/evaluate_e3.php');
$start=strpos($source,"<?php if(\$existing && \$existing['status']==='submitted'):?>");
if($start===false)throw new RuntimeException('Submitted action condition missing.');
if(!preg_match('~</div>\s*</div>\s*<\?php endif;\?>~', $source, $end, PREG_OFFSET_CAPTURE, $start))throw new RuntimeException('Submitted action block is incomplete.');
$template=substr($source,$start,$end[0][1]+strlen($end[0][0])-$start);
function esc($value): string{return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
$projectId=123;$finalSubmission=['id'=>456];$submittedAt=null;
$render=static function($existing)use($template,$projectId,$finalSubmission,$submittedAt):string{
    ob_start();try{eval('?>'.$template);return (string)ob_get_contents();}finally{ob_end_clean();}
};
$html=$render(['status'=>'submitted']);
foreach(['Download Score Sheet (PDF)','Print Score Sheet','View Previously Submitted Score Sheet'] as $label)if(!str_contains($html,$label))throw new RuntimeException('Submitted action missing: '.$label);
if(substr_count($html,'project_id=123&amp;final_submission_id=456')!==3||substr_count($html,'download=1')!==1)throw new RuntimeException('PDF actions do not use the selected project and submission.');
foreach([null,['status'=>'draft']] as $evaluation)if(str_contains($render($evaluation),'download_e3_score_sheet.php'))throw new RuntimeException('Unsubmitted evaluation exposes a score sheet action.');
echo "e3_submitted_action_visibility: ok\n";
