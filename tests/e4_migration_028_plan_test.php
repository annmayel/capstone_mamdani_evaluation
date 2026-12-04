<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4_migration_028_plan.php';
$names=['individual_examination_record','examination_questions','evidence_references','revision_routing_record','acknowledgement_record'];
$row=static fn(string $name):array=>['TABLE_SCHEMA'=>'isolated_test','TABLE_NAME'=>'e4_consolidated_verdicts','COLUMN_NAME'=>$name,'DATA_TYPE'=>'text','COLUMN_TYPE'=>'text','IS_NULLABLE'=>'YES'];
$plan=static fn(array $rows):array=>e4_migration_028_plan('isolated_test','e4_consolidated_verdicts',true,$rows);
if($plan([])!==$names||$plan([$row($names[0]),$row($names[2])])!==[$names[1],$names[3],$names[4]]||$plan(array_map($row,$names))!==[])throw new RuntimeException('Fresh, partial or complete plan is incorrect.');
$bad=$row($names[0]);$bad['IS_NULLABLE']='NO';$wrong=$row($names[0]);$wrong['TABLE_SCHEMA']='other';$type=$row($names[0]);$type['COLUMN_TYPE']='mediumtext';
foreach([[$bad],[$wrong],[$type],[$row($names[0]),$row($names[0])],[['COLUMN_NAME'=>$names[0]]]] as $rows){try{$plan($rows);throw new RuntimeException('Invalid metadata was accepted.');}catch(InvalidArgumentException $expected){}}
try{e4_migration_028_plan('isolated_test','e4_consolidated_verdicts',false,[]);throw new RuntimeException('Missing table accepted.');}catch(InvalidArgumentException $expected){}
echo "e4_migration_028_plan: ok\n";
