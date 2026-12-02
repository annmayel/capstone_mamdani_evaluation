<?php
declare(strict_types=1);
require_once __DIR__.'/../php/dashboard_stage_scores.php';
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE student_submissions (id INTEGER PRIMARY KEY, project_id INTEGER, stage TEXT)');
$db->exec('CREATE TABLE evaluator_assignments (project_id INTEGER,evaluator_id INTEGER)');
$db->exec('CREATE TABLE final_defense_evaluator_assignments (project_id INTEGER,final_submission_id INTEGER,evaluator_id INTEGER)');
$db->exec('CREATE TABLE e3_final_verdicts (id INTEGER PRIMARY KEY,project_id INTEGER,final_submission_id INTEGER,verdict_label TEXT,published_at TEXT)');
foreach (['proposal'=>proposal_criteria(),'final'=>e3_criteria()] as $stage=>$criteria) {
    $table=$stage==='proposal'?'proposal_evaluations':'e3_evaluations';$submission=$stage==='proposal'?'proposal_submission_id':'final_submission_id';
    $columns=implode(',',array_map(static fn($c)=>$c['key'].' REAL',array_values($criteria)));
    $db->exec("CREATE TABLE $table (id INTEGER PRIMARY KEY,project_id INTEGER,$submission INTEGER,evaluator_id INTEGER,status TEXT,$columns)");
}
$db->exec("INSERT INTO student_submissions VALUES (1,8,'proposal'),(2,8,'proposal'),(21,8,'final'),(22,9,'final')");
$db->exec('INSERT INTO evaluator_assignments VALUES (8,41),(8,42)');
$db->exec('INSERT INTO final_defense_evaluator_assignments VALUES (8,21,41),(8,21,42)');
$insert=static function(string $stage,int $submission,int $evaluator,string $status,float $factor,bool $incomplete=false)use($db):void{
    $criteria=$stage==='proposal'?proposal_criteria():e3_criteria();$table=$stage==='proposal'?'proposal_evaluations':'e3_evaluations';$sub=$stage==='proposal'?'proposal_submission_id':'final_submission_id';
    $keys=array_column($criteria,'key');$values=array_map(static fn($criterion)=>$criterion['maximum']*$factor,array_values($criteria));if($incomplete)$values[0]=null;
    $db->prepare('INSERT INTO '.$table.' (project_id,'.$sub.',evaluator_id,status,'.implode(',',$keys).') VALUES ('.implode(',',array_fill(0,count($keys)+4,'?')).')')->execute(array_merge([8,$submission,$evaluator,$status],$values));
};
$insert('proposal',1,41,'submitted',1);$insert('proposal',2,41,'submitted',.8);$insert('proposal',2,42,'submitted',.6);$insert('proposal',2,99,'submitted',1);$insert('proposal',2,42,'draft',1);
$insert('final',21,41,'submitted',1);$insert('final',21,42,'submitted',0);$insert('final',21,42,'draft',1);$insert('final',21,99,'submitted',1);$insert('final',21,42,'submitted',1,true);
$db->exec("INSERT INTO e3_final_verdicts VALUES (1,8,21,'Draft',NULL),(2,8,21,'Confirmed','2026-01-01'),(3,8,99,'Wrong submission','2026-01-02')");
$result=dashboard_stage_results($db,8);
if($result['proposal_score']!==70.0||$result['final_score']!==50.0||$result['verdict']!=='Confirmed')throw new RuntimeException('Wrong stage panel averages or published verdict: '.json_encode($result));
$missing=dashboard_stage_results($db,9);if($missing!==['proposal_score'=>null,'final_score'=>null,'verdict'=>null])throw new RuntimeException('Missing stage became a score or verdict.');
$db->exec("INSERT INTO student_submissions VALUES (23,8,'final')");$superseded=dashboard_stage_results($db,8);if($superseded['final_score']!==null||$superseded['verdict']!==null)throw new RuntimeException('Prior final submission leaked into latest submission.');
echo "dashboard_stage_scores: ok\n";
