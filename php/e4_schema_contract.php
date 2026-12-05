<?php
declare(strict_types=1);

/** Migration-derived columns. Tuple: normalized COLUMN_TYPE, nullability, default, EXTRA. */
function e4_column_contract(): array {
 $i=['int','NO',null,''];$u=['int unsigned','NO',null,''];$auto=['int unsigned','NO',null,'auto_increment'];$text=['text','YES',null,''];$date=['datetime','YES',null,''];
 $v=static fn(int $n,bool $nullable=false):array=>["varchar($n)",$nullable?'YES':'NO',null,''];
 $timestamp=['datetime','NO','current_timestamp',''];$updated=['datetime','NO','current_timestamp','on update current_timestamp'];
 $out=[
 'users'=>['id'=>$i,'full_name'=>$v(200),'role'=>["enum('dean','evaluator','student','adviser')",'NO',null,''],'student_approved_at'=>$date],
 'projects'=>['id'=>$i,'title'=>$v(255),'student_id'=>['int','YES',null,'']],
 'student_submissions'=>['id'=>$i,'project_id'=>['int','YES',null,''],'original_filename'=>$v(255),'stage'=>["enum('proposal','final')",'NO','proposal','']],
 'final_defense_evaluator_assignments'=>['id'=>$auto,'project_id'=>$i,'final_submission_id'=>$i,'evaluator_id'=>$i],
 'e3_evaluations'=>['id'=>$auto,'project_id'=>$i,'final_submission_id'=>['int','YES',null,''],'evaluator_id'=>$i,'status'=>["enum('draft','submitted')",'NO','submitted',''],'total_score'=>['decimal(6,2)','NO',null,''],'submitted_at'=>$date],
 'e4_consolidated_verdicts'=>['id'=>$auto,'project_id'=>$i,'final_submission_id'=>$i,'chairperson_id'=>$i,'calculated_score'=>['decimal(6,2)','NO',null,''],'final_score'=>['decimal(6,2)','NO',null,''],'verdict_label'=>$v(100),'has_departure'=>['tinyint(1)','NO','0',''],'venue'=>$v(255,true),'actual_start_at'=>$date,'actual_end_at'=>$date,'hearing_record'=>$text,'student_hearing_record'=>$text,'private_deliberation_record'=>$text,'signature_name'=>$v(200,true),'signature_title'=>$v(200,true),'status'=>["enum('draft','released')",'NO','draft',''],'released_at'=>$date,'created_at'=>$timestamp,'updated_at'=>$updated],
 'e4_gate_checks'=>['id'=>$auto,'e4_verdict_id'=>$u,'item_key'=>$v(32),'is_confirmed'=>['tinyint(1)','NO','0',''],'evidence'=>$text,'student_evidence'=>$text,'student_visible'=>['tinyint(1)','NO','0',''],'created_at'=>$timestamp,'updated_at'=>$updated],
 'e4_panel_score_snapshots'=>['id'=>$auto,'e4_verdict_id'=>$u,'e3_evaluation_id'=>$u,'evaluator_id'=>$i,'evaluator_name'=>$v(200),'panel_role'=>$v(64),'score'=>['decimal(6,2)','NO',null,''],'verdict_label'=>$v(100),'submitted_at'=>$date,'created_at'=>$timestamp],
 'e4_revisions'=>['id'=>$auto,'e4_verdict_id'=>$u,'item_code'=>$v(32),'description'=>['text','NO',null,''],'due_date'=>['date','YES',null,''],'student_visible'=>['tinyint(1)','NO','1',''],'revision_type'=>["enum('required','optional')",'NO','required',''],'created_at'=>$timestamp],
 'e4_audit_log'=>['id'=>['bigint unsigned','NO',null,'auto_increment'],'e4_verdict_id'=>$u,'actor_id'=>$i,'action'=>$v(64),'details'=>$text,'created_at'=>$timestamp],
 ];
 foreach(['individual_examination_record','examination_questions','evidence_references','revision_routing_record','acknowledgement_record'] as $column)$out['e4_consolidated_verdicts'][$column]=$text;
 return $out;
}

/** Normalize server display widths and common MariaDB/MySQL default formatting. */
function e4_normalize_column_type(string $value): string {return preg_replace('/\b(int|bigint)\(\d+\)/','$1',strtolower(trim($value)));}
function e4_normalize_default(?string $value): ?string {
 if($value===null)return null;$value=trim($value);if(strtoupper($value)==='NULL')return null;
 if(strlen($value)>=2&&$value[0]==="'"&&substr($value,-1)==="'")$value=str_replace("''","'",substr($value,1,-1));
 if(preg_match('/^current_timestamp(?:\(\))?$/i',$value))return 'current_timestamp';
 return $value;
}
