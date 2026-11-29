<?php
declare(strict_types=1);

require_once __DIR__ . '/../php/ceit_t07a_template.php';

$output = $argv[1] ?? '';
if ($output === '' || !is_dir($output) || !is_writable($output)) {
    fwrite(STDERR, "Supply an existing writable output directory.\n");
    exit(1);
}
$output = rtrim($output, '/\\');
$template = __DIR__ . '/../resources/templates/ceit-t07a.docx';
$record = [
    'title' => 'Synthetic Project', 'members' => 'Member One; Member Two',
    'adviser' => 'Synthetic Adviser', 'evaluator_name' => 'Synthetic Evaluator',
    'defense_date' => '2026-12-01', 'total_score' => '87.5',
];
$scores = [9,9,7,9,4.5,4,9,19,9,4,4];
$i = 0;
foreach (proposal_criteria() as $criterion) $record[$criterion['key']] = $scores[$i++];
ceit_t07a_populate_docx($template, $output . '/ceit-empty.docx', $record);
$i = 0;
foreach (proposal_criteria() as $code => $criterion) {
    if ($i++ < 8) $record[$criterion['comment_key']] = $code . ' ' . str_repeat('synthetic feedback ', 4) . 'end';
}
ceit_t07a_populate_docx($template, $output . '/ceit-full.docx', $record);
foreach (proposal_criteria() as $code => $criterion) {
    $record[$criterion['comment_key']] = $code . ' ' . str_repeat('Synthetic detailed feedback for testing. ', 20) . 'END-' . $code;
}
$record['recommendations'] = "First recommendation.\nSecond recommendation.";
ceit_t07a_populate_docx($template, $output . '/ceit-long.docx', $record);
echo "Created three synthetic CEIT-T07A fixtures.\n";
