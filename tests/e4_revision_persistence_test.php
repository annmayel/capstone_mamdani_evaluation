<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4.php';
// An in-memory SQLite database is isolated and contains synthetic data only.
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE e4_consolidated_verdicts(id INTEGER PRIMARY KEY,status TEXT NOT NULL)');
$db->exec('CREATE TABLE e4_revisions(id INTEGER PRIMARY KEY AUTOINCREMENT,e4_verdict_id INTEGER NOT NULL,item_code TEXT NOT NULL,description TEXT NOT NULL,revision_type TEXT NOT NULL,due_date TEXT,student_visible INTEGER NOT NULL)');
$db->exec("INSERT INTO e4_consolidated_verdicts VALUES(1,'draft'),(2,'draft'),(3,'released')");
$db->beginTransaction();
$ids=e4_save_revisions($db,1,[['description'=>'Original','type'=>'optional','due_date'=>'2026-12-11','student_visible'=>'0'],['description'=>'Remove','type'=>'required','student_visible'=>'1']],[]);
$other=e4_save_revisions($db,2,[['description'=>'Other','type'=>'required']],[])[0];
$db->commit();
$db->beginTransaction();
$edited=e4_save_revisions($db,1,[['id'=>(string)$ids[0],'description'=>'Edited','type'=>'optional','due_date'=>'2026-12-11','student_visible'=>'0'],['description'=>'New','type'=>'required']],[(string)$ids[1]]);
$db->commit();
$rows=$db->query('SELECT * FROM e4_revisions WHERE e4_verdict_id=1 ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
if(count($rows)!==2 || (int)$rows[0]['id']!==$ids[0] || $edited[0]!==$ids[0] || $edited[1]===$ids[0] || $rows[0]['description']!=='Edited' || $rows[0]['revision_type']!=='optional' || $rows[0]['due_date']!=='2026-12-11' || (int)$rows[0]['student_visible']!==0)throw new RuntimeException('Revision persistence failed.');
foreach([[1,[['id'=>(string)$other,'description'=>'Bad','type'=>'required']],[]],[3,[],[]]] as [$verdict,$input,$removed]){
 $db->beginTransaction();try{e4_save_revisions($db,$verdict,$input,$removed);throw new RuntimeException('Unauthorized update accepted.');}catch(InvalidArgumentException|RuntimeException $e){if($e->getMessage()==='Unauthorized update accepted.')throw $e;}finally{$db->rollBack();}
}
// A later failure in the enclosing E4 save must roll back revision edits too.
$db->beginTransaction();
e4_save_revisions($db,1,[['id'=>(string)$ids[0],'description'=>'Rolled back','type'=>'required']],[]);
$db->rollBack();
$check=$db->prepare('SELECT description,revision_type FROM e4_revisions WHERE id=?');
$check->execute([$ids[0]]);$persisted=$check->fetch(PDO::FETCH_ASSOC);
if($persisted['description']!=='Edited'||$persisted['revision_type']!=='optional')throw new RuntimeException('Revision update did not roll back with its enclosing transaction.');
echo "e4_revision_persistence: ok\n";
