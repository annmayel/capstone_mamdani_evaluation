<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4_migration_028_test_executor.php';
final class MockE4Migration implements E4TestMigrationAdapter {
 public array $identity=['database'=>'e4_test_synthetic','endpoint'=>'test-pipe','version'=>'test-version','datadir'=>'test-directory']; public array $columns=[]; public bool $locked=true; public bool $fail=false; public bool $mutate=false; public bool $noop=false; public int $reads=0; public int $writes=0;
 public function identity():array{return $this->identity;} public function lock():bool{return $this->locked;} public function unlock():void{}
 public function metadata(string $database,string $table):array{if($this->mutate&&++$this->reads===2)$this->columns[]=$this->row('individual_examination_record');return ['table_exists'=>true,'columns'=>$this->columns];}
 public function row(string $name):array{return ['TABLE_SCHEMA'=>$this->identity['database'],'TABLE_NAME'=>'e4_consolidated_verdicts','COLUMN_NAME'=>$name,'DATA_TYPE'=>'text','COLUMN_TYPE'=>'text','IS_NULLABLE'=>'YES'];}
 public function addColumn(string $column):void{$this->writes++;if($this->fail)throw new RuntimeException('secret-password');if(!$this->noop)$this->columns[]=$this->row($column);}
}
$m=new MockE4Migration();$c=$m->identity+['test_only'=>true,'isolated_process_verified'=>true,'synthetic_only'=>true];
$report=e4_test_execute_028($m,$c);if(count($report['added'])!==5)throw new RuntimeException('Fresh plan failed.');
if(e4_test_execute_028($m,$c)['added']!==[])throw new RuntimeException('Complete plan failed.');
array_pop($m->columns);if(count(e4_test_execute_028($m,$c)['added'])!==1)throw new RuntimeException('Partial plan failed.');
$expectFailure=static function(MockE4Migration $adapter,array $config,string $message=''):void{try{e4_test_execute_028($adapter,$config);throw new LogicException('Expected failure');}catch(InvalidArgumentException|RuntimeException $e){if($message!==''&&!str_contains($e->getMessage(),$message))throw $e;}};
foreach(['capstone_fuzzy_eval','production','e4_test_railway'] as $name){$bad=$c;$bad['database']=$name;$expectFailure(new MockE4Migration(),$bad);}
foreach(['endpoint','datadir'] as $key){$bad=$c;$bad[$key]='wrong';$expectFailure(new MockE4Migration(),$bad);}
$bad=$c;unset($bad['test_only']);$expectFailure(new MockE4Migration(),$bad);
$x=new MockE4Migration();$row=$x->row('individual_examination_record');$row['DATA_TYPE']='int';$x->columns=[$row];$expectFailure($x,$c);
$x=new MockE4Migration();$x->locked=false;$expectFailure($x,$c,'lock');
$x=new MockE4Migration();$x->mutate=true;$expectFailure($x,$c,'Metadata changed');if($x->writes!==0)throw new RuntimeException('Changed metadata caused DDL.');
$x=new MockE4Migration();$x->fail=true;$expectFailure($x,$c,'mandatory full reinspection');
$x=new MockE4Migration();$x->noop=true;$expectFailure($x,$c,'Post-DDL metadata mismatch');if($x->writes!==1)throw new RuntimeException('No-op DDL was accepted or retried.');
$x=new MockE4Migration();$x->fail=true;try{e4_test_execute_028($x,$c);throw new LogicException('Expected failure');}catch(RuntimeException $e){if(str_contains((string)$e,'secret-password')||$e->getPrevious()!==null)throw new RuntimeException('Adapter secret exposed by exception.');}
$x=new MockE4Migration();$c2=$c;$c2['endpoint']='test-pipe-secret';$x->identity['endpoint']=$c2['endpoint'];$report=e4_test_execute_028($x,$c2);if(str_contains(json_encode($report),'secret'))throw new RuntimeException('Identity value exposed in report.');
echo "e4_migration_028_executor: ok\n";
