<?php
declare(strict_types=1);
require_once __DIR__ . '/final_defense_assignments.php';
require_once __DIR__ . '/e3.php';
require_once __DIR__ . '/e4_schema.php';
require_once __DIR__ . '/chairperson_evaluation.php';

function e4_schema_available(PDO $pdo): bool {
    try { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'
        ? (bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='e4_consolidated_verdicts'")->fetchColumn()
        : (bool)$pdo->query("SHOW TABLES LIKE 'e4_consolidated_verdicts'")->fetchColumn();
    } catch (Throwable $e) { error_log('[e4] schema check: '.$e->getMessage()); return false; }
}
function e4_gate_items(): array { return [
 'signed_e3'=>'Completed, signed CEIT-UR-E3 received from all three appointed evaluators.',
 'adviser_present'=>'Adviser present for presentation, examination and decision; private withdrawal recorded.',
 'panel_present'=>'All three evaluators present for the assessment and private decision.',
 'versioned_pack'=>'Versioned pack, selected checks and individual examination record identified.',
 'demonstration'=>'Focused demonstration or approved equivalent conducted; complete test/evidence records available.',
 'essential_outcome'=>'Essential-outcome finding and any band departure documented under p. 48.',
]; }
function e4_verdict(float $score): array { return e3_verdict($score); }
function e4_readiness(PDO $pdo, int $projectId, int $submissionId, bool $lockForRelease=false): array {
 $issues=[]; $assignments=[]; $rows=[];
 if($lockForRelease&&!$pdo->inTransaction())throw new LogicException('Release readiness requires a transaction.');
 $lock=$lockForRelease&&$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
 if (!final_defense_assignment_schema_available($pdo)) return ['ready'=>false,'issues'=>['Final-defense evaluator assignments are unavailable.'],'assignments'=>[],'evaluations'=>[]];
 $chairpersonSchema=chairperson_schema_available($pdo);
 if ($chairpersonSchema) {
  $appointmentStmt=$pdo->prepare("SELECT a.*,u.full_name,u.role FROM final_hearing_chairperson_appointments a JOIN users u ON u.id=a.chairperson_id WHERE a.project_id=? AND a.final_submission_id=? AND a.status='active' ORDER BY a.id".$lock);
  $appointmentStmt->execute([$projectId,$submissionId]);$appointments=$appointmentStmt->fetchAll(PDO::FETCH_ASSOC);
  if(count($appointments)!==1) $issues[]='Exactly one active Chairperson appointment is required.';
  $chairpersonId=count($appointments)===1?(int)$appointments[0]['chairperson_id']:0;

  $s=$pdo->prepare("SELECT a.evaluator_id,u.full_name,u.role FROM final_defense_evaluator_assignments a JOIN users u ON u.id=a.evaluator_id WHERE a.project_id=? AND a.final_submission_id=? ORDER BY u.full_name".$lock);$s->execute([$projectId,$submissionId]);$assignments=$s->fetchAll(PDO::FETCH_ASSOC);
  if(count($assignments)!==2||count(array_unique(array_column($assignments,'evaluator_id')))!==2)$issues[]='Exactly two distinct ordinary Evaluator Members are required.';

  $chairStmt=$pdo->prepare("SELECT ce.id,ce.chairperson_id AS evaluator_id,ce.total_score,ce.status,ce.submitted_at,u.full_name,u.role
    FROM chairperson_evaluations ce JOIN users u ON u.id=ce.chairperson_id
    JOIN final_hearing_chairperson_appointments a ON a.id=ce.appointment_id AND a.project_id=ce.project_id AND a.final_submission_id=ce.final_submission_id AND a.chairperson_id=ce.chairperson_id AND a.status='active'
    WHERE ce.project_id=? AND ce.final_submission_id=? AND ce.status='submitted'".($chairpersonId>0?' AND ce.chairperson_id=?':'').$lock);
  $chairpersonParams=$chairpersonId>0?[$projectId,$submissionId,$chairpersonId]:[$projectId,$submissionId];$chairStmt->execute($chairpersonParams);$chairRows=$chairStmt->fetchAll(PDO::FETCH_ASSOC);
  if(count($chairRows)!==1)$issues[]='The appointed Chairperson must submit an independent evaluation.';
  foreach($chairRows as &$chairRow){$chairRow['verdict_label']=e3_verdict((float)$chairRow['total_score'])['label'];}unset($chairRow);

  $s=$pdo->prepare("SELECT e.id,e.evaluator_id,e.total_score,e.status,e.submitted_at,u.full_name,u.role FROM e3_evaluations e JOIN final_defense_evaluator_assignments a ON a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id JOIN users u ON u.id=e.evaluator_id WHERE e.project_id=? AND e.final_submission_id=? AND e.status='submitted' ORDER BY u.full_name".$lock);$s->execute([$projectId,$submissionId]);$memberRows=$s->fetchAll(PDO::FETCH_ASSOC);
  if(count($memberRows)!==2||count(array_unique(array_column($memberRows,'evaluator_id')))!==2)$issues[]='Both appointed Evaluator Members must submit complete E3 evaluations.';
  foreach($memberRows as &$memberRow){$memberRow['verdict_label']=e3_verdict((float)$memberRow['total_score'])['label'];}unset($memberRow);
  $rows=array_merge($chairRows,$memberRows);
 } else {
  $s=$pdo->prepare('SELECT a.evaluator_id,u.full_name,u.role FROM final_defense_evaluator_assignments a JOIN users u ON u.id=a.evaluator_id WHERE a.project_id=? AND a.final_submission_id=? ORDER BY u.full_name'.$lock); $s->execute([$projectId,$submissionId]); $assignments=$s->fetchAll(PDO::FETCH_ASSOC);
  if (count($assignments)!==3 || count(array_unique(array_column($assignments,'evaluator_id')))!==3) $issues[]='Exactly three distinct appointed evaluators are required.';
  $s=$pdo->prepare("SELECT e.id,e.evaluator_id,e.total_score,e.status,e.submitted_at,u.full_name,u.role FROM e3_evaluations e JOIN final_defense_evaluator_assignments a ON a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id JOIN users u ON u.id=e.evaluator_id WHERE e.project_id=? AND e.final_submission_id=? AND e.status='submitted' ORDER BY u.full_name".$lock); $s->execute([$projectId,$submissionId]); $rows=$s->fetchAll(PDO::FETCH_ASSOC); foreach($rows as &$row){$row['verdict_label']=e3_verdict((float)$row['total_score'])['label'];}unset($row);
  if (count($rows)!==3) $issues[]='A submitted E3 evaluation is required from every appointed evaluator.';
  if (count($assignments)===3 && count($rows)===3 && count(array_unique(array_column($rows,'evaluator_id')))!==3) $issues[]='Duplicate E3 evaluator results cannot be consolidated.';
 }
 // This installation has no signed-document state. Never represent E3 submission as a verified signature.
 $issues[]='Signed E3 document availability is not tracked electronically; record receipt evidence in Gate Check before release.';
 $ready=$chairpersonSchema
   ? count($appointments===null?[]:$appointments)===1 && count($assignments)===2 && count($rows)===3 && count(array_unique(array_column($rows,'evaluator_id')))===3
   : count($assignments)===3 && count($rows)===3 && count(array_unique(array_column($assignments,'evaluator_id')))===3 && count(array_unique(array_column($rows,'evaluator_id')))===3;
 return ['ready'=>$ready,'issues'=>$issues,'assignments'=>$assignments,'evaluations'=>$rows];
}
function e4_average(array $evaluations): ?float { if(count($evaluations)!==3)return null; return round(array_sum(array_map(fn($r)=>(float)$r['total_score'],$evaluations))/3,2); }
function e4_auto_generate(PDO $pdo, int $projectId, int $submissionId): ?int
{
    if (!e4_schema_available($pdo)) return null;
    $pdo->beginTransaction();
    try {
        $readiness = e4_readiness($pdo, $projectId, $submissionId, true);
        if (!$readiness['ready']) {
            $pdo->commit();
            return null;
        }
        $average = e4_average($readiness['evaluations']);
        if ($average === null) throw new RuntimeException('E4 average is unavailable.');
        $verdict = e4_verdict($average);

        $find = $pdo->prepare('SELECT id,status FROM e4_consolidated_verdicts WHERE project_id=? AND final_submission_id=? LIMIT 1 FOR UPDATE');
        $find->execute([$projectId, $submissionId]);
        $existing = $find->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            if (($existing['status'] ?? '') === 'released') {
                $pdo->commit();
                return (int) $existing['id'];
            }
            $id = (int) $existing['id'];
            $chairpersonId = 0;
            foreach ($readiness['evaluations'] as $panel) {
                if (($panel['role'] ?? '') === 'dean') $chairpersonId = (int) $panel['evaluator_id'];
            }
            $update = $pdo->prepare('UPDATE e4_consolidated_verdicts SET chairperson_id=?,calculated_score=?,final_score=?,verdict_label=? WHERE id=? AND status=?');
            $update->execute([$chairpersonId, $average, $average, $verdict['label'], $id, 'draft']);
        } else {
            $chairpersonId = 0;
            foreach ($readiness['evaluations'] as $panel) {
                if (($panel['role'] ?? '') === 'dean') $chairpersonId = (int) $panel['evaluator_id'];
            }
            if ($chairpersonId < 1) throw new RuntimeException('Chairperson identity is unavailable.');
            $insert = $pdo->prepare(
                "INSERT INTO e4_consolidated_verdicts(project_id,final_submission_id,chairperson_id,calculated_score,final_score,verdict_label,status)
                 VALUES(?,?,?,?,?,?,'draft')"
            );
            $insert->execute([$projectId, $submissionId, $chairpersonId, $average, $average, $verdict['label']]);
            $id = (int) $pdo->lastInsertId();
        }
        $pdo->commit();
        return $id;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
function e4_continuation_fields(): array { return ['individual_examination_record'=>'Individual examination record','examination_questions'=>'Questions or examination notes','evidence_references'=>'Evidence and version references','revision_routing_record'=>'Revision routing, verifier, deadline and reasons','acknowledgement_record'=>'Acknowledgement record']; }
function e4_validate_continuation(array $input): array {
 $out=[];foreach(e4_continuation_fields() as $key=>$label){$value=$input[$key]??'';if(!is_string($value)||strlen($value)>10000)throw new InvalidArgumentException('Invalid '.$label.'.');$out[$key]=trim($value)?:null;}return $out;
}
/** Released panels must never be reconstructed from mutable E3 records. */
function e4_released_panel(PDO $pdo, int $verdictId, float $expectedAverage): array {
 try {
  $s=$pdo->prepare('SELECT evaluator_id,evaluator_name,panel_role,score,verdict_label,submitted_at FROM e4_panel_score_snapshots WHERE e4_verdict_id=? ORDER BY id');
  $s->execute([$verdictId]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);
 } catch (Throwable $e) { error_log('[e4 snapshot] '.$e->getMessage()); return ['rows'=>[],'issues'=>['Released panel snapshot is unavailable.']]; }
 $issues=[];
 if(count($rows)!==3||count(array_unique(array_column($rows,'evaluator_id')))!==3)$issues[]='Released panel snapshot must contain three distinct evaluators.';
 foreach($rows as $row)if(trim((string)$row['evaluator_name'])===''||trim((string)$row['panel_role'])===''||trim((string)$row['verdict_label'])===''||!is_numeric($row['score'])||(float)$row['score']<0||(float)$row['score']>100){$issues[]='Released panel snapshot contains incomplete or invalid data.';break;}
 if(count($rows)===3&&abs(round(array_sum(array_map(fn($r)=>(float)$r['score'],$rows))/3,2)-$expectedAverage)>0.009)$issues[]='Released panel scores do not match the recorded average.';
 return ['rows'=>$rows,'issues'=>$issues];
}
/** Validate revision input without assuming that a submitted ID belongs to this E4. */
function e4_validate_revisions(array $input, array $existing): array {
 $allowed=[];foreach($existing as $row)$allowed[(int)$row['id']]=true;
 $seen=[];$result=[];
 foreach($input as $row){
  if(!is_array($row))throw new InvalidArgumentException('Invalid revision item.');
  $rawId=$row['id']??'';
  if(!is_scalar($rawId)||($rawId!==''&&!ctype_digit((string)$rawId)))throw new InvalidArgumentException('Invalid revision identifier.');
  $id=$rawId===''?null:(int)$rawId;
  if($id!==null&&(!isset($allowed[$id])||isset($seen[$id])))throw new InvalidArgumentException('Unknown or duplicate revision identifier.');
  if($id!==null)$seen[$id]=true;
  foreach(['description','type','due_date','student_visible'] as $key)if(isset($row[$key])&&!is_scalar($row[$key]))throw new InvalidArgumentException('Invalid revision field.');
  $description=trim((string)($row['description']??''));$type=(string)($row['type']??'');$date=(string)($row['due_date']??'');$visible=(string)($row['student_visible']??'0');
  if($description===''||strlen($description)>10000)throw new InvalidArgumentException('Revision text is required and must be at most 10000 bytes.');
  if(!in_array($type,['required','optional'],true)||!in_array($visible,['0','1'],true))throw new InvalidArgumentException('Invalid revision type or visibility.');
  if($date!==''){$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$parsed||$parsed->format('Y-m-d')!==$date)throw new InvalidArgumentException('Invalid revision due date.');}
  $result[]=['id'=>$id,'description'=>$description,'type'=>$type,'due_date'=>$date?:null,'student_visible'=>(int)$visible];
 }
 return $result;
}
/** Save submitted revisions within the caller's transaction, after locking the draft. */
function e4_save_revisions(PDO $pdo, int $verdictId, array $input, array $removedIds): array {
 if(!$pdo->inTransaction())throw new LogicException('Revision updates require a transaction.');
 $lock=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'?'':' FOR UPDATE';
 $stmt=$pdo->prepare('SELECT status FROM e4_consolidated_verdicts WHERE id=?'.$lock);$stmt->execute([$verdictId]);
 if($stmt->fetchColumn()!=='draft')throw new RuntimeException('Released or missing E4 records cannot be edited.');
 $stmt=$pdo->prepare('SELECT id FROM e4_revisions WHERE e4_verdict_id=?'.$lock);$stmt->execute([$verdictId]);$existing=$stmt->fetchAll(PDO::FETCH_ASSOC);
 $rows=e4_validate_revisions($input,$existing);$owned=array_fill_keys(array_map('intval',array_column($existing,'id')),true);$seen=[];
 foreach($rows as $row)if($row['id']!==null)$seen[$row['id']]=true;
 foreach($removedIds as $raw){if(!is_scalar($raw)||!ctype_digit((string)$raw)||!isset($owned[(int)$raw])||isset($seen[(int)$raw]))throw new InvalidArgumentException('Invalid or duplicate removed revision.');$seen[(int)$raw]=true;}
 $update=$pdo->prepare('UPDATE e4_revisions SET description=?,revision_type=?,due_date=?,student_visible=? WHERE id=? AND e4_verdict_id=?');
 $insert=$pdo->prepare('INSERT INTO e4_revisions(e4_verdict_id,item_code,description,revision_type,due_date,student_visible) VALUES(?,?,?,?,?,?)');
 $delete=$pdo->prepare('DELETE FROM e4_revisions WHERE id=? AND e4_verdict_id=?');$ids=[];
 foreach($rows as $row){if($row['id']!==null){$update->execute([$row['description'],$row['type'],$row['due_date'],$row['student_visible'],$row['id'],$verdictId]);$ids[]=$row['id'];}else{$insert->execute([$verdictId,'R-'.bin2hex(random_bytes(8)),$row['description'],$row['type'],$row['due_date'],$row['student_visible']]);$ids[]=(int)$pdo->lastInsertId();}}
 foreach($removedIds as $raw)$delete->execute([(int)$raw,$verdictId]);
 return $ids;
}
function e4_next_step(string $label): string { $map=['PASSED / APPROVED (No Revision)'=>'E5 is marked NIL; complete remaining documentary and clearance requirements.','PASSED / APPROVED (Minor Revision)'=>'Comply with the cited minor revisions before documents are routed.','PASSED / APPROVED (Major Revision)'=>'Comply with major revisions and certification on CEIT-UR-E5.','REDEFENSE'=>'Correct verified defects, obtain a fresh CEIT-UR-E2, and repeat the hearing.','FAILED'=>'Apply review, second-defense, and course rules before re-enrolment or a new topic.']; return $map[$label] ?? 'Await the official E4 outcome.'; }
function e4_audit(PDO $pdo,int $id,int $actor,string $action,string $details=''): void { $s=$pdo->prepare('INSERT INTO e4_audit_log(e4_verdict_id,actor_id,action,details) VALUES(?,?,?,?)');$s->execute([$id,$actor,$action,$details?:null]); }

/** Persist a validated E4 request atomically. */
function e4_persist_request(PDO $pdo,array $context): void {
 $existing=$context['existing'];$action=$context['action'];$projectId=$context['projectId'];$final=$context['final'];$readiness=$context['readiness'];$average=$context['average'];$verdict=$context['verdict'];$gateValues=$context['gateValues'];$revisions=$context['revisions'];$project=$context['project'];
 try { $pdo->beginTransaction();
 // Serialize edits to an existing verdict and recheck its state after acquiring the lock.
 // A stale browser tab must never overwrite a record released by another request.
 if($existing){$locked=$pdo->prepare('SELECT status FROM e4_consolidated_verdicts WHERE id=? FOR UPDATE');$locked->execute([$existing['id']]);if($locked->fetchColumn()!=='draft')throw new RuntimeException('E4 is no longer editable.');}
 if($action==='release'){$readiness=e4_readiness($pdo,$projectId,(int)$final['id'],true);if(!$readiness['ready'])throw new RuntimeException('Panel readiness changed before release.');$average=e4_average($readiness['evaluations']);if($average===null)throw new RuntimeException('Panel average is unavailable.');$verdict=e4_verdict($average);}
 $chair=(int)$_SESSION['user']['id'];$values=[$chair,$average,$average,$verdict['label'],trim((string)$_POST['venue'])?:null,trim((string)$_POST['actual_start_at'])?:null,trim((string)$_POST['actual_end_at'])?:null,trim((string)$_POST['hearing_record'])?:null,trim((string)$_POST['private_deliberation_record'])?:null,trim((string)$_POST['signature_name'])?:null,trim((string)$_POST['signature_title'])?:null,'draft',null];
 if($existing){$s=$pdo->prepare('UPDATE e4_consolidated_verdicts SET chairperson_id=?,calculated_score=?,final_score=?,verdict_label=?,venue=?,actual_start_at=?,actual_end_at=?,hearing_record=?,private_deliberation_record=?,signature_name=?,signature_title=?,status=?,released_at=? WHERE id=?');$s->execute([...$values,$existing['id']]);$id=(int)$existing['id'];}else{$s=$pdo->prepare('INSERT INTO e4_consolidated_verdicts(project_id,final_submission_id,chairperson_id,calculated_score,final_score,verdict_label,venue,actual_start_at,actual_end_at,hearing_record,private_deliberation_record,signature_name,signature_title,status,released_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');$s->execute([$projectId,$final['id'],...$values]);$id=(int)$pdo->lastInsertId();}
 $studentHearing=$_POST['student_hearing_record']??'';if(!is_string($studentHearing)||strlen($studentHearing)>10000)throw new InvalidArgumentException('Invalid student hearing record.');
 $s=$pdo->prepare('UPDATE e4_consolidated_verdicts SET student_hearing_record=? WHERE id=? AND status=\'draft\'');$s->execute([trim($studentHearing)?:null,$id]);
 $continuation=e4_validate_continuation($_POST);
 $s=$pdo->prepare("UPDATE e4_consolidated_verdicts SET individual_examination_record=?,examination_questions=?,evidence_references=?,revision_routing_record=?,acknowledgement_record=? WHERE id=? AND status='draft'");$s->execute([...array_values($continuation),$id]);
 foreach($gateValues as $key=>$v){$s=$pdo->prepare('INSERT INTO e4_gate_checks(e4_verdict_id,item_key,is_confirmed,evidence,student_evidence,student_visible) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE is_confirmed=VALUES(is_confirmed),evidence=VALUES(evidence),student_evidence=VALUES(student_evidence),student_visible=VALUES(student_visible)');$safe=trim((string)($_POST['student_evidence'][$key]??''));$visible=isset($_POST['student_visible'][$key])&&$safe!=='';$s->execute([$id,$key,$v['confirmed']?1:0,$v['evidence']?:null,$safe?:null,$visible?1:0]);}
 $revisionInput=$_POST['revision_items']??[];$removed=$_POST['removed_revisions']??[];
 if(!is_array($revisionInput)||!is_array($removed))throw new InvalidArgumentException('Invalid revision submission.');
 e4_validate_revisions($revisionInput,$revisions);
 e4_save_revisions($pdo,$id,$revisionInput,$removed);
 if($action==='release'){foreach($readiness['evaluations'] as $panel){$s=$pdo->prepare('INSERT INTO e4_panel_score_snapshots(e4_verdict_id,e3_evaluation_id,evaluator_id,evaluator_name,panel_role,score,verdict_label,submitted_at) VALUES(?,?,?,?,?,?,?,?)');$s->execute([$id,$panel['id'],$panel['evaluator_id'],$panel['full_name'],$panel['role']==='dean'?'Chairperson':'Panel Member',$panel['total_score'],$panel['verdict_label'],$panel['submitted_at']]);}}
 if($action==='release'){$s=$pdo->prepare("UPDATE e4_consolidated_verdicts SET status='released',released_at=CURRENT_TIMESTAMP WHERE id=? AND status='draft'");$s->execute([$id]);if($s->rowCount()!==1)throw new RuntimeException('E4 release state changed.');}
 e4_audit($pdo,$id,$chair,$action==='release'?'released':'draft_saved','E4 saved from Chairperson Portal'); if($action==='release')notify_user_once($pdo,(int)$project['student_id'],'e4-release-'.$id,'CEIT-UR-E4 released','Your panel consolidated verdict is available.','students/e4_result.php');$pdo->commit();
 } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}
