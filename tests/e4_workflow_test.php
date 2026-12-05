<?php
declare(strict_types=1);
// Static/unit checks run without a live database; integration migration tests
// must use an explicitly isolated database.
require_once __DIR__.'/../php/e3.php';
require_once __DIR__.'/../php/e4.php';
function e4_expect(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
e4_expect(e4_verdict(95)['label']==='PASSED / APPROVED (No Revision)','95 must be no revision');
e4_expect(e4_verdict(94.99)['label']==='PASSED / APPROVED (Minor Revision)','94.99 must be minor');
e4_expect(e4_verdict(80)['label']==='PASSED / APPROVED (Minor Revision)','80 must be minor');
e4_expect(e4_verdict(79.99)['label']==='PASSED / APPROVED (Major Revision)','79.99 must be major');
e4_expect(e4_verdict(60)['label']==='PASSED / APPROVED (Major Revision)','60 must be major');
e4_expect(e4_verdict(50)['label']==='REDEFENSE','50 must be re-defense');
e4_expect(e4_verdict(49.99)['label']==='FAILED','below 50 must fail');
e4_expect(e4_average([['total_score'=>80],['total_score'=>85],['total_score'=>95]])===86.67,'E4 average must retain two decimals');
e4_expect(e4_average([['total_score'=>80]])===null,'E4 needs exactly three panel scores');
e4_expect(str_contains(e4_next_step('REDEFENSE'),'CEIT-UR-E2'),'Re-defense guidance must preserve E2 requirement');
e4_expect(array_key_exists('signed_e3', e4_gate_items()), 'Official signed-E3 gate item must be retained');
e4_expect(count(e4_gate_items()) === 6, 'E4 must retain all six official gate items');
$notes=e4_validate_continuation(['individual_examination_record'=>'  Sample record  ','revision_routing_record'=>'Verifier and routing']);
e4_expect($notes['individual_examination_record']==='Sample record'&&$notes['revision_routing_record']==='Verifier and routing'&&$notes['acknowledgement_record']===null,'Continuation values must be preserved and normalized');
try { e4_validate_continuation(['examination_questions'=>[]]); throw new RuntimeException('Invalid continuation accepted'); } catch (InvalidArgumentException $expected) {}
$revision=e4_validate_revisions([['id'=>'17','description'=>'Updated text','type'=>'required','due_date'=>'2026-12-11','student_visible'=>'0']],[['id'=>17]])[0];
e4_expect($revision['id']===17 && $revision['due_date']==='2026-12-11' && $revision['student_visible']===0,'Editing text must retain the submitted revision identity and metadata');
foreach ([['id'=>'18','description'=>'x','type'=>'required'],['id'=>'17','description'=>'x','type'=>'required','due_date'=>'2026-02-30']] as $bad) {
    try { e4_validate_revisions([$bad],[['id'=>17]]); throw new RuntimeException('Invalid revision was accepted'); }
    catch (InvalidArgumentException $expected) {}
}
echo "E4 workflow static checks passed\n";
