<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4_schema.php';
require_once __DIR__.'/e4_schema_fixture.php';
$expectedE4=[
 'e4_consolidated_verdicts'=>['id','project_id','final_submission_id','chairperson_id','calculated_score','final_score','verdict_label','has_departure','venue','actual_start_at','actual_end_at','hearing_record','student_hearing_record','private_deliberation_record','signature_name','signature_title','status','released_at','created_at','updated_at','individual_examination_record','examination_questions','evidence_references','revision_routing_record','acknowledgement_record'],
 'e4_gate_checks'=>['id','e4_verdict_id','item_key','is_confirmed','evidence','student_evidence','student_visible','created_at','updated_at'],
 'e4_panel_score_snapshots'=>['id','e4_verdict_id','e3_evaluation_id','evaluator_id','evaluator_name','panel_role','score','verdict_label','submitted_at','created_at'],
 'e4_revisions'=>['id','e4_verdict_id','item_code','description','due_date','student_visible','revision_type','created_at'],
 'e4_audit_log'=>['id','e4_verdict_id','actor_id','action','details','created_at'],
];
foreach($expectedE4 as $table=>$expected){$actual=e4_schema_requirements('authoring')[$table]??[];sort($actual);sort($expected);if($actual!==$expected)throw new RuntimeException("Incomplete authoring inventory: $table");}
function state(array $data,string $profile='authoring'): string{return e4_schema_evaluate($profile,static fn($table)=>$data[$table]??[])['state'];}
$data=schema_fixture('authoring');if(state($data)!=='columns_complete')throw new RuntimeException('Complete column metadata rejected.');
// Exercise every required column rather than checking only a few representative fields.
foreach($data as $table=>$rows)foreach($rows as $index=>$row){
 $bad=$data;array_splice($bad[$table],$index,1);if(state($bad)!=='missing')throw new RuntimeException("Missing $table.{$row['COLUMN_NAME']} accepted.");
 $bad=$data;$bad[$table][$index]['COLUMN_TYPE']='blob';$bad[$table][$index]['DATA_TYPE']='blob';if(state($bad)!=='incompatible')throw new RuntimeException("Wrong type for $table.{$row['COLUMN_NAME']} accepted.");
 $bad=$data;$bad[$table][$index]['IS_NULLABLE']=$row['IS_NULLABLE']==='YES'?'NO':'YES';if(state($bad)!=='incompatible')throw new RuntimeException("Wrong nullability for $table.{$row['COLUMN_NAME']} accepted.");
 $bad=$data;$bad[$table][$index]['COLUMN_DEFAULT']='synthetic_wrong_default';if(state($bad)!=='incompatible')throw new RuntimeException("Wrong default for $table.{$row['COLUMN_NAME']} accepted.");
}
$empty=[];if(state($empty)!=='missing')throw new RuntimeException('Missing schema accepted.');
$partial=$data;$partial['e4_revisions']=array_values(array_filter($partial['e4_revisions'],static fn($c)=>$c['COLUMN_NAME']!=='revision_type'));$result=e4_schema_evaluate('authoring',static fn($t)=>$partial[$t]??[]);if($result['state']!=='missing'||!str_contains(implode(' ',$result['details']),'027'))throw new RuntimeException('Migration 027 missing not reported.');
$partial=$data;$partial['e4_consolidated_verdicts']=array_values(array_filter($partial['e4_consolidated_verdicts'],static fn($c)=>$c['COLUMN_NAME']!=='examination_questions'));$result=e4_schema_evaluate('authoring',static fn($t)=>$partial[$t]??[]);if($result['state']!=='missing'||!str_contains(implode(' ',$result['details']),'028'))throw new RuntimeException('Migration 028 missing not reported.');
$bad=$data;foreach($bad['e4_revisions'] as &$col)if($col['COLUMN_NAME']==='revision_type')$col['COLUMN_TYPE']='varchar(20)';unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Bad revision type accepted.');
$bad=$data;foreach($bad['e4_revisions'] as &$col)if($col['COLUMN_NAME']==='revision_type')$col['IS_NULLABLE']='YES';unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Nullable revision type accepted.');
$bad=$data;foreach($bad['e4_revisions'] as &$col)if($col['COLUMN_NAME']==='revision_type')$col['COLUMN_DEFAULT']='optional';unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Wrong revision default accepted.');
$bad=$data;foreach($bad['e4_consolidated_verdicts'] as &$col)if($col['COLUMN_NAME']==='final_score'){$col['DATA_TYPE']='varchar';$col['COLUMN_TYPE']='varchar(20)';}unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Wrong score type accepted.');
$bad=$data;foreach($bad['e4_gate_checks'] as &$col)if($col['COLUMN_NAME']==='student_visible')$col['COLUMN_DEFAULT']='1';unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Wrong gate visibility default accepted.');
$bad=$data;foreach($bad['e4_gate_checks'] as &$col)if($col['COLUMN_NAME']==='item_key')$col['IS_NULLABLE']='YES';unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Nullable gate identity accepted.');
$bad=$data;$bad['e4_gate_checks'][]=['COLUMN_NAME'=>'unverified_required','DATA_TYPE'=>'text','COLUMN_TYPE'=>'text','IS_NULLABLE'=>'NO','COLUMN_DEFAULT'=>null,'EXTRA'=>''];if(state($bad)!=='unknown')throw new RuntimeException('Unknown required column accepted.');
if(in_array('student_approved_at',e4_schema_requirements('authoring')['users'],true))throw new RuntimeException('Student approval field required for chairperson authoring.');
$bad=$data;foreach($bad['e4_consolidated_verdicts'] as &$col)if($col['COLUMN_NAME']==='examination_questions')$col['IS_NULLABLE']='NO';unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Bad continuation column accepted.');
$bad=$data;foreach($bad['e4_consolidated_verdicts'] as &$col)if($col['COLUMN_NAME']==='status')$col['COLUMN_TYPE']="enum('draft')";unset($col);if(state($bad)!=='incompatible')throw new RuntimeException('Bad release status accepted.');
if(e4_schema_evaluate('authoring',static function($t){throw new RuntimeException('private metadata failure');})['state']!=='inaccessible')throw new RuntimeException('Metadata failure accepted.');
if(e4_schema_evaluate('authoring',static fn($t)=>[['COLUMN_NAME'=>'id']])['state']!=='unknown')throw new RuntimeException('Incomplete metadata accepted.');
foreach(['student_result','student_pdf'] as $profile){$old=schema_fixture($profile);if(state($old,$profile)!=='columns_complete'||isset($old['e4_revisions'][6])||isset($old['e4_panel_score_snapshots']))throw new RuntimeException('Older student schema blocked.');}
$source=file_get_contents(__DIR__.'/../dean/e4_verdict.php');$check=strpos($source,"e4_schema_inspect(\$pdo,'authoring')");$readiness=strpos($source,'e4_readiness(');if($check===false||$readiness===false||$check>$readiness)throw new RuntimeException('Authoring check missing or too late.');
echo "e4_schema_prerequisite: ok (mock metadata only)\n";
