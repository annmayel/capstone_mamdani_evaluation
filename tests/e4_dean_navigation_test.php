<?php
declare(strict_types=1);
$dashboard=file_get_contents(__DIR__.'/../dean/dashboard.php');
$editor=file_get_contents(__DIR__.'/../dean/e4_verdict.php');
$preview=file_get_contents(__DIR__.'/../dean/e4_preview.php');
foreach(["id=\"nav-e4\"","id=\"section-e4\"",'e4_verdict.php?embedded=1',"showSection('e4')"] as $needle)if(!str_contains($dashboard,$needle))throw new RuntimeException('Missing dashboard E4 navigation: '.$needle);
foreach(['require_dean_access()','name="embedded"','&amp;preview=1','e4_released_panel('] as $needle)if(!str_contains($editor,$needle))throw new RuntimeException('Missing E4 integration protection: '.$needle);
if(!str_contains($preview,'isset($existing, $project, $readiness, $gates, $revisions)')||!str_contains($preview,'&amp;embedded=1'))throw new RuntimeException('Preview route integration missing.');
echo "e4_dean_navigation: ok\n";
