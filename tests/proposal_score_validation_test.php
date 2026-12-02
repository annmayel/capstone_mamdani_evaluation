<?php
require_once __DIR__ . '/../php/proposal_evaluation.php';
$criteria = proposal_criteria();
$valid = [];
foreach ($criteria as $criterion) $valid[$criterion['key']] = (string) $criterion['maximum'];
function check_score_validation(bool $condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$result = proposal_validate_scores($valid, true);
check_score_validation(!$result['errors'] && $result['complete'] && $result['total'] === 100.0, 'Valid maximum scores must total 100.');
foreach ([['pfo1_1','10.1'], ['lts2_2','5.01'], ['pfo1_1','-0.1'], ['pfo1_1','abc'], ['pfo1_1','1.001']] as [$key,$value]) {
    $invalid = $valid; $invalid[$key] = $value;
    check_score_validation((bool) proposal_validate_scores($invalid, true)['errors'], 'Invalid score was accepted: ' . $value);
    check_score_validation((bool) proposal_validate_scores($invalid, false)['errors'], 'Invalid draft score was accepted: ' . $value);
}
$partial = $valid; $partial['pfo1_1'] = '';
check_score_validation((bool) proposal_validate_scores($partial, true)['errors'], 'Submission must reject missing scores.');
check_score_validation(!proposal_validate_scores($partial, false)['errors'], 'Drafts must permit missing scores.');
echo "proposal_score_validation: ok\n";
