<?php
declare(strict_types=1);
require_once __DIR__ . '/../php/e3.php';
require_once __DIR__ . '/../php/e3_criterion_comments.php';

function e3_test_database(string $failure = ''): PDO {
    $p = new PDO('sqlite::memory:'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $columns = implode(',', array_map(static fn($c) => $c['key'].' REAL', e3_criteria()));
    $p->exec("CREATE TABLE e3_evaluations(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER,evaluator_id INTEGER,final_submission_id INTEGER,$columns,total_score REAL,remarks TEXT,revisions TEXT,status TEXT,submitted_at TEXT,UNIQUE(final_submission_id,evaluator_id))");
    $p->exec('CREATE TABLE student_submissions(id INTEGER PRIMARY KEY,project_id INTEGER,stage TEXT)');
    $p->exec('CREATE TABLE final_defense_evaluator_assignments(project_id INTEGER,final_submission_id INTEGER,evaluator_id INTEGER,status TEXT)');
    if ($failure !== 'missing') $p->exec('CREATE TABLE e3_criterion_comments(id INTEGER PRIMARY KEY,evaluation_id INTEGER,evaluator_id INTEGER,item_code TEXT,comment TEXT,updated_at TEXT DEFAULT CURRENT_TIMESTAMP,UNIQUE(evaluation_id,item_code))');
    $p->exec('CREATE TABLE evaluation_history(project_id INTEGER,evaluator_id INTEGER,evaluation_type TEXT,project_score REAL,paper_score REAL,overall_score REAL,overall_rating TEXT)');
    $p->exec("INSERT INTO student_submissions VALUES(11,1,'final'),(12,1,'final'),(13,1,'final')");
    $p->exec("INSERT INTO final_defense_evaluator_assignments VALUES(1,11,7,'assigned'),(1,11,8,'assigned'),(1,12,7,'assigned'),(1,13,7,'assigned')");
    $triggers = [
        'comment' => 'BEFORE INSERT ON e3_criterion_comments',
        'status' => "BEFORE UPDATE OF status ON e3_evaluations WHEN NEW.status='submitted'",
        'assignment' => 'BEFORE UPDATE ON final_defense_evaluator_assignments',
        'history' => 'BEFORE INSERT ON evaluation_history',
    ];
    if ($failure !== '' && $failure !== 'missing') $p->exec('CREATE TRIGGER fail_operation '.$triggers[$failure]." BEGIN SELECT RAISE(ABORT,'injected'); END");
    return $p;
}
$scores=[]; foreach(e3_criteria() as $criterion) $scores[$criterion['key']]=(float)$criterion['maximum'];
$comments=[];foreach(e3_criteria() as $code=>$criterion)$comments[$code]=" $code\nFR1.2 — literal  ";
foreach(['comment','status','assignment','history'] as $fault){
    $p=e3_test_database($fault);$failed=false;
    try{e3_submit_evaluation($p,1,7,11,$scores,100,null,'Passed',$comments);}catch(Throwable $error){if(!str_contains($error->getMessage(),'injected'))throw $error;$failed=true;}
    if(!$failed||(int)$p->query('SELECT COUNT(*) FROM e3_evaluations')->fetchColumn()!==0||(int)$p->query('SELECT COUNT(*) FROM e3_criterion_comments')->fetchColumn()!==0||(int)$p->query('SELECT COUNT(*) FROM evaluation_history')->fetchColumn()!==0||$p->query('SELECT status FROM final_defense_evaluator_assignments WHERE evaluator_id=7 AND final_submission_id=11')->fetchColumn()!=='assigned')throw new RuntimeException('Rollback failed: '.$fault);
    echo "rollback $fault: ok\n";
}
$p=e3_test_database();
$id=e3_submit_evaluation($p,1,7,11,$scores,100,null,'Passed',$comments);
if(e3_criterion_comments_get($p,$id,7)!==$comments)throw new RuntimeException('Comments changed.');
if($p->query('SELECT overall_rating FROM evaluation_history WHERE project_id=1 AND evaluator_id=7')->fetchColumn()!=='Passed')throw new RuntimeException('History rating changed.');
$other=e3_submit_evaluation($p,1,8,11,$scores,100,null,'Passed',['FR1.1'=>'other evaluator']);
$next=e3_submit_evaluation($p,1,7,12,$scores,100,null,'Passed',['FR1.1'=>'other submission']);
if(e3_criterion_comments_get($p,$other,8)!==['FR1.1'=>'other evaluator']||e3_criterion_comments_get($p,$next,7)!==['FR1.1'=>'other submission'])throw new RuntimeException('Isolation failed.');
echo "submission and isolation: ok\n";
$grouped=e3_comments_for_submission($p,1,11);
if(($grouped[$id]??null)!==$comments||($grouped[$other]??null)!==['FR1.1'=>'other evaluator']||isset($grouped[$next]))throw new RuntimeException('Submission-scoped display query leaked or lost comments.');
$p->exec("INSERT INTO e3_evaluations(id,project_id,evaluator_id,final_submission_id,total_score,revisions,status) VALUES(55,1,7,13,0,'legacy original','draft')");
e3_submit_evaluation($p,1,7,13,$scores,100,null,'Passed',['FR1.1'=>'new comment']);
if($p->query('SELECT revisions FROM e3_evaluations WHERE id=55')->fetchColumn()!=='legacy original')throw new RuntimeException('Legacy revision changed.');
$missing=e3_test_database('missing');$failed=false;
try{e3_submit_evaluation($missing,1,7,11,$scores,100,null,'Passed',$comments);}catch(Throwable $error){$failed=true;}
if(!$failed||(int)$missing->query('SELECT COUNT(*) FROM e3_evaluations')->fetchColumn()!==0||(int)$missing->query('SELECT COUNT(*) FROM evaluation_history')->fetchColumn()!==0)throw new RuntimeException('Missing comment table did not roll back.');
$missing=e3_test_database('missing');$failed=false;
try{e3_submit_evaluation($missing,1,7,11,$scores,100,null,'Passed',[]);}catch(Throwable $error){$failed=true;}
if(!$failed||(int)$missing->query('SELECT COUNT(*) FROM e3_evaluations')->fetchColumn()!==0)throw new RuntimeException('Empty comments bypassed missing table check.');
echo "submission-scoped display, legacy retention, missing table rollback: ok\n";
