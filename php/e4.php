<?php

require_once __DIR__ . '/e3.php';
require_once __DIR__ . '/fuzzy_engine.php';
require_once __DIR__ . '/final_defense_assignments.php';
require_once __DIR__ . '/proposal_evaluation.php';
require_once __DIR__ . '/e3_criterion_comments.php';

function e4_table_available(PDO $pdo): bool
{
    try {
        $pdo->query("SELECT 1 FROM ceit_ur_e4_verdicts LIMIT 1");
        return true;
    } catch (Throwable $error) {
        return false;
    }
}

function e4_official_verdict(float $score): array
{
    if (!is_finite($score) || $score < 0 || $score > 100) {
        throw new InvalidArgumentException('CEIT-UR-E4 score must be between 0 and 100.');
    }
    $score = round($score, 2);
    if ($score >= 95) {
        return ['label' => 'PASSED / APPROVED (No Revision)', 'range' => '95-100', 'description' => 'No required correction. File E5 marked NIL; complete remaining documentary and clearance requirements before submission.'];
    }
    if ($score >= 80) {
        return ['label' => 'PASSED / APPROVED (Minor Revision)', 'range' => '80-<95', 'description' => 'Successful research or project. Comply with the cited minor typographical, formatting or minimal documentation adjustments before routing.'];
    }
    if ($score >= 60) {
        return ['label' => 'PASSED / APPROVED (Major Revision)', 'range' => '60-<80', 'description' => 'Core technical adjustment. Comply with cited major revisions before routing; certified on CEIT-UR-E5.'];
    }
    if ($score >= 50) {
        return ['label' => 'REDEFENSE', 'range' => '50-<60', 'description' => 'Renewed oral or technical assessment required. Correct verified project or evidence defects and repeat the hearing.'];
    }
    return ['label' => 'FAILED', 'range' => 'Below 50', 'description' => 'Required academic criteria not met. Apply review, second-defense and course rules before re-enrolment/new topic.'];
}

function e4_gate_requirements(): array
{
    return [
        'signed_e3_received' => 'Completed, signed CEIT-UR-E3 received from all three appointed evaluators',
        'adviser_present' => 'Adviser present for presentation, examination and decision; private withdrawal recorded',
        'evaluators_present' => 'All three evaluators present for the assessment and private decision',
        'pack_identified' => 'Versioned pack, selected checks and individual examination record identified',
        'demonstration_complete' => 'Focused demonstration or approved equivalent conducted; complete test/evidence records available',
        'outcome_documented' => 'Essential-outcome finding and any band departure documented',
    ];
}

function e4_gate_times_valid(array $gate): bool
{
    $start = trim((string)($gate['actual_start'] ?? ''));
    $end = trim((string)($gate['actual_end'] ?? ''));
    $startTime = DateTime::createFromFormat('!H:i', $start);
    $endTime = DateTime::createFromFormat('!H:i', $end);
    return $startTime !== false && $startTime->format('H:i') === $start
        && $endTime !== false && $endTime->format('H:i') === $end
        && $endTime > $startTime;
}

