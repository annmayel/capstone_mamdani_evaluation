<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4_pdf_loader.php';
try { e4_load_student_pdf_generator(__DIR__.'/nonexistent-autoloader.php',__DIR__.'/../php/ceit_ur_e4_pdf.php');throw new LogicException('Missing dependency accepted.'); } catch(RuntimeException $e){if($e->getMessage()!=='PDF dependency unavailable.')throw $e;}
$src=file_get_contents(__DIR__.'/../students/download_e4_record.php');if(!str_contains($src,"e4_student_request(")||str_contains($src,"require_once __DIR__.'/../php/ceit_ur_e4_pdf.php'"))throw new RuntimeException('PDF route does not use the shared request processor.');
echo "e4_pdf_loader: ok (missing dependency; request decisions covered separately)\n";
