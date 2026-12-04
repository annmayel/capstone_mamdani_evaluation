<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4.php';
final class ReadinessStatementDouble extends PDOStatement {
 public function __construct(private ReadinessPdoDouble $pdo,private string $sql){}
 public function execute(?array $params=null): bool {$this->pdo->calls[]=[$this->sql,$params];return true;}
 public function fetchColumn(int $column=0): mixed{return 1;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {return str_contains($this->sql,'FROM e3_evaluations')?$this->pdo->evaluations:$this->pdo->assignments;}
}
final class ReadinessPdoDouble extends PDO {
 public array $calls=[];public bool $transaction=true;public array $assignments=[];public array $evaluations=[];
 public function __construct(){}
 public function inTransaction(): bool{return $this->transaction;}
 public function getAttribute(int $attribute): mixed{return 'mysql';}
 public function query(string $query,?int $fetchMode=null,mixed ...$args): PDOStatement|false{return new ReadinessStatementDouble($this,$query);}
 public function prepare(string $query,array $options=[]): PDOStatement|false{return new ReadinessStatementDouble($this,$query);}
}
$pdo=new ReadinessPdoDouble();foreach([1,2,3] as $id){$pdo->assignments[]=['evaluator_id'=>$id,'full_name'=>'Synthetic '.$id,'role'=>'evaluator'];$pdo->evaluations[]=['id'=>$id,'evaluator_id'=>$id,'full_name'=>'Synthetic '.$id,'role'=>'evaluator','status'=>'submitted','total_score'=>80+$id,'submitted_at'=>'2026-01-01'];}
$result=e4_readiness($pdo,8,9,true);if(!$result['ready']||e4_average($result['evaluations'])!==82.0)throw new RuntimeException('Locked readiness failed.');
if(count($pdo->calls)!==2)throw new RuntimeException('Expected two panel queries.');foreach($pdo->calls as [$sql,$params])if(!str_ends_with($sql,' FOR UPDATE')||$params!==[8,9])throw new RuntimeException('Panel query was not locked or correctly bound.');
array_pop($pdo->evaluations);if(e4_readiness($pdo,8,9,true)['ready'])throw new RuntimeException('Incomplete panel accepted.');
$pdo->transaction=false;try{e4_readiness($pdo,8,9,true);throw new LogicException('Missing transaction accepted.');}catch(LogicException $e){if($e->getMessage()==='Missing transaction accepted.')throw $e;}
$source=file_get_contents(__DIR__.'/../php/e4.php');$begin=strpos($source,'$pdo->beginTransaction()',strpos($source,'function e4_persist_request'));$recheck=strpos($source,"e4_readiness(\$pdo,\$projectId,(int)\$final['id'],true)");$write=strpos($source,'$chair=(int)');if($begin===false||$recheck===false||$write===false||!($begin<$recheck&&$recheck<$write)||!str_contains(file_get_contents(__DIR__.'/../dean/e4_verdict.php'),'e4_persist_request($pdo,'))throw new RuntimeException('Release recheck missing or misplaced.');
echo "e4_release_readiness: ok (PDO doubles only)\n";
