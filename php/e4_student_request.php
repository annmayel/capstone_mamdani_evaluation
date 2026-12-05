<?php
declare(strict_types=1);

/** Shared E4 request decisions. Data providers must query only the requested student and released records. */
function e4_student_request(?array $sessionUser,string $view,int $id,array $deps): array {
 if(!in_array($view,['result','pdf'],true))throw new InvalidArgumentException('Invalid E4 request.');
 if(!$sessionUser||($sessionUser['role']??null)!=='student'||(int)($sessionUser['id']??0)<1)return ['status'=>302,'location'=>'../index.php'];
 try{$account=($deps['account'])((int)$sessionUser['id']);}catch(Throwable $e){return ['status'=>503,'body'=>'Student service is unavailable.'];}
 if(!$account||(int)($account['id']??0)!==(int)$sessionUser['id'])return ['status'=>302,'location'=>'../index.php','clear_session'=>true];
 if(student_account_access_status($account)!=='approved')return ['status'=>302,'location'=>'../index.php?approval_required=1','clear_session'=>true];
 $sessionUser['student_approved_at']=$account['student_approved_at'];
 try{
  if(($deps['schema'])($view)!=='complete')return ['status'=>503,'body'=>'E4 service is unavailable.'];
  $record=($deps['record'])((int)$sessionUser['id'],$id,$view);
  if(!$record||(int)($record['owner_id']??0)!==(int)$sessionUser['id']||($record['release_status']??'')!=='released'||($view==='pdf'&&(int)($record['id']??0)!==$id))return $view==='pdf'?['status'=>404,'body'=>'Released E4 record not found.']:['status'=>200,'record'=>null,'gates'=>[],'revisions'=>[],'user'=>$sessionUser];
  $record=array_intersect_key($record,array_flip(['id','title','project_id','final_submission_id','original_filename','calculated_score','final_score','verdict_label','venue','actual_start_at','actual_end_at','student_hearing_record','released_at']));
  $record['hearing_record']=(string)($record['student_hearing_record']??'');
  $gates=[];foreach(($deps['gates'])((int)$record['id']) as $row)if((string)($row['student_visible']??'')==='1')$gates[]=array_intersect_key($row,array_flip(['item_key','is_confirmed','evidence','label']));
  $revisions=[];foreach(($deps['revisions'])((int)$record['id']) as $row)if((string)($row['student_visible']??'')==='1')$revisions[]=array_intersect_key($row,array_flip(['item_code','description','due_date','revision_type']));
  if($view==='result')return ['status'=>200,'record'=>$record,'gates'=>$gates,'revisions'=>$revisions,'user'=>$sessionUser];
  try{$body=($deps['pdf'])($record,$gates,$revisions);}catch(Throwable $e){return ['status'=>503,'body'=>'E4 PDF is unavailable.'];}
  return ['status'=>200,'body'=>$body,'record_id'=>(int)$record['id'],'user'=>$sessionUser];
 }catch(Throwable $e){return ['status'=>503,'body'=>'E4 service is unavailable.'];}
}
