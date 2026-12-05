<?php
declare(strict_types=1);
$route=file_get_contents(__DIR__.'/../dean/e4_verdict.php');$source=file_get_contents(__DIR__.'/../php/e4.php');
$persistStart=strpos($source,'function e4_persist_request');
$begin=strpos($source,'$pdo->beginTransaction()',$persistStart);
$validation=strpos($source,'e4_validate_revisions($revisionInput,$revisions)');
$save=strpos($source,'e4_save_revisions($pdo,$id,$revisionInput,$removed)');
$release=strpos($source,"UPDATE e4_consolidated_verdicts SET status='released'");
$commit=strpos($source,'$pdo->commit()',$persistStart);
if($begin===false||$validation===false||$save===false||$release===false||$commit===false||!($begin<$validation&&$validation<$save&&$save<$release&&$release<$commit))throw new RuntimeException('E4 request sequence is incorrect.');
if(str_contains($source,'DELETE FROM e4_revisions WHERE e4_verdict_id=?'))throw new RuntimeException('Bulk revision deletion remains.');
if(!str_contains($source,'$pdo->rollBack()')||!str_contains($source,'FOR UPDATE')||!str_contains($route,'csrf_check(')||!str_contains($route,'require_dean_access()')||!str_contains($route,'e4_persist_request($pdo,'))throw new RuntimeException('E4 request protection is missing.');
echo "e4_request_path: ok\n";
