<?php
declare(strict_types=1);
require_once __DIR__.'/e4_schema_contract.php';

/** Fixed requirements for each E4 workflow. Student profiles deliberately do not require migrations 027/028. */
function e4_schema_requirements(string $profile): array {
 $student=[
  'users'=>['id','role','student_approved_at'], 'projects'=>['id','title','student_id'],
  'student_submissions'=>['id','project_id','original_filename'],
  'e4_consolidated_verdicts'=>['id','project_id','final_submission_id','calculated_score','final_score','verdict_label','student_hearing_record','status','released_at'],
  'e4_gate_checks'=>['id','e4_verdict_id','item_key','is_confirmed','student_evidence','student_visible'],
  'e4_revisions'=>['id','e4_verdict_id','item_code','description','due_date','student_visible'],
 ];
 if($profile==='student_pdf')$student['e4_consolidated_verdicts']=array_merge($student['e4_consolidated_verdicts'],['venue','actual_start_at','actual_end_at']);
 if($profile==='student_result'||$profile==='student_pdf')return $student;
 if($profile!=='authoring')throw new InvalidArgumentException('Unknown E4 schema profile.');
 $student['users']=['id','role','full_name']; $student['student_submissions'][]='stage';
 $student['final_defense_evaluator_assignments']=['id','project_id','final_submission_id','evaluator_id'];
 $student['e3_evaluations']=['id','project_id','final_submission_id','evaluator_id','status','total_score','submitted_at'];
 $student['e4_consolidated_verdicts']=array_merge($student['e4_consolidated_verdicts'],['chairperson_id','venue','actual_start_at','actual_end_at','hearing_record','private_deliberation_record','signature_name','signature_title','individual_examination_record','examination_questions','evidence_references','revision_routing_record','acknowledgement_record']);
 $student['e4_consolidated_verdicts']=array_merge($student['e4_consolidated_verdicts'],['has_departure','created_at','updated_at']);
 $student['e4_gate_checks']=array_merge($student['e4_gate_checks'],['evidence','created_at','updated_at']); $student['e4_revisions']=array_merge($student['e4_revisions'],['revision_type','created_at']);
 $student['e4_panel_score_snapshots']=['id','e4_verdict_id','e3_evaluation_id','evaluator_id','evaluator_name','panel_role','score','verdict_label','submitted_at','created_at'];
 $student['e4_audit_log']=['id','e4_verdict_id','actor_id','action','details','created_at'];
 return $student;
}

/** Evaluate untrusted metadata. A missing row can also mean it is not visible to this account. */
function e4_schema_evaluate(string $profile, callable $readTable): array {
 $missing=[];$incompatible=[];$contract=e4_column_contract();
 try {
  foreach(e4_schema_requirements($profile) as $table=>$columns){
   $rows=$readTable($table); if(!is_array($rows))return ['state'=>'unknown','details'=>[]]; $found=[];
   foreach($rows as $row){
    if(!is_array($row)||!isset($row['COLUMN_NAME'],$row['DATA_TYPE'],$row['COLUMN_TYPE'],$row['IS_NULLABLE'],$row['EXTRA'])||!array_key_exists('COLUMN_DEFAULT',$row)||!is_string($row['COLUMN_NAME'])||!is_string($row['DATA_TYPE'])||!is_string($row['COLUMN_TYPE'])||!is_string($row['IS_NULLABLE'])||!is_string($row['EXTRA'])||(!is_string($row['COLUMN_DEFAULT'])&&$row['COLUMN_DEFAULT']!==null))return ['state'=>'unknown','details'=>[]];
    $name=$row['COLUMN_NAME'];if(isset($found[$name]))return ['state'=>'unknown','details'=>[]];$found[$name]=$row;
   }
   foreach($columns as $column){
    if(!isset($found[$column])){$hint=$column==='revision_type'?'027':(in_array($column,['individual_examination_record','examination_questions','evidence_references','revision_routing_record','acknowledgement_record'],true)?'028':(str_starts_with($table,'e4_')?'026':'base/E3'));$missing[]="$table.$column ($hint)";continue;}
    if(!isset($contract[$table][$column]))return ['state'=>'unknown','details'=>["$table.$column has no defined contract"]];
    $r=$found[$column];[$expectedType,$expectedNull,$expectedDefault,$expectedExtra]=$contract[$table][$column];$type=e4_normalize_column_type($r['COLUMN_TYPE']);$default=e4_normalize_default($r['COLUMN_DEFAULT']);$extra=strtolower(str_replace('()','',trim($r['EXTRA'])));
    $compatible=true;
    if($table==='e3_evaluations'&&$column==='total_score'){
      $nullability=strtoupper($r['IS_NULLABLE']);
      $legacyDefault=in_array($default,[null,'0','0.00','0.0000'],true);
      $compatible=$type==='decimal(6,2)'
        && strtolower($r['DATA_TYPE'])==='decimal'
        && (($nullability==='NO' && $legacyDefault)
            || ($nullability==='YES' && in_array($default,['0','0.00','0.0000'],true)));
    } else {
      $compatible=$type=== $expectedType
        && strtolower($r['DATA_TYPE'])===strtok($expectedType,'( ')
        && strtoupper($r['IS_NULLABLE'])=== $expectedNull
        && $default=== $expectedDefault
        && ($expectedExtra=== '' || str_contains($extra,$expectedExtra));
    }
    if(!$compatible)$incompatible[]="$table.$column";
   }
   // A new, required column outside the known insert contract may make writes fail.
   if($profile==='authoring'&&str_starts_with($table,'e4_'))foreach($found as $name=>$r){if(!in_array($name,$columns,true)&&strtoupper($r['IS_NULLABLE'])==='NO'&&e4_normalize_default($r['COLUMN_DEFAULT'])===null&&!str_contains(strtolower($r['EXTRA']),'auto_increment'))return ['state'=>'unknown','details'=>["$table has an unverified required column"]];}
  }
 } catch(Throwable $e){return ['state'=>'inaccessible','details'=>[]];}
 if($incompatible)return ['state'=>'incompatible','details'=>$incompatible];
 if($missing)return ['state'=>'missing','details'=>$missing];
 return ['state'=>'columns_complete','details'=>[]];
}

