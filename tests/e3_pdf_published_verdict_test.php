<?php
declare(strict_types=1);

// Exercise the endpoint's actual query against isolated synthetic records.
$source=file_get_contents(__DIR__.'/../evaluator/download_e3_score_sheet.php');
if(!preg_match("/SELECT verdict_label FROM e3_final_verdicts[^']+/",$source,$match))throw new RuntimeException('Published-verdict query not found.');
$pdfSource=file_get_contents(__DIR__.'/../php/ceit_ur_e3_official_pdf.php');
if(!str_contains($pdfSource,"e3_verdict((float)\$validation['total'])")
    ||!str_contains($pdfSource,'Evaluator score-band verdict:')
    ||!str_contains($pdfSource,'IT Chairperson official panel verdict:')
    ||str_contains($pdfSource,"'Official verdict: '"))throw new RuntimeException('Evaluator score-band and Chairperson verdicts must remain separately labeled in the PDF.');
$pdo=new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE e3_final_verdicts (id INTEGER PRIMARY KEY, project_id INTEGER, final_submission_id INTEGER, verdict_label TEXT, published_at TEXT)');
$pdo->exec("INSERT INTO e3_final_verdicts VALUES (1,1,11,'published','2026-01-01'),(2,1,11,'pending',NULL),(3,1,12,'other submission','2026-01-01'),(4,2,11,'other project','2026-01-01')");
$pdo->exec('PRAGMA query_only=ON');
$query=$pdo->prepare($match[0]);
foreach([[[1,11],'published'],[[1,12],'other submission'],[[2,12],false]] as [$params,$expected]){$query->execute($params);if($query->fetchColumn()!==$expected)throw new RuntimeException('Published verdict isolation failed.');}
echo "e3_pdf_published_verdict: ok\n";
