<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4_schema.php';

$source=file_get_contents(__DIR__.'/../sql/migrations/029_chairperson_evaluator_workspace.sql');
if(!str_contains($source,'UPDATE `e3_evaluations`')||!str_contains($source,'MODIFY COLUMN `total_score` DECIMAL(6,2) NOT NULL DEFAULT 0.00'))throw new RuntimeException('Migration 029 does not repair legacy E3 total_score metadata.');
$source=file_get_contents(__DIR__.'/../php/e4_schema.php');
if(!str_contains($source,"table==='e3_evaluations'")||!str_contains($source,"column==='total_score'"))throw new RuntimeException('Legacy E3 total_score compatibility check is missing.');
echo "e4_e3_total_score_schema: ok\n";
