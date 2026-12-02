<?php
declare(strict_types=1);
require_once __DIR__ . '/../php/ceit_ur_e3_official_pdf.php';

foreach ([25,55,70,85,98] as $total) {
    $record=['title'=>'Synthetic Project','members'=>'Synthetic Student','evaluator_name'=>'Synthetic Evaluator','total_score'=>(string)$total];
    $remaining=$total;$comments=[];
    foreach(e3_criteria() as $code=>$criterion){
        $score=min($remaining,$criterion['maximum']);$remaining-=$score;
        $record[$criterion['key']]=(string)$score;$comments[$code]='Synthetic feedback '.$code;
    }
    $pdf=ceit_ur_e3_official_pdf($record,$comments);
    if(!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Invalid official E3 PDF for score '.$total);
}
$record['remarks']='Synthetic general feedback that must not overflow its item-code label.';
$comments['FR1.1']="Maayos ang pagsusuri — façade, ñ, ₱ at résumé.\nIkalawang talata: tumpak at kumpleto.";
$comments['FR1.2']=str_repeat('Synthetic long feedback ',1000);
$pdf=ceit_ur_e3_official_pdf($record,$comments);
if(!str_starts_with($pdf,'%PDF-'))throw new RuntimeException('Unicode and continuation PDF generation failed.');
$record['total_score']='1';
try { ceit_ur_e3_official_pdf($record,[]); throw new RuntimeException('Incorrect score total was accepted.'); }
catch (RuntimeException $e) { if($e->getMessage()!=='Submitted E3 scores are incomplete or inconsistent.') throw $e; }
echo "e3_official_pdf: ok\n";