function e4_panel_data(PDO $pdo, int $projectId, int $finalSubmissionId): array
{
    $assignmentStmt = $pdo->prepare(
        'SELECT a.*, u.full_name, u.email
         FROM final_defense_evaluator_assignments a
         INNER JOIN users u ON u.id = a.evaluator_id
         WHERE a.project_id = ? AND a.final_submission_id = ?
         ORDER BY a.id'
    );
    $assignmentStmt->execute([$projectId, $finalSubmissionId]);
    $assignments = $assignmentStmt->fetchAll(PDO::FETCH_ASSOC);

    $scoreColumns = implode(', ', array_map(
        static fn(array $criterion): string => 'e.' . $criterion['key'],
        e3_criteria()
    ));
    $evaluationStmt = $pdo->prepare(
        'SELECT e.id, e.project_id, e.evaluator_id, e.final_submission_id, e.status,
                e.total_score, e.remarks, e.revisions, ' . $scoreColumns . ', u.full_name, a.assigned_by
         FROM e3_evaluations e
         INNER JOIN users u ON u.id = e.evaluator_id
         INNER JOIN final_defense_evaluator_assignments a
           ON a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id
         WHERE e.project_id=? AND e.final_submission_id=? AND e.status=\'submitted\'
         ORDER BY a.id'
    );
    $evaluationStmt->execute([$projectId, $finalSubmissionId]);
    $evaluations = $evaluationStmt->fetchAll(PDO::FETCH_ASSOC);
    $criterionComments = e3_comments_for_submission($pdo, $projectId, $finalSubmissionId);
    foreach ($evaluations as &$evaluation) {
        $comments = $criterionComments[(int)$evaluation['id']] ?? [];
        $evaluation['criterion_details'] = [];
        foreach (e3_criteria() as $code => $criterion) {
            $evaluation['criterion_details'][$code] = [
                'label' => $criterion['label'],
                'score' => (float)$evaluation[$criterion['key']],
                'maximum' => (float)$criterion['maximum'],
                'comment' => (string)($comments[$code] ?? ''),
            ];
        }
    }
    unset($evaluation);

    $chairpersonId = (int) ($assignments[0]['assigned_by'] ?? 0);
    $assignedEvaluatorIds = array_map('intval', array_column($assignments, 'evaluator_id'));
    $complete = count($assignments) === 3
        && count(array_unique(array_column($assignments, 'evaluator_id'))) === 3
        && count($evaluations) === 3
        && in_array($chairpersonId, $assignedEvaluatorIds, true);
    $calculated = null;
    if ($complete) {
        $scoreTotal = 0.0;
        foreach ($evaluations as $evaluation) {
            $input = [];
            foreach (e3_criteria() as $criterion) {
                $input[$criterion['key']] = (string) ($evaluation[$criterion['key']] ?? '');
            }
            $validation = e3_validate_scores($input);
            if ($validation['errors'] || abs($validation['total'] - (float) $evaluation['total_score']) > 0.005) {
                $complete = false;
                break;
            }
            $scoreTotal += (float) $evaluation['total_score'];
        }
        if ($complete) {
            $calculated = round($scoreTotal / 3, 2);
        }
    }
    return [
        'assignments' => $assignments,
        'evaluations' => $evaluations,
        'complete' => $complete,
        'calculated_score' => $calculated,
        'chairperson_id' => $chairpersonId,
    ];
}

function e4_proposal_data(PDO $pdo, array $project): array
{
    $projectId = (int)($project['id'] ?? $project['project_id'] ?? 0);
    $submissionId = (int)($project['proposal_verdict_submission_id'] ?? 0);
    $evaluations = [];
    $calculatedScore = null;
    if ($projectId > 0 && $submissionId > 0) {
        $consolidated = proposal_consolidated($pdo, $projectId, $submissionId);
        $evaluations = $consolidated['evaluations'];
        $calculatedScore = $consolidated['calculated_score'];
        $names = proposal_evaluator_names($pdo, $evaluations);
        foreach ($evaluations as &$evaluation) {
            $evaluation['evaluator_name'] = $names[(int)$evaluation['evaluator_id']] ?? 'Assigned evaluator';
            $evaluation['criterion_details'] = [];
            foreach (proposal_criteria() as $code => $criterion) {
                $evaluation['criterion_details'][$code] = [
                    'label' => $criterion['label'],
                    'score' => (float)$evaluation[$criterion['key']],
                    'maximum' => (float)$criterion['maximum'],
                    'comment' => trim((string)($evaluation[$criterion['comment_key']] ?? '')),
                ];
            }
        }
        unset($evaluation);
    }

    return [
        'submission_id' => $submissionId > 0 ? $submissionId : null,
        'official_score' => is_numeric($project['proposal_official_score'] ?? null) ? (float)$project['proposal_official_score'] : null,
        'calculated_score' => $calculatedScore,
        'evaluations' => $evaluations,
    ];
}

