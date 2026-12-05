<?php
declare(strict_types=1);
require_once __DIR__.'/e4_schema_prerequisite_test.php';
final class MetadataStatementDouble extends PDOStatement {
 public array $params=[]; public function __construct(private MetadataPdoDouble $owner,private bool $database=false,private bool $indexes=false){}
 public function execute(?array $params=null): bool { $this->params=$params??[];$this->owner->bindings[]=$this->params;if($this->owner->fail)throw new RuntimeException('synthetic metadata error');return true; }
 public function fetchColumn(int $column=0): mixed{return $this->owner->database;}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {if(!$this->indexes)return $this->owner->rows[$this->params[0]??'']??[];$cols=['e4_consolidated_verdicts'=>['project_id','final_submission_id'],'e4_gate_checks'=>['e4_verdict_id','item_key'],'e4_revisions'=>['e4_verdict_id','item_code'],'e4_panel_score_snapshots'=>['e4_verdict_id','evaluator_id'],'final_defense_evaluator_assignments'=>['final_submission_id','evaluator_id'],'e3_evaluations'=>['project_id','evaluator_id','final_submission_id']][$this->params[0]??'']??[];if($this->owner->noIndexes)return [];if($this->owner->badIndexes)$cols=array_reverse($cols);$rows=$this->owner->noPrimary?[]:[['INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'id','SUB_PART'=>null]];$nonUnique=$this->owner->nonUnique?1:0;$prefix=$this->owner->prefix?3:null;return array_merge($rows,array_map(static fn($c,$i)=>['INDEX_NAME'=>'unique_fixture','NON_UNIQUE'=>$nonUnique,'SEQ_IN_INDEX'=>$i+1,'COLUMN_NAME'=>$c,'SUB_PART'=>$prefix],$cols,array_keys($cols)));}
}
final class MetadataPdoDouble extends PDO {
 public array $bindings=[]; public array $queries=[];public bool $fail=false;public bool $noIndexes=false;public bool $badIndexes=false;public bool $noPrimary=false;public bool $nonUnique=false;public bool $prefix=false;public ?string $database='e4_test';
 public function __construct(public array $rows){}
 public function getAttribute(int $attribute): mixed{return 'mysql';}
 public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs): PDOStatement|false {$this->queries[]=$query;return new MetadataStatementDouble($this,true);}
 public function prepare(string $query,array $options=[]): PDOStatement|false {$this->queries[]=$query;return new MetadataStatementDouble($this,false,str_contains($query,'STATISTICS'));}
}
$pdo=new MetadataPdoDouble(schema_fixture('authoring'));if(e4_schema_inspect($pdo,'authoring')['state']!=='complete')throw new RuntimeException('Metadata adapter rejected complete fixture.');
if(count($pdo->bindings)!==count(e4_schema_requirements('authoring'))*2)throw new RuntimeException('Metadata tables not bound.');
foreach($pdo->bindings as $binding)if(count($binding)!==1||!isset(e4_schema_requirements('authoring')[$binding[0]]))throw new RuntimeException('Unexpected metadata binding.');
if(!str_contains($pdo->queries[1]??'','TABLE_NAME = ?'))throw new RuntimeException('Table parameter was not bound.');
$pdo->noIndexes=true;if(e4_schema_inspect($pdo,'authoring')['state']!=='incompatible')throw new RuntimeException('Missing unique index accepted.');$pdo->noIndexes=false;
$pdo->badIndexes=true;if(e4_schema_inspect($pdo,'authoring')['state']!=='incompatible')throw new RuntimeException('Wrong index order accepted.');$pdo->badIndexes=false;
$pdo->noPrimary=true;if(e4_schema_inspect($pdo,'authoring')['state']!=='incompatible')throw new RuntimeException('Missing primary key accepted.');$pdo->noPrimary=false;
$pdo->nonUnique=true;if(e4_schema_inspect($pdo,'authoring')['state']!=='incompatible')throw new RuntimeException('Nonunique identity index accepted.');$pdo->nonUnique=false;
$pdo->prefix=true;if(e4_schema_inspect($pdo,'authoring')['state']!=='incompatible')throw new RuntimeException('Prefix identity index accepted.');$pdo->prefix=false;
$pdo->fail=true;if(e4_schema_inspect($pdo,'authoring')['state']!=='inaccessible')throw new RuntimeException('Metadata error accepted.');
$pdo->fail=false;$pdo->database=null;if(e4_schema_inspect($pdo,'authoring')['state']!=='unknown')throw new RuntimeException('Unknown database accepted.');
$pdo->database='e4_test';$pdo->rows=[];if(e4_schema_inspect($pdo,'authoring')['state']!=='missing')throw new RuntimeException('Empty metadata accepted.');
$pdo->rows=['users'=>[['COLUMN_NAME'=>'id']]];if(e4_schema_inspect($pdo,'authoring')['state']!=='unknown')throw new RuntimeException('Incomplete metadata accepted.');
echo "e4_schema_metadata_path: ok (PDO doubles, no database)\n";
