<?php
declare(strict_types=1);

/** Production providers for the shared E4 student request processor. */
function e4_student_dependencies(PDO $pdo): array {
 return [
  'account'=>static function(int $id)use($pdo){$s=$pdo->prepare("SELECT id,student_approved_at FROM users WHERE id=? AND role='student' LIMIT 1");$s->execute([$id]);return $s->fetch(PDO::FETCH_ASSOC)?:null;},
  'schema'=>static fn(string $view)=>e4_schema_inspect($pdo,$view==='pdf'?'student_pdf':'student_result')['state'],
  'record'=>static function(int $student,int $id,string $view)use($pdo){
   $fields=$view==='pdf'?'p.title,e4.id,e4.project_id,e4.final_submission_id,e4.calculated_score,e4.final_score,e4.verdict_label,e4.venue,e4.actual_start_at,e4.actual_end_at,e4.student_hearing_record,e4.released_at,fs.original_filename':'p.title,e4.id,e4.calculated_score,e4.final_score,e4.verdict_label,e4.released_at,e4.student_hearing_record';
   $sql="SELECT $fields,p.student_id AS owner_id,e4.status AS release_status FROM projects p JOIN e4_consolidated_verdicts e4 ON e4.project_id=p.id JOIN student_submissions fs ON fs.id=e4.final_submission_id AND fs.project_id=p.id WHERE p.student_id=? AND e4.status='released'";
   $sql.=$view==='pdf'?' AND e4.id=? LIMIT 1':' ORDER BY e4.released_at DESC LIMIT 1';$s=$pdo->prepare($sql);$s->execute($view==='pdf'?[$student,$id]:[$student]);return $s->fetch(PDO::FETCH_ASSOC)?:null;
  },
  'gates'=>static function(int $id)use($pdo){$s=$pdo->prepare('SELECT item_key,is_confirmed,student_evidence AS evidence,student_visible FROM e4_gate_checks WHERE e4_verdict_id=? AND student_visible=1 ORDER BY id');$s->execute([$id]);$rows=$s->fetchAll(PDO::FETCH_ASSOC);foreach($rows as &$row)$row['label']=e4_gate_items()[$row['item_key']]??$row['item_key'];unset($row);return $rows;},
  'revisions'=>static function(int $id)use($pdo){$sql=e4_student_revision_sql(e4_revision_type_available($pdo));$sql=str_replace(' FROM e4_revisions',',student_visible FROM e4_revisions',$sql);$s=$pdo->prepare($sql);$s->execute([$id]);return $s->fetchAll(PDO::FETCH_ASSOC);},
  'pdf'=>static function(array $record,array $gates,array $revisions):string{e4_load_student_pdf_generator(__DIR__.'/vendor/autoload.php',__DIR__.'/ceit_ur_e4_pdf.php');return ceit_ur_e4_pdf($record,$gates,$revisions);},
 ];
}