function e4_pdf_evaluator_detail_pages(array $proposalDetails, array $panel): string
{
    $escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    $html = '';
    foreach ($proposalDetails['evaluations'] ?? [] as $evaluation) {
        $html .= '<div class="page"><h2>SUPPLEMENT — PROPOSAL EVALUATOR SCORE AND COMMENTS</h2>'
            .'<p><strong>Evaluator:</strong> '.$escape($evaluation['evaluator_name'] ?? 'Assigned evaluator')
            .' &nbsp; <strong>Total:</strong> '.number_format((float)$evaluation['total_score'], 2).' / 100</p>'
            .'<p><strong>Official Proposal Evaluation Score:</strong> '
            .($proposalDetails['official_score'] !== null ? number_format((float)$proposalDetails['official_score'], 2).' / 100' : 'Not available')
            .' (reference only; not part of the Final Hearing verdict).</p>'
            .'<table><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody>';
        foreach ($evaluation['criterion_details'] as $code => $detail) {
            $comment = trim((string)$detail['comment']);
            $html .= '<tr><td>'.$escape($code).'</td><td>'.$escape($detail['label']).'</td><td>'
                .number_format((float)$detail['score'], 2).' / '.number_format((float)$detail['maximum'], 2)
                .'</td><td>'.nl2br($escape($comment !== '' ? $comment : 'No comment recorded.')).'</td></tr>';
        }
        $html .= '</tbody></table><p><strong>Overall comments:</strong><br>'
            .nl2br($escape(trim((string)($evaluation['overall_comments'] ?? '')) ?: 'No comment recorded.'))
            .'</p><p><strong>Recommendations:</strong><br>'
            .nl2br($escape(trim((string)($evaluation['recommendations'] ?? '')) ?: 'No recommendations recorded.'))
            .'</p><p><strong>Required revisions:</strong><br>'
            .nl2br($escape(trim((string)($evaluation['required_revisions'] ?? '')) ?: 'No revisions recorded.'))
            .'</p></div>';
    }
    foreach ($panel['evaluations'] ?? [] as $evaluation) {
        $html .= '<div class="page"><h2>SUPPLEMENT — FINAL HEARING E3 EVALUATOR SCORE AND COMMENTS</h2>'
            .'<p><strong>Evaluator:</strong> '.$escape($evaluation['full_name']).' &nbsp; <strong>Total:</strong> '
            .number_format((float)$evaluation['total_score'], 2).' / 100</p>'
            .'<table><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody>';
        foreach ($evaluation['criterion_details'] as $code => $detail) {
            $comment = trim((string)$detail['comment']);
            $html .= '<tr><td>'.$escape($code).'</td><td>'.$escape($detail['label']).'</td><td>'
                .number_format((float)$detail['score'], 2).' / '.number_format((float)$detail['maximum'], 2)
                .'</td><td>'.nl2br($escape($comment !== '' ? $comment : 'No comment recorded.')).'</td></tr>';
        }
        $html .= '</tbody></table><p><strong>General comments:</strong><br>'
            .nl2br($escape(trim((string)($evaluation['remarks'] ?? '')) ?: 'No comment recorded.'))
            .'</p><p><strong>Revisions:</strong><br>'
            .nl2br($escape(trim((string)($evaluation['revisions'] ?? '')) ?: 'No revisions recorded.'))
            .'</p></div>';
    }
    return $html;
}

function e4_consolidated_revisions(array $evaluations): string
{
    $items = [];
    foreach ($evaluations as $evaluation) {
        $name = trim((string)($evaluation['full_name'] ?? 'Evaluator'));
        $rawRevisions = trim((string)($evaluation['revisions'] ?? ''));
        foreach (preg_split('/\R/u', $rawRevisions) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(.+?)\s+—\s+(.*)$/u', $line, $matches)) {
                $code = trim($matches[1]);
                $comment = trim($matches[2]);
            } else {
                $code = 'Uncoded feedback';
                $comment = $line;
            }
            $key = strtolower($code . "\0" . $comment);
            if (!isset($items[$key])) {
                $items[$key] = ['code' => $code, 'comment' => $comment, 'sources' => []];
            }
            $items[$key]['sources'][$name] = true;
        }
        $remarks = trim((string)($evaluation['remarks'] ?? ''));
        if ($remarks !== '') {
            $key = strtolower('General' . "\0" . $remarks);
            if (!isset($items[$key])) {
                $items[$key] = ['code' => 'General', 'comment' => $remarks, 'sources' => []];
            }
            $items[$key]['sources'][$name] = true;
        }
    }

    $lines = [];
    foreach ($items as $item) {
        $lines[] = $item['code'] . ' — ' . $item['comment'] . ' [Source: ' . implode(', ', array_keys($item['sources'])) . ']';
    }
    return implode("\n", $lines);
}

