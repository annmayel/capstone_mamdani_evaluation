<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4.php';
function notify_user_once(PDO $pdo,int $userId,string $key,string $title,string $message,string $link=''):bool{return true;}
final class ReleaseStatementDouble extends PDOStatement {
 private array $params=[];
 public function __construct(private ReleasePdoDouble $pdo,private string $sql){}
 public function execute(?array $params=null):bool{
  $this->params=$params??[];$this->pdo->calls[]=[$this->sql,$this->params];
  if(str_contains($this->sql,'INSERT INTO e4_panel_score_snapshots')){if($this->pdo->fail==='snapshot'&&count($this->pdo->pending['snapshots'])===1)throw new RuntimeException('snapshot failure');$this->pdo->pending['snapshots'][]=$this->params;}
  elseif(str_contains($this->sql,'INSERT INTO e4_audit_log')){if($this->pdo->fail==='audit')throw new RuntimeException('audit failure');$this->pdo->pending['audit'][]=$this->params;}
  elseif(str_contains($this->sql,"SET status='released'")){$this->pdo->pending['status']='released';if($this->pdo->fail==='after_status')throw new RuntimeException('status failure');}
  elseif(str_contains($this->sql,'UPDATE e4_consolidated_verdicts SET chairperson_id')){$this->pdo->pending['average']=$this->params[1];}
  elseif(str_contains($this->sql,'INSERT INTO e4_gate_checks')){if($this->pdo->fail==='gate')throw new RuntimeException('gate failure');$this->pdo->pending['gate_count']++;}
  return true;
 }
 public function fetchColumn(int $column=0):mixed{return str_contains($this->sql,'SHOW TABLES')?1:$this->pdo->pending['status'];}
 public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{
 if(str_contains($this->sql,'FROM final_hearing_chairperson_appointments'))return [['chairperson_id'=>1,'full_name'=>'Synthetic 1','role'=>'dean']];
 if(str_contains($this->sql,'FROM chairperson_evaluations'))return [['id'=>20,'evaluator_id'=>1,'full_name'=>'Synthetic 1','role'=>'dean','status'=>'submitted','total_score'=>80,'submitted_at'=>'2026-01-01']];
  if(str_contains($this->sql,'FROM e3_evaluations'))return $this->pdo->evaluations;
  if(str_contains($this->sql,'FROM final_defense_evaluator_assignments'))return $this->pdo->assignments;
  return [];
 }
 public function rowCount():int{return 1;}
}
final class ReleasePdoDouble extends PDO {
 public array $durable=['status'=>'draft','snapshots'=>[],'audit'=>[],'gate_count'=>0,'average'=>null];public array $pending=[];public array $calls=[];public array $assignments=[];public array $evaluations=[];public string $fail='';public bool $active=false;public int $commits=0;public int $rollbacks=0;
 public function __construct(){foreach([[2,82],[3,84]] as [$id,$score]){$this->assignments[]=['evaluator_id'=>$id,'full_name'=>'Synthetic '.$id,'role'=>'evaluator'];$this->evaluations[]=['id'=>$id+10,'evaluator_id'=>$id,'full_name'=>'Synthetic '.$id,'role'=>'evaluator','status'=>'submitted','total_score'=>$score,'submitted_at'=>'2026-01-01'];}}
 public function beginTransaction():bool{$this->active=true;$this->pending=$this->durable;return true;}
 public function commit():bool{$this->durable=$this->pending;$this->active=false;$this->commits++;return true;}
 public function rollBack():bool{$this->pending=[];$this->active=false;$this->rollbacks++;return true;}
 public function inTransaction():bool{return $this->active;}
 public function getAttribute(int $attribute):mixed{return 'mysql';}
 public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{return new ReleaseStatementDouble($this,$query);}
 public function prepare(string $query,array $options=[]):PDOStatement|false{return new ReleaseStatementDouble($this,$query);}
}
$_SESSION=['user'=>['id'=>4]];$_POST=['venue'=>'Synthetic','actual_start_at'=>'2026-01-01T09:00','actual_end_at'=>'2026-01-01T10:00','hearing_record'=>'','private_deliberation_record'=>'','signature_name'=>'Synthetic','signature_title'=>'','student_hearing_record'=>'','revision_items'=>[],'removed_revisions'=>[]];
$gates=[];foreach(e4_gate_items() as $key=>$label)$gates[$key]=['confirmed'=>true,'evidence'=>'Synthetic'];
$context=['existing'=>['id'=>7],'action'=>'release','projectId'=>8,'final'=>['id'=>9],'readiness'=>[],'average'=>0,'verdict'=>[],'gateValues'=>$gates,'revisions'=>[],'project'=>['student_id'=>5]];
foreach(['readiness','snapshot','audit','after_status','gate'] as $failure){$pdo=new ReleasePdoDouble();$pdo->fail=$failure;if($failure==='readiness')array_pop($pdo->evaluations);$before=$pdo->durable;try{e4_persist_request($pdo,$context);throw new LogicException('Failure was accepted');}catch(RuntimeException $e){if($e->getMessage()==='Failure was accepted')throw $e;}if($pdo->durable!==$before||$pdo->rollbacks!==1||$pdo->commits!==0||$pdo->active)throw new RuntimeException('Rollback failed for '.$failure);}
$pdo=new ReleasePdoDouble();$pdo->durable['status']='released';$before=$pdo->durable;try{e4_persist_request($pdo,$context);throw new LogicException('Released record was accepted');}catch(RuntimeException $e){}if($pdo->durable!==$before||$pdo->rollbacks!==1||$pdo->commits!==0)throw new RuntimeException('Released record changed.');
$pdo=new ReleasePdoDouble();e4_persist_request($pdo,$context);if($pdo->commits!==1||$pdo->rollbacks!==0||$pdo->durable['status']!=='released'||count($pdo->durable['snapshots'])!==3||$pdo->durable['average']!==82.0||count($pdo->durable['audit'])!==1)throw new RuntimeException('Successful release was not committed once.');
$expected=[
 ['id'=>20,'evaluator_id'=>1,'full_name'=>'Synthetic 1','role'=>'dean','total_score'=>80,'submitted_at'=>'2026-01-01'],
 ['id'=>12,'evaluator_id'=>2,'full_name'=>'Synthetic 2','role'=>'evaluator','total_score'=>82,'submitted_at'=>'2026-01-01'],
 ['id'=>13,'evaluator_id'=>3,'full_name'=>'Synthetic 3','role'=>'evaluator','total_score'=>84,'submitted_at'=>'2026-01-01'],
];
foreach($pdo->durable['snapshots'] as $n=>$row){$input=$expected[$n];$role=$input['role']==='dean'?'Chairperson':'Panel Member';if($row[1]!==$input['id']||$row[2]!==$input['evaluator_id']||$row[3]!==$input['full_name']||$row[4]!==$role||$row[5]!==$input['total_score']||$row[6]!==e3_verdict((float)$input['total_score'])['label']||$row[7]!==$input['submitted_at'])throw new RuntimeException('Snapshot differs from locked panel.');}
echo "e4_release_transaction: ok (synthetic PDO double; no SQL executed)\n";
