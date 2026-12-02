<?php
declare(strict_types=1);
require_once __DIR__ . '/../php/e3.php';

$cases = [
    [49.99, 'FAILED', 'Below 50'],
    [50, 'REDEFENSE', '50 to less than 60'],
    [59.99, 'REDEFENSE', '50 to less than 60'],
    [60, 'PASSED / APPROVED (Major Revision)', '60 to less than 80'],
    [79.99, 'PASSED / APPROVED (Major Revision)', '60 to less than 80'],
    [80, 'PASSED / APPROVED (Minor Revision)', '80 to less than 95'],
    [94.99, 'PASSED / APPROVED (Minor Revision)', '80 to less than 95'],
    [95, 'PASSED / APPROVED (No Revision)', '95-100'],
];
foreach ($cases as [$score, $label, $range]) {
    $verdict = e3_verdict((float)$score);
    if ($verdict['label'] !== $label || $verdict['range'] !== $range) {
        throw new RuntimeException('Unexpected CEIT-UR-E3 score band for '.$score.'.');
    }
}

$page = (string)file_get_contents(__DIR__ . '/../evaluator/evaluate_e3.php');
foreach ([
    'Panel CEIT-UR-E3 score band',
    'Mamdani recommendation',
    'IT Chairperson official verdict',
    'CEIT-UR-E3 Score-Band Verdict',
    "e3_verdict((float)\$panelResult['calculated_score'])",
] as $expected) {
    if (!str_contains($page, $expected)) {
        throw new RuntimeException('Final Hearing result is missing '.$expected.'.');
    }
}
// The reference list must stay independent from the evaluator's Mamdani result.
foreach (['$classificationBands=array_map', '$officialScoreBand=e3_verdict($officialScore)', 'e3-classification-list', 'Band for Chairperson-confirmed score', 'Pending Confirmation', 'Successful research or project.', 'Certified on CEIT-UR-E5.'] as $marker) {
    if (!str_contains($page, $marker)) throw new RuntimeException('E3 classification reference is missing '.$marker.'.');
}
if (str_contains($page, 'id="e3-verdict-state"') || str_contains($page, "esc((string)(\$index+1))")) {
    throw new RuntimeException('E3 classifications must not display a duplicate verdict banner or numbered markers.');
}
if (!str_contains($page, '<?php if($isOfficialBand):?><span class="e3-classification-check"')) {
    throw new RuntimeException('The classification checkmark must only appear on the confirmed band.');
}
echo "e3_score_band_display: ok\n";
