<?php
require_once __DIR__ . '/../php/e3.php';
function assert_e3_score(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$valid = [];
foreach (e3_criteria() as $criterion) $valid[$criterion['key']] = (string) $criterion['maximum'];
$result = e3_validate_scores($valid, true);
assert_e3_score(!$result['errors'] && $result['total'] === 100.0, 'Maximum valid scores must total 100.');
foreach ([['fr1_1','5.5'], ['fr1_2','20.5'], ['fr1_1','-0.1'], ['fr1_1','abc'], ['fr1_1','1.001']] as [$key,$value]) {
    $invalid = $valid; $invalid[$key] = $value;
    assert_e3_score((bool) e3_validate_scores($invalid, true)['errors'], 'Invalid final score accepted: '.$value);
    assert_e3_score((bool) e3_validate_scores($invalid, false)['errors'], 'Invalid draft score accepted: '.$value);
}
$partial = $valid; $partial['fr1_1'] = '';
assert_e3_score((bool) e3_validate_scores($partial, true)['errors'], 'Final submission must require scores.');
assert_e3_score(!e3_validate_scores($partial, false)['errors'], 'Drafts must permit blank scores.');
$valid['fr1_1'] = '4.25';
assert_e3_score(!e3_validate_scores($valid, true)['errors'], 'A valid decimal score must be accepted.');
echo "e3_score_validation: ok\n";
