<?php
declare(strict_types=1);
require_once __DIR__.'/../php/student_auth.php';require_once __DIR__.'/../php/e4_student_request.php';require_once __DIR__.'/../php/e4_pdf_loader.php';
function test_dependencies(array &$events,?array $account,?array $record,bool $pdfFails=false): array {
 return [
  'account'=>static function($id)use(&$events,$account){$events[]='account';return $account;},
  'schema'=>static function($view)use(&$events){$events[]='schema';return 'complete';},
  'record'=>static function($student,$id,$view)use(&$events,$record){$events[]='record';return $record;},
  'gates'=>static function($id)use(&$events){$events[]='gates';return [['student_visible'=>1,'item_key'=>'shared','evidence'=>'SHARED','private_deliberation_record'=>'SECRET'],['student_visible'=>0,'item_key'=>'private','evidence'=>'SECRET']];},
  'revisions'=>static function($id)use(&$events){$events[]='revisions';return [['student_visible'=>1,'item_code'=>'R1','description'=>'VISIBLE','evaluator_name'=>'SECRET'],['student_visible'=>0,'description'=>'SECRET']];},
  'pdf'=>static function($record,$gates,$revisions)use(&$events,$pdfFails){$events[]='pdf';$data=json_encode([$record,$gates,$revisions]);if(str_contains($data,'SECRET'))throw new LogicException('Private PDF data leaked');if($pdfFails)e4_load_student_pdf_generator(__DIR__.'/nonexistent-autoloader.php',__DIR__.'/../php/ceit_ur_e4_pdf.php');return 'SYNTHETIC PDF';},
 ];
}
$student=['id'=>1,'role'=>'student','full_name'=>'Synthetic'];$approved=['id'=>1,'student_approved_at'=>'2026-01-01'];$released=['id'=>7,'owner_id'=>1,'release_status'=>'released','title'=>'Synthetic','student_hearing_record'=>'SHARED','private_deliberation_record'=>'SECRET','evaluator_name'=>'SECRET','signature_name'=>'SECRET','signature_title'=>'SECRET','score'=>'SECRET'];
foreach(['result','pdf'] as $view){
 $events=[];$r=e4_student_request(null,$view,7,test_dependencies($events,$approved,$released));if($r['status']!==302||$events!==[])throw new RuntimeException('Unauthenticated request not denied first.');
 $events=[];$r=e4_student_request($student,$view,7,test_dependencies($events,['id'=>1,'student_approved_at'=>null],$released));if($r['status']!==302||$events!==['account'])throw new RuntimeException('Unapproved request not denied first.');
 $events=[];$r=e4_student_request($student,$view,7,test_dependencies($events,['id'=>2,'student_approved_at'=>'2026-01-01'],$released));if($r['status']!==302||$events!==['account'])throw new RuntimeException('Mismatched account accepted.');
 foreach([['owner_id'=>2],['release_status'=>'draft']] as $changes){$events=[];$r=e4_student_request($student,$view,7,test_dependencies($events,$approved,array_replace($released,$changes)));$expected=$view==='pdf'?404:200;if($r['status']!==$expected||in_array('pdf',$events,true)||($view==='result'&&$r['record']!==null))throw new RuntimeException('Ownership or release check failed.');}
 $events=[];$r=e4_student_request($student,$view,7,test_dependencies($events,$approved,$released));if($r['status']!==200)throw new RuntimeException('Released owner rejected.');if($view==='result'&&str_contains(json_encode($r),'SECRET'))throw new RuntimeException('Private result data leaked.');if($view==='pdf'&&$r['body']!=='SYNTHETIC PDF')throw new RuntimeException('PDF output missing.');
}
$events=[];$r=e4_student_request($student,'pdf',7,test_dependencies($events,$approved,$released,true));if($r['status']!==503||$r['body']!=='E4 PDF is unavailable.'||$events!==['account','schema','record','gates','revisions','pdf'])throw new RuntimeException('Missing PDF dependency was not safely handled.');
$events=[];$r=e4_student_request($student,'pdf',9,test_dependencies($events,$approved,$released));if($r['status']!==404||in_array('pdf',$events,true))throw new RuntimeException('Mismatched PDF record accepted.');
echo "e4_student_request: ok (real request decisions, fake providers; no database)\n";