function e4_schema_indexes(string $profile): array {
 $required=[];foreach(e4_schema_requirements($profile) as $table=>$_)$required[$table]=[['PRIMARY',['id']]];
 if($profile==='authoring'){
  $required['e4_consolidated_verdicts'][]=['UNIQUE',['project_id','final_submission_id']];
  $required['e4_gate_checks'][]=['UNIQUE',['e4_verdict_id','item_key']];
  $required['e4_revisions'][]=['UNIQUE',['e4_verdict_id','item_code']];
  $required['e4_panel_score_snapshots'][]=['UNIQUE',['e4_verdict_id','evaluator_id']];
  $required['final_defense_evaluator_assignments'][]=['UNIQUE',['final_submission_id','evaluator_id']];
  $required['e3_evaluations'][]=['UNIQUE',['project_id','evaluator_id','final_submission_id']];
 }
 return $required;
}

/** Read only. The table name is drawn from the fixed allowlist and bound as a value. */
function e4_schema_inspect(PDO $pdo,string $profile): array {
 try {
  if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')return ['state'=>'unknown','details'=>[]];
  $database=$pdo->query('SELECT DATABASE()')->fetchColumn();if(!is_string($database)||$database==='')return ['state'=>'unknown','details'=>[]];
  $stmt=$pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
  $result=e4_schema_evaluate($profile,static function(string $table)use($stmt):array{$stmt->execute([$table]);return $stmt->fetchAll(PDO::FETCH_ASSOC);});
  if($result['state']!=='columns_complete')return $result;
  $required=e4_schema_indexes($profile);
  $indexes=$pdo->prepare('SELECT INDEX_NAME, NON_UNIQUE, SEQ_IN_INDEX, COLUMN_NAME, SUB_PART FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
  foreach($required as $table=>$expectations){
   $indexes->execute([$table]);$rows=$indexes->fetchAll(PDO::FETCH_ASSOC);if(!is_array($rows))return ['state'=>'unknown','details'=>[]];$groups=[];
   foreach($rows as $row){if(!is_array($row)||!isset($row['INDEX_NAME'],$row['NON_UNIQUE'],$row['SEQ_IN_INDEX'],$row['COLUMN_NAME'])||!array_key_exists('SUB_PART',$row))return ['state'=>'unknown','details'=>[]];if((string)$row['NON_UNIQUE']!=='0'||$row['SUB_PART']!==null)continue;$index=(string)$row['INDEX_NAME'];$sequence=(int)$row['SEQ_IN_INDEX'];if($sequence<1||isset($groups[$index][$sequence]))return ['state'=>'unknown','details'=>[]];$groups[$index][$sequence]=(string)$row['COLUMN_NAME'];}
   foreach($expectations as [$kind,$expected]){$valid=false;foreach($groups as $name=>$group){ksort($group);if(($kind!=='PRIMARY'||$name==='PRIMARY')&&array_keys($group)===range(1,count($group))&&array_values($group)===$expected){$valid=true;break;}}if(!$valid)return ['state'=>'incompatible','details'=>["$table $kind index missing, incompatible or invisible"]];}
  }
  return ['state'=>'complete','details'=>[]];
 } catch(Throwable $e){return ['state'=>'inaccessible','details'=>[]];}
}
function e4_schema_error(array $result,bool $detailed=false): string {
 if($result['state']==='missing')return 'E4 schema is missing required fields or metadata visibility'.($detailed?': '.implode(', ',$result['details']):'.');
 if($result['state']==='incompatible')return 'E4 schema has incompatible fields'.($detailed?': '.implode(', ',$result['details']):'.');
 return 'E4 schema could not be verified ('.$result['state'].').';
}
