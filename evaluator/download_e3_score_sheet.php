<?php
declare(strict_types=1);
// Keep converter and filesystem warnings out of PDF responses; errors remain in server logs.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/e3_criterion_comments.php';
require_once __DIR__ . '/../php/ceit_ur_e3_template.php';
require_once __DIR__ . '/../php/ceit_t07a_converter.php';
if(session_status()!==PHP_SESSION_ACTIVE)session_start();
if(empty($_SESSION['user'])||($_SESSION['user']['role']??'')!=='evaluator'){http_response_code(403);exit('Evaluator authentication is required.');}
$projectId=(int)($_GET['project_id']??0);$submissionId=(int)($_GET['final_submission_id']??0);$evaluatorId=(int)($_SESSION['user']['id']??0);
if($projectId<1||$submissionId<1||$evaluatorId<1){http_response_code(400);exit('A project and final submission are required.');}
$stmt=$pdo->prepare("SELECT p.*,e.*,adviser.full_name AS adviser_name,evaluator.full_name AS evaluator_name FROM e3_evaluations e INNER JOIN projects p ON p.id=e.project_id INNER JOIN student_submissions s ON s.id=e.final_submission_id AND s.project_id=e.project_id AND s.stage='final' INNER JOIN final_defense_evaluator_assignments a ON a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id INNER JOIN users evaluator ON evaluator.id=e.evaluator_id AND evaluator.role='evaluator' LEFT JOIN users adviser ON adviser.id=p.adviser_user_id AND adviser.role='adviser' WHERE e.project_id=? AND e.final_submission_id=? AND e.evaluator_id=? AND e.status='submitted' LIMIT 1");
$stmt->execute([$projectId,$submissionId,$evaluatorId]);$record=$stmt->fetch(PDO::FETCH_ASSOC);
if(!$record){http_response_code(404);exit('The requested submitted score sheet is not available to this evaluator.');}
$dir=sys_get_temp_dir().'/ceit-ur-e3-'.bin2hex(random_bytes(16));if(!mkdir($dir,0700)){http_response_code(503);exit('PDF generation is unavailable.');}
try{
    $comments=e3_criterion_comments_get($pdo,(int)$record['id'],$evaluatorId);
    $verdict=$pdo->prepare('SELECT verdict_label FROM e3_final_verdicts WHERE project_id = ? AND final_submission_id = ? AND published_at IS NOT NULL ORDER BY id DESC LIMIT 1');
    $verdict->execute([$projectId,$submissionId]);
    $publishedVerdict=$verdict->fetchColumn();
    if($publishedVerdict!==false)$record['published_official_verdict']=(string)$publishedVerdict;
    ceit_ur_e3_populate_docx(__DIR__.'/../resources/templates/ceit-ur-e3.docx',$dir.'/score-sheet.docx',$record,$comments);
    $converter='soffice';if(PHP_OS_FAMILY==='Windows'&&getenv('CEIT_SOFFICE_PATH')){$converter=(string)getenv('CEIT_SOFFICE_PATH');if(!is_file($converter))throw new RuntimeException('Configured LibreOffice executable is unavailable.');}
    $profilePath=str_replace('\\','/',$dir.'/profile');if(PHP_OS_FAMILY==='Windows')$profilePath='/'.$profilePath;
    $profileUri='file://'.str_replace(['%2F','%3A'],['/',':'],rawurlencode($profilePath));
    ceit_t07a_run_converter([$converter,'-env:UserInstallation='.$profileUri,'--headless','--convert-to','pdf','--outdir',$dir,$dir.'/score-sheet.docx'],$dir);
    $pdf=is_file($dir.'/score-sheet.pdf')?file_get_contents($dir.'/score-sheet.pdf'):false;if($pdf===false||!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Invalid PDF output.');
}catch(Throwable $e){error_log('[CEIT-UR-E3 PDF] '.$e->getMessage());http_response_code(503);$pdf=null;}
finally{$items=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($items as $item){if($item->isDir()&&!$item->isLink())rmdir($item->getPathname());else unlink($item->getPathname());}rmdir($dir);}
if($pdf===null)exit('Unable to generate the score sheet.');
header('Content-Type: application/pdf');header('Content-Disposition: '.(($_GET['download']??'')==='1'?'attachment':'inline').'; filename="CEIT-UR-E3-Individual-Score-Sheet-'.$projectId.'-'.$submissionId.'.pdf"');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');echo $pdf;
