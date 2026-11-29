<?php

require_once __DIR__ . '/../php/ceit_t07a_score_sheet.php';

$project = [
    'title' => 'Registered Project Title',
    'members' => 'Alex Rivera; Sam Cruz',
    'adviser' => 'Registered Adviser',
    'adviser_name' => 'Linked Adviser Account',
    'defense_date' => '2026-12-02',
];
$evaluation = ['total_score' => 87.5, 'pfo1_1' => 9, 'msa3_2' => 17.5, 'overall_comments' => 'Clarify the scope.'];
$html = ceit_t07a_score_sheet_html($project, $evaluation, 'Assigned Evaluator');

foreach (['Registered Project Title', 'Alex Rivera; Sam Cruz', 'Linked Adviser Account', 'Assigned Evaluator', 'PFO1.1', 'MSA3.2', '17.5', '87.50 / 100', 'Page 5 of 5'] as $expected) {
    if (!str_contains($html, $expected)) throw new RuntimeException('Missing score-sheet content: ' . $expected);
}
if (str_contains($html, 'Registered Adviser')) throw new RuntimeException('Linked adviser account name must take precedence.');
if (substr_count($html, 'class="sheet"') !== 5) throw new RuntimeException('CEIT-T07A score sheet must render five pages.');
if (array_sum(array_column(proposal_criteria(), 'maximum')) !== 100) throw new RuntimeException('CEIT-T07A maximum must remain 100.');

$autoload = __DIR__ . '/../php/vendor/autoload.php';
if (is_file($autoload) && extension_loaded('gd')) {
    require_once $autoload;
    $pdf = new Dompdf\Dompdf(new Dompdf\Options(['isRemoteEnabled' => false, 'chroot' => realpath(__DIR__ . '/..')]));
    $pdf->loadHtml($html);
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();
    if ($pdf->getCanvas()->get_page_count() !== 5) throw new RuntimeException('Rendered CEIT-T07A score sheet must be exactly five pages.');
}

echo "ceit_t07a_score_sheet: ok\n";
