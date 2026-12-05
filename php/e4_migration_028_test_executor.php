<?php
declare(strict_types=1);
require_once __DIR__.'/e4_migration_028_plan.php';

/** Test harness contract only: no production or PDO adapter is provided. */
interface E4TestMigrationAdapter {
 public function identity(): array;
 public function lock(): bool;
 public function unlock(): void;
 public function metadata(string $database, string $table): array;
 public function addColumn(string $column): void;
}

/** Runs only against an explicitly supplied test adapter; not a CLI or DB connector. */
function e4_test_execute_028(E4TestMigrationAdapter $adapter, array $config): array {
 foreach(['test_only','database','endpoint','version','datadir','isolated_process_verified','synthetic_only'] as $key)if(!array_key_exists($key,$config))throw new InvalidArgumentException('Missing test isolation configuration: '.$key);
 if($config['test_only']!==true||$config['isolated_process_verified']!==true||$config['synthetic_only']!==true)throw new InvalidArgumentException('Test isolation evidence is required.');
 foreach(['database','endpoint','version','datadir'] as $key)if(!is_string($config[$key])||trim($config[$key])==='')throw new InvalidArgumentException('Invalid test identity: '.$key);
 if(!preg_match('/^e4_test_[a-z0-9_]+$/D',$config['database'])||preg_match('/(?:prod|railway|capstone_fuzzy_eval)/i',$config['database']))throw new InvalidArgumentException('Rejected database name.');
 $verify=static function()use($adapter,$config):void{try{$actual=$adapter->identity();}catch(Throwable $e){throw new RuntimeException('Test server identity unavailable.');}foreach(['database','endpoint','version','datadir'] as $key)if(!isset($actual[$key])||!is_string($actual[$key])||$actual[$key]!==$config[$key])throw new RuntimeException('Test server identity mismatch: '.$key);};
 $verify();try{$locked=$adapter->lock();}catch(Throwable $e){throw new RuntimeException('Migration lock unavailable.');}if($locked!==true)throw new RuntimeException('Migration lock unavailable.');
 try {
  $verify();$table='e4_consolidated_verdicts';
  $inspect=static function()use($adapter,$config,$table):array{try{$meta=$adapter->metadata($config['database'],$table);}catch(Throwable $e){throw new RuntimeException('Metadata unavailable; stop and reinspect.');}if(!isset($meta['table_exists'],$meta['columns'])||!is_bool($meta['table_exists'])||!is_array($meta['columns']))throw new RuntimeException('Incomplete metadata; stop and reinspect.');return e4_migration_028_plan($config['database'],$table,$meta['table_exists'],$meta['columns']);};
  $plan=$inspect();$initial=$plan;$done=[];
  foreach($plan as $name){
   $verify();$current=$inspect();
   if($current!==array_values(array_diff($initial,$done)))throw new RuntimeException('Metadata changed; stop and reinspect.');
   try{$adapter->addColumn($name);}catch(Throwable $e){throw new RuntimeException('DDL failed; mandatory full reinspection before retry.');}
   $done[]=$name;$remaining=$inspect();
   if($remaining!==array_values(array_diff($initial,$done)))throw new RuntimeException('Post-DDL metadata mismatch; mandatory full reinspection.');
  }
  return ['database'=>$config['database'],'added'=>$done,'status'=>'mock_verified'];
 } finally {try{$adapter->unlock();}catch(Throwable $e){throw new RuntimeException('Migration lock release failed; stop and reinspect.');}}
}
