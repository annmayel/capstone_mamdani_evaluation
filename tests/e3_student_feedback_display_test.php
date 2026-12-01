<?php
declare(strict_types=1);
require_once __DIR__ . '/../php/e3.php';
function esc($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$hasFinalDefenseComputedResult=true;
$finalDefenseComputedResult=['calculated_score'=>80,'criteria'=>array_fill_keys(array_keys(e3_criteria()),1)];
$finalDefenseRecommendation=['fuzzy'=>['defuzz'=>80,'rating'=>'Passed'],'label'=>'Passed'];
$finalDefensePanel=['submitted_count'=>1,'assigned_count'=>1];
$finalDefenseOfficialVerdict=null;$latestFinalSubmission=['id'=>1];
$formatDate=static fn($value): string => (string)$value;
$finalDefenseFeedback=[['remarks'=>'','revisions'=>"Legacy A\nFR1.2 — B",'criterion_comments'=>['FR1.1'=>" Structured A\nFR1.2 — literal "],'submitted_at'=>'test']];
ob_start();require __DIR__ . '/../students/final_defense_results_section.php';$html=ob_get_clean();
if(!str_contains($html,'Legacy feedback - review required') || !str_contains($html,esc($finalDefenseFeedback[0]['revisions'])) || !str_contains($html,esc($finalDefenseFeedback[0]['criterion_comments']['FR1.1'])) || !str_contains($html,'white-space:pre-wrap')) throw new RuntimeException('Feedback display changed or omitted text.');
echo "e3_student_feedback_display: ok\n";