function e4_authorized_chairperson(PDO $pdo, int $projectId, int $finalSubmissionId, int $chairpersonId): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*), COUNT(DISTINCT assigned_by)
         FROM final_defense_evaluator_assignments
         WHERE project_id=? AND final_submission_id=?'
    );
    $stmt->execute([$projectId, $finalSubmissionId]);
    [$count, $assignerCount] = array_values($stmt->fetch(PDO::FETCH_NUM) ?: [0, 0]);
    if ((int) $count !== 3 || (int) $assignerCount !== 1) {
        return false;
    }
    $stmt = $pdo->prepare(
        'SELECT assigned_by FROM final_defense_evaluator_assignments
         WHERE project_id=? AND final_submission_id=? LIMIT 1'
    );
    $stmt->execute([$projectId, $finalSubmissionId]);
    return (int) $stmt->fetchColumn() === $chairpersonId;
}

function e4_release_validation(
    array $panel,
    array $gate,
    array $hearing,
    array $revisions,
    array $signatures,
    float $finalScore,
    string $reason,
    string $authority
): array {
    $errors = [];
    if (empty($panel['complete']) || !isset($panel['calculated_score'])) {
        $errors[] = 'All three complete, submitted CEIT-UR-E3 evaluations are required.';
    }
    if (!is_finite($finalScore) || $finalScore < 0 || $finalScore > 100) {
        $errors[] = 'Final score must be from 0 to 100.';
    }
    foreach (e4_gate_requirements() as $key => $label) {
        if (empty($gate[$key])) {
            $errors[] = 'Confirm the gate-check requirement: ' . $label . '.';
        }
    }
    foreach (['venue', 'actual_start', 'actual_end'] as $key) {
        if (trim((string) ($gate[$key] ?? '')) === '') {
            $errors[] = 'Venue and actual hearing start/end are required.';
            break;
        }
    }
    if (!e4_gate_times_valid($gate)) {
        $errors[] = 'Enter a valid actual start and end time; the end must be later than the start.';
    }
    foreach (['pack_version', 'private_start', 'private_end', 'adviser_withdrawal_return', 'recorder_minutes', 'essential_outcome', 'basis', 'selected_evidence', 'member_qa_record', 'public_summary'] as $key) {
        if (trim((string) ($hearing[$key] ?? '')) === '') {
            $errors[] = 'Complete the hearing record, including the student-visible non-confidential evidence summary.';
            break;
        }
    }
    foreach (['proponent_1', 'proponent_2', 'adviser', 'chairperson', 'member_1', 'member_2'] as $key) {
        if (trim((string) ($signatures[$key] ?? '')) === '') {
            $errors[] = 'Enter all required Part 5 signatory names.';
            break;
        }
    }
    foreach (['proponent_1_date', 'proponent_2_date', 'adviser_date', 'chairperson_date', 'member_1_date', 'member_2_date'] as $key) {
        $date = trim((string) ($signatures[$key] ?? ''));
        $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $date) {
            $errors[] = 'Enter the date for each Part 5 signatory.';
            break;
        }
    }
    if ($finalScore >= 60 && $finalScore < 95 && (trim((string) ($revisions['items'] ?? '')) === '' || trim((string) ($revisions['routing'] ?? '')) === '')) {
        $errors[] = 'Record required revisions or corrections and their routing for this verdict band.';
    }
    if (abs($finalScore - (float) ($panel['calculated_score'] ?? 0)) > 0.009 && ($reason === '' || $authority === '')) {
        $errors[] = 'A permitted band departure requires an authority and reason.';
    }
    return array_values(array_unique($errors));
}
