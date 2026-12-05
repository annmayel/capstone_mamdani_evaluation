<?php
declare(strict_types=1);
require_once __DIR__.'/../php/chairperson_evaluation.php';

$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE final_hearing_chairperson_appointments(id INTEGER PRIMARY KEY,project_id INTEGER,final_submission_id INTEGER,chairperson_id INTEGER,status TEXT)');
$db->exec("INSERT INTO final_hearing_chairperson_appointments VALUES(1,8,21,40,'active')");
$db->exec('CREATE TABLE chairperson_evaluations(id INTEGER PRIMARY KEY,project_id INTEGER,final_submission_id INTEGER,chairperson_id INTEGER,appointment_id INTEGER,fr1_1 REAL,fr1_2 REAL,fr1_3 REAL,fr1_4 REAL,arc2_1 REAL,arc2_2 REAL,arc2_3 REAL,dp3_1 REAL,dp3_2 REAL,pmd4_1 REAL,pmd4_2 REAL,pmd4_3 REAL,total_score REAL,remarks TEXT,revisions TEXT,suggestions TEXT,recommendations TEXT,status TEXT,submitted_at TEXT)');
$db->exec('CREATE TABLE chairperson_evaluation_comments(id INTEGER PRIMARY KEY,evaluation_id INTEGER,chairperson_id INTEGER,item_code TEXT,comment TEXT,updated_at TEXT)');

$scores=[];
foreach(e3_criteria() as $criterion)$scores[$criterion['key']]=$criterion['maximum'];
$comments=['FR1.1'=>'Independent Chairperson comment'];
$id=chairperson_save_evaluation($db,8,21,40,$scores,100,$comments,'Ready','Minor revision','Improve evidence','Approve after revision',false);
$draft=chairperson_evaluation($db,8,21,40);
if(!$draft||$draft['status']!=='draft'||(float)$draft['total_score']!==100.0)throw new RuntimeException('Chairperson draft was not persisted independently.');
$id2=chairperson_save_evaluation($db,8,21,40,$scores,100,$comments,'Ready','Minor revision','Improve evidence','Approve after revision',true);
if($id!==$id2)throw new RuntimeException('Draft submission created duplicate Chairperson evaluations.');
$submitted=chairperson_evaluation($db,8,21,40);
if($submitted['status']!=='submitted'||$submitted['submitted_at']==null)throw new RuntimeException('Chairperson submission state failed.');
try{chairperson_save_evaluation($db,8,21,40,$scores,100,$comments,'Changed',null,null,null,true);throw new RuntimeException('Duplicate submitted Chairperson evaluation accepted.');}catch(LogicException $expected){}
try{chairperson_save_evaluation($db,8,22,40,$scores,100,$comments,null,null,null,null,true);throw new RuntimeException('Unappointed Chairperson evaluation accepted.');}catch(RuntimeException $expected){}
$sql=file_get_contents(__DIR__.'/../sql/migrations/029_chairperson_evaluator_workspace.sql');
if(!str_contains($sql,'final_hearing_chairperson_appointments')||!str_contains($sql,'chairperson_evaluations')||!str_contains($sql,'uniq_chairperson_evaluation_submission'))throw new RuntimeException('Migration 029 is missing independent Chairperson records.');
echo "chairperson_independent_evaluation: ok\n";
