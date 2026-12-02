<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/student_auth.php';
require_once __DIR__ . '/../php/fuzzy_engine.php';
require_once __DIR__ . '/../php/proposal_evaluation.php';
require_once __DIR__ . '/../php/e3.php';
require_once __DIR__ . '/../php/submissions.php';
require_once __DIR__ . '/../php/proposal_revisions.php';

$user = require_approved_student($pdo);
$studentId = (int) $user['id'];
$projectStmt = $pdo->prepare('SELECT * FROM projects WHERE student_id = ? LIMIT 1');
$projectStmt->execute([$studentId]);
$project = $projectStmt->fetch(PDO::FETCH_ASSOC) ?: null;
$submissions = [];
$proposalSubmission = null;
$finalSubmission = null;
$tableReady = true;
$proposalEvaluations = [];
$finalEvaluations = [];
$finalVerdict = null;
$finalConsolidated = null;
$finalPanel = null;
$finalComputedResultReady = false;
$finalEvaluatorNames = [];
$proposalPanelTotal = null;
$proposalPercentage = null;
$proposalRecommendation = null;
$proposalPanel = null;
$proposalEvaluatorNames = [];
$revisionCycle = null;
$revisionSummary = null;
$revisionSubmission = null;
$revisionAccepted = false;
$majorRevisionRequired = false;
$revisionUploadState = 'not_required';
$revisionSchemaReady = false;
$revisionNumbersBySubmission = [];
$proposalCriteria = proposal_criteria();
$formatDate = static fn($date) => $date ? date('M d, Y g:i A', strtotime($date)) : 'Not set';
$storage = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'submissions' . DIRECTORY_SEPARATOR;

if ($project) {
    try {
        $submissionsStmt = $pdo->prepare('SELECT * FROM student_submissions WHERE student_id = ? ORDER BY id DESC');
        $submissionsStmt->execute([$studentId]);
        $submissions = $submissionsStmt->fetchAll(PDO::FETCH_ASSOC);
        $proposalSubmission = latest_stage_submission($pdo, (int) $project['id'], 'proposal');
        $finalSubmission = latest_stage_submission($pdo, (int) $project['id'], 'final');
    } catch (PDOException $exception) {
        $tableReady = false;
        error_log('[student submissions] Stage submission records are unavailable: ' . $exception->getMessage());
    }

    if ($proposalSubmission && proposal_evaluation_schema_available($pdo)) {
        try {
            $proposalPanel = proposal_panel_completion($pdo, (int) $project['id'], (int) $proposalSubmission['id']);
            if ($proposalPanel['ready']) {
                $consolidated = $proposalPanel['consolidated'];
                $proposalEvaluations = $consolidated['evaluations'];
                $proposalPanelTotal = $consolidated['calculated_score'];
                $proposalPercentage = $consolidated['calculated_score'];
                $proposalRecommendation = $consolidated['recommendation'];
                $proposalEvaluatorNames = proposal_evaluator_names($pdo, $proposalEvaluations);
            }
        } catch (Throwable $exception) {
            error_log('[student proposal] Panel proposal result could not be loaded: ' . $exception->getMessage());
        }
    }
    $revisionSchemaReady = proposal_revision_schema_available($pdo);
    if ($revisionSchemaReady) {
        $revisionCycle = proposal_revision_cycle($pdo, (int) $project['id']);
        if ($revisionCycle) $revisionSummary = proposal_revision_review_summary($pdo, (int) $revisionCycle['id']);
        $revisionHistoryStmt = $pdo->prepare('SELECT revision_submission_id, revision_number FROM proposal_revision_cycles WHERE project_id=?');
        $revisionHistoryStmt->execute([(int) $project['id']]);
        foreach ($revisionHistoryStmt->fetchAll(PDO::FETCH_ASSOC) as $revisionRow) $revisionNumbersBySubmission[(int) $revisionRow['revision_submission_id']] = (int) $revisionRow['revision_number'];
        if ($revisionCycle) {
            $revisionSubmissionStmt = $pdo->prepare('SELECT * FROM student_submissions WHERE id=? AND project_id=? AND student_id=? AND stage=\'proposal\' LIMIT 1');
            $revisionSubmissionStmt->execute([(int) $revisionCycle['revision_submission_id'], (int) $project['id'], $studentId]);
            $revisionSubmission = $revisionSubmissionStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
    }
    if ($revisionCycle && $proposalRecommendation === null && proposal_evaluation_schema_available($pdo)) {
        $originalPanel = proposal_panel_completion($pdo, (int) $project['id'], (int) $revisionCycle['original_submission_id']);
        if ($originalPanel['ready']) {
            $proposalPanel = $originalPanel;
            $consolidated = $originalPanel['consolidated'];
            $proposalEvaluations = $consolidated['evaluations'];
            $proposalPanelTotal = $consolidated['calculated_score'];
            $proposalPercentage = $consolidated['calculated_score'];
            $proposalRecommendation = $consolidated['recommendation'];
            $proposalEvaluatorNames = proposal_evaluator_names($pdo, $proposalEvaluations);
        }
    }
    $originalMajorRevision = (bool) ($proposalRecommendation && proposal_is_major_revision($proposalRecommendation));
    $revisionUploadState = proposal_revision_upload_state(
        $originalMajorRevision,
        $revisionSchemaReady,
        $revisionCycle,
        $revisionSummary
    );
    $revisionAccepted = proposal_revision_is_fully_accepted($revisionCycle, $revisionSummary)
        && $revisionSubmission !== null;
    if ($revisionAccepted && (int) ($project['proposal_revision_accepted_submission_id'] ?? 0) !== (int) $revisionSubmission['id']) {
        try {
            proposal_revision_sync_accepted_submission($pdo, (int) $project['id'], (int) $revisionSubmission['id']);
            $project['proposal_revision_accepted_submission_id'] = (int) $revisionSubmission['id'];
            $proposalSubmission = $revisionSubmission;
        } catch (Throwable $exception) {
            error_log('[student proposal] Accepted revision synchronization failed: ' . $exception->getMessage());
        }
    }

    $finalVerdictStmt = $pdo->prepare('SELECT * FROM e3_final_verdicts WHERE project_id = ? AND final_submission_id = ? AND published_at IS NOT NULL ORDER BY id DESC LIMIT 1');
    $finalVerdictStmt->execute([(int) $project['id'], (int) ($finalSubmission['id'] ?? 0)]);
    $candidateFinalVerdict = $finalVerdictStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($candidateFinalVerdict && $finalSubmission) {
        $finalVerdict = $candidateFinalVerdict;
    }
    if ($finalSubmission && final_defense_assignment_schema_available($pdo)) {
        $finalPanel = e3_final_defense_panel_completion($pdo, (int) $project['id'], (int) $finalSubmission['id']);
        $finalComputedResultReady = $finalPanel['ready'];
        if ($finalComputedResultReady) {
            $finalConsolidated = $finalPanel['consolidated'];
            $finalEvaluations = $finalConsolidated['evaluations'];
            $finalEvaluatorStmt = $pdo->prepare('SELECT full_name FROM users WHERE id = ? LIMIT 1');
            foreach ($finalEvaluations as $finalEvaluation) {
                $evaluatorId = (int) ($finalEvaluation['evaluator_id'] ?? 0);
                if ($evaluatorId <= 0 || isset($finalEvaluatorNames[$evaluatorId])) continue;
                $finalEvaluatorStmt->execute([$evaluatorId]);
                $finalEvaluatorNames[$evaluatorId] = (string) ($finalEvaluatorStmt->fetchColumn() ?: 'Final Hearing evaluator');
            }
        }
    }
}

$finalEvaluationStarted = false;
if ($finalSubmission) {
    try {
        $finalEvaluationStateStmt = $pdo->prepare('SELECT COUNT(*) FROM e3_evaluations WHERE project_id=? AND final_submission_id=?');
        $finalEvaluationStateStmt->execute([(int) $project['id'], (int) $finalSubmission['id']]);
        $finalEvaluationStarted = (int) $finalEvaluationStateStmt->fetchColumn() > 0;
    } catch (Throwable $exception) {
        error_log('[student final defense] Final evaluation state could not be loaded: ' . $exception->getMessage());
    }
}

$latestProposalStatus = stage_submission_status_label($proposalSubmission);
$latestFinalStatus = stage_submission_status_label($finalSubmission);
$finalUnlocked = $project && proposal_allows_final_submission($project, $proposalSubmission);
$proposalStageCompleted = $finalUnlocked;
$majorRevisionRequired = !$proposalStageCompleted && ($originalMajorRevision
    || ($revisionCycle && in_array($revisionCycle['status'], ['pending_panel_review', 'returned'], true)));
$proposalUploadAllowed = $majorRevisionRequired
    ? $revisionUploadState === 'allowed'
    : (!$proposalSubmission || empty($proposalSubmission['stored_filename'])
        || in_array($proposalSubmission['status'], ['revision_required', 'revision_requested'], true));
$finalUploadAllowed = $finalUnlocked && (!$finalSubmission || in_array($finalSubmission['status'], ['revision_required', 'revision_requested'], true));
$finalDefenseState = !$finalUnlocked
    ? ['label' => 'Locked', 'class' => 'muted', 'message' => 'Final Defense becomes available after the Proposal Stage is completed.']
    : (!$finalSubmission
        ? ['label' => 'Available', 'class' => 'success', 'message' => 'Proposal stage is complete. You can submit your Final Paper and Project for the Final Defense.']
        : ($finalComputedResultReady && !$finalVerdict
            ? ['label' => 'Evaluation Complete', 'class' => 'success', 'message' => 'All assigned Final Hearing evaluators submitted their evaluations. Your computed panel result is available while the IT Chairperson reviews the official verdict.']
            : match ((string) $finalSubmission['status']) {
            'submitted' => ['label' => 'Submitted', 'class' => 'info', 'message' => 'Your Final Defense submission is waiting for IT Chairperson review and evaluator assignment.'],
            'under_evaluation' => $finalEvaluationStarted
                ? ['label' => 'Under Review', 'class' => 'warning', 'message' => 'Final Hearing evaluators are reviewing your Final Defense submission.']
                : ['label' => 'Evaluators Assigned', 'class' => 'info', 'message' => 'The IT Chairperson assigned Final Hearing evaluators. Your submission is awaiting their review.'],
            'accepted' => ['label' => 'Accepted', 'class' => 'success', 'message' => 'Your Final Defense result has been accepted.'],
            'revision_required', 'revision_requested' => ['label' => 'Revision Required', 'class' => 'warning', 'message' => 'The IT Chairperson requested a revised Final Defense submission.'],
            default => ['label' => $latestFinalStatus, 'class' => 'info', 'message' => 'Your Final Defense submission is being processed.'],
        }));
$latestFinalStatus = $finalDefenseState['label'];
$displayName = $user['full_name'] ?? 'Student';
$initial = strtoupper(substr($displayName, 0, 1));
$uploadMessages = [
    'proposal' => 'Proposal Paper submitted successfully.',
    'final' => 'Final Defense submission recorded successfully.',
    'invalid_pdf' => 'Only valid PDF files up to 10 MB are accepted.',
    'storage_failed' => 'The paper could not be stored. Please contact the administrator.',
    'save_failed' => 'The paper could not be recorded. Please contact the administrator.',
    'no_project' => 'A project record is required before submitting a paper.',
    'invalid_request' => 'The submission request could not be verified.',
    'final_locked' => 'The Final Paper stays locked until the IT Chairperson approves the proposal and accepts any required revisions.',
    'submission_locked' => 'This paper cannot be replaced while it is under evaluation or awaiting an official decision.',
    'revision_schema_required' => 'Proposal revision setup is not installed yet. Ask an administrator to apply migration 023 before submitting a revision.',
    'revision_pending' => 'Your revised proposal is still being reviewed by the original panel. Another revision cannot be submitted yet.',
    'revision_accepted' => 'This proposal revision was accepted. Continue with the Final Paper stage when it becomes available.',
    'missing_submission' => 'Choose a PDF paper to submit.',
    'missing_project_title' => 'Enter the project title so the Chairperson can identify the project.',
    'invalid_drive_link' => 'Use a valid Google Drive link.',
    'invalid_github_link' => 'Use a valid GitHub link.',
    'invalid_other_link' => 'Use a valid HTTP or HTTPS project link.',
    'invalid_link' => 'Use a valid Google Drive or GitHub link.',
    'invalid_project_resource_link' => 'Use a valid HTTP or HTTPS Project Resource Link.',
];
$messageKey = isset($_GET['uploaded']) ? (string) $_GET['uploaded'] : (string) ($_GET['error'] ?? '');
$mainStatus = !$project ? 'Project Not Registered' : ($proposalSubmission ? $latestProposalStatus : 'Not Submitted');
$mainStatusClass = in_array($mainStatus, ['Approved', 'Accepted'], true) ? 'success' : (in_array($mainStatus, ['Revision Required', 'Under Evaluation'], true) || !$finalUnlocked ? 'warning' : 'info');
$panelStatusLabel = $proposalPercentage === null
    ? 'Pending Panel Evaluation'
    : 'Completed';
$revisionProgressStep = match ($revisionUploadState) {
    'pending' => 3,
    'accepted', 'returned' => 4,
    'allowed' => $revisionCycle ? 2 : 1,
    default => 1,
};
$revisionProgressLabel = match ($revisionUploadState) {
    'pending' => 'Pending Panel Re-evaluation',
    'accepted' => 'Revision Accepted',
    'returned' => 'Revision Returned',
    'allowed' => $revisionCycle ? 'Submit Revised Proposal' : 'Major Revision Required',
    'schema_required' => 'Revision Setup Required',
    default => 'Major Revision Required',
};
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Project Submission - Capstone Evaluation System - Student Portal</title>
  <link rel="stylesheet" href="../assets/style.css?v=20261202-student-sidebar">
  <link rel="stylesheet" href="proposal-results.css?v=20261127-final-defense-results">
  <link rel="stylesheet" href="final-defense.css?v=20261126">
  <link rel="stylesheet" href="student-portal-theme.css?v=20261203">
  <link rel="stylesheet" href="proposal-workspace.css?v=20261203">
  <link rel="icon" type="image/png" href="../favicon.png?v=20261016">
</head>
<body class="student-portal">
<div class="student-shell">
  <?php require __DIR__ . '/sidebar.php'; ?>
  <main class="student-main">
    <header class="student-topbar">
      <div><span class="eyebrow">CAPSTONE EVALUATION SYSTEM</span><strong>Student Portal</strong></div>
      <div class="student-account"><span class="student-avatar"><?=esc($initial)?></span><span><strong><?=esc($displayName)?></strong><small>Student</small></span></div>
    </header>
    <div class="student-content">
      <div class="proposal-page">
        <div class="student-page-heading">
          <div><h1><span class="proposal-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M6 3h8l4 4v7M14 3v5h5M6 3v18h7M16 20v-6m-3 3 3-3 3 3"/></svg></span>Project Submission</h1><p>Submit each paper on your registered capstone project and track its official review.</p></div>
          <span class="status-pill <?=$mainStatusClass?>">● <?=esc($mainStatus)?></span>
        </div>

        <?php if ($messageKey && isset($uploadMessages[$messageKey])): ?>
          <div class="student-upload-message <?=isset($_GET['uploaded']) ? 'success' : 'error'?>" role="status"><?=esc($uploadMessages[$messageKey])?></div>
        <?php endif; ?>

        <?php if ($project && $proposalPercentage !== null): ?>
          <section class="proposal-result-dashboard" aria-labelledby="proposal-results-heading">
            <div class="proposal-result-heading">
              <div><span class="eyebrow">PROPOSAL EVALUATION RESULTS</span><h2 id="proposal-results-heading">Proposal Evaluation Results</h2><p>Panel evaluation and revision review for your capstone proposal.</p></div>
              <span class="proposal-result-score"><?=number_format((float) $proposalPanelTotal, 2)?> <small>/ 100</small></span>
            </div>
            <div class="proposal-result-metrics">
              <div><span class="proposal-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M8 12l2 2 5-5"/></svg></span><small>Consolidated Score</small><strong><?=number_format((float) $proposalPanelTotal, 2)?> / 100</strong></div>
              <div class="is-blue"><span class="proposal-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m7 4 8 0M7 4l7 8-7 8h8"/></svg></span><small>Fuzzy Linguistic Rating</small><strong><?=esc($proposalRecommendation['fuzzy']['rating'])?></strong></div>
              <div><span class="proposal-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/></svg></span><small>Defuzzified Output</small><strong><?=number_format((float) $proposalRecommendation['fuzzy']['defuzz'], 2)?> / 100</strong></div>
              <div class="is-green"><span class="proposal-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 10v10H4V10h3Zm0 9h10l2-8h-6l1-6c0-2-2-3-3-1l-4 6"/></svg></span><small>Panel Recommendation</small><strong><?=esc($proposalRecommendation['label'])?></strong></div>
              <div><span class="proposal-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m3 8 9-5 9 5-9 5-9-5Zm0 4 9 5 9-5M3 16l9 5 9-5"/></svg></span><small>Panel Evaluation Status</small><strong><?=esc($panelStatusLabel)?></strong><span><?=esc((string) ($proposalPanel['submitted_count'] ?? 0))?> of <?=esc((string) ($proposalPanel['assigned_count'] ?? 0))?> evaluators submitted</span></div>
            </div>

            <?php if ($revisionAccepted || (!$proposalStageCompleted && ($majorRevisionRequired || $revisionCycle))): ?>
              <div class="major-revision-notice <?= $revisionAccepted ? 'is-accepted' : '' ?>" role="status"><span aria-hidden="true"><?= $revisionAccepted ? '✓' : '!' ?></span><div><h3><?= $revisionAccepted ? 'Revision Accepted' : 'Major Revision Required' ?></h3><p><?= $revisionAccepted ? 'Every original panel evaluator accepted your revised proposal. The Proposal Stage is complete and you may continue to Final Defense submission.' : 'Address the original panel\'s comments, recommendations, and required revisions. Your revised proposal will return to the same panel for re-evaluation.' ?></p></div></div>
              <ol class="revision-progress" aria-label="Revision workflow progress">
                <?php $steps = [1 => ['Major Revision Required', 'Review panel feedback'], 2 => ['Submit Revised Proposal', 'Upload your revised document'], 3 => ['Pending Panel Re-evaluation', 'Original panel is reviewing'], 4 => ['Revision Accepted or Returned', 'Panel decision recorded']]; ?>
                <?php foreach ($steps as $number => [$title, $detail]): $complete = $revisionAccepted || $number < $revisionProgressStep; ?><li class="<?= $complete ? 'is-complete' : ($number === $revisionProgressStep ? 'is-current' : '')?>"><span><?= $complete ? '✓' : $number ?></span><div><strong><?=esc($title)?></strong><small><?=esc($detail)?></small></div></li><?php endforeach; ?>
              </ol>
              <p class="revision-current-state"><strong>Current status:</strong> <?=esc($revisionProgressLabel)?><?php if ($revisionSummary): ?> · <?=esc((string) $revisionSummary['accepted_count'])?> accepted, <?=esc((string) $revisionSummary['pending_count'])?> pending, <?=esc((string) $revisionSummary['returned_count'])?> returned<?php endif; ?></p>

              <?php if ($revisionAccepted && $revisionSubmission): ?>
                <div class="revision-workspace revision-accepted-workspace">
                  <section class="revision-upload-card revision-accepted-card" aria-labelledby="accepted-revision-heading">
                    <div class="revision-card-heading"><span aria-hidden="true">✓</span><div><h3 id="accepted-revision-heading">Revised Proposal <em>(Accepted)</em></h3><p>Your submitted revised proposal has been reviewed and accepted.</p></div></div>
                    <div class="accepted-revision-file">
                      <span class="accepted-revision-file-mark" aria-hidden="true">PDF</span>
                      <div><strong><?=esc($revisionSubmission['original_filename'])?></strong><small>Submitted <?=esc($formatDate($revisionSubmission['created_at']))?> · <b>Accepted</b></small></div>
                      <?php if (!empty($revisionSubmission['stored_filename'])): ?><a class="btn ghost" href="view_submission.php?id=<?=esc($revisionSubmission['id'])?>" target="_blank" rel="noopener">View PDF</a><?php elseif (!empty($revisionSubmission['submission_url'])): ?><a class="btn ghost" href="<?=esc($revisionSubmission['submission_url'])?>" target="_blank" rel="noopener">Open Link</a><?php endif; ?>
                    </div>
                  </section>
                  <aside class="revision-information-card revision-next-step"><span aria-hidden="true">i</span><div><h3>Next Step</h3><p>Your Proposal Stage is complete. You can now prepare and submit your Final Paper and Project for the Final Defense.</p></div></aside>
                </div>
              <?php else: ?>
              <div class="revision-workspace">
                <section class="revision-upload-card" aria-labelledby="revision-upload-heading">
                  <div class="revision-card-heading"><span aria-hidden="true">⇧</span><div><h3 id="revision-upload-heading">Submit Revised Proposal</h3><p>Upload a PDF that addresses the panel comments and required revisions.</p></div></div>
                  <?php if ($proposalUploadAllowed): ?>
                    <form class="revision-submission-form" method="post" action="submit_proposal.php" enctype="multipart/form-data">
                      <input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
                      <input type="hidden" name="stage" value="proposal">
                      <input type="hidden" name="project_title" value="<?=esc($project['title'])?>">
                      <label class="revision-file-dropzone" for="revision-file" data-dropzone>
                        <span class="revision-file-icon" aria-hidden="true">⇧</span><strong>Drag and drop your revised proposal here</strong><small>or choose a PDF from your device</small>
                        <input id="revision-file" name="proposal" type="file" accept="application/pdf" required data-revision-file>
                        <em data-revision-file-name>No file selected</em><i>PDF only · Maximum 10 MB</i>
                      </label>
                      <div class="revision-resource-fields"><strong>Updated Project Resource Links</strong><p>Update the links if revised files or source materials changed.</p>
                        <label for="revision-drive">Google Drive</label><input id="revision-drive" name="google_drive_url" type="url" value="<?=esc($project['google_drive_url'] ?? '')?>" placeholder="https://drive.google.com/...">
                        <label for="revision-github">GitHub</label><input id="revision-github" name="github_url" type="url" value="<?=esc($project['github_url'] ?? '')?>" placeholder="https://github.com/...">
                        <label for="revision-other">Other resource link</label><input id="revision-other" name="other_project_url" type="url" maxlength="1000" value="<?=esc($project['other_project_url'] ?? '')?>" placeholder="https://example.com/...">
                      </div>
                      <button class="btn primary revision-submit" type="submit">Submit Revised Proposal</button>
                    </form>
                  <?php else: ?>
                    <div class="revision-upload-state"><strong><?=esc($revisionProgressLabel)?></strong><p><?=esc(match ($revisionUploadState) {
                      'pending' => 'The original assigned panel is reviewing the current revision. A new upload becomes available only after the panel completes its decision.',
                      'accepted' => 'The panel accepted the revision. No further proposal upload is needed; proceed to the Final Paper stage when it is unlocked.',
                      'schema_required' => 'Revision setup is pending. An administrator must apply migration 023 before a revised proposal can be recorded.',
                      default => 'A revised proposal cannot be submitted at this time.',
                    })?></p></div>
                  <?php endif; ?>
                </section>
                <aside class="revision-information-card"><span aria-hidden="true">i</span><div><h3>Important</h3><p>Your revised proposal will be sent to your original assigned panel evaluators for re-evaluation. You will be notified once all evaluators have submitted their review.</p></div></aside>
              </div>
              <?php endif; ?>
            <?php endif; ?>

            <details class="panel-feedback-disclosure" <?= ($majorRevisionRequired || $revisionAccepted) ? 'open' : '' ?>><summary><span class="proposal-feedback-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 4h16v13H9l-5 4V4Zm4 5h8M8 13h6"/></svg></span> Panel Comments &amp; Decision</summary><div class="panel-feedback-list">
              <?php foreach ($proposalEvaluations as $evaluation): $evaluatorName = $proposalEvaluatorNames[(int) $evaluation['evaluator_id']] ?? 'Panel evaluator'; ?>
                <article class="panel-feedback-card"><header><div><span class="panel-avatar" aria-hidden="true">●</span><strong><?=esc($evaluatorName)?></strong><small>Panel evaluator</small></div><b><?=number_format((float) $evaluation['total_score'], 2)?> / 100</b></header>
                  <?php if (trim((string) ($evaluation['overall_comments'] ?? '')) !== ''): ?><p><strong>Comments:</strong> <?=nl2br(esc($evaluation['overall_comments']))?></p><?php endif; ?>
                  <?php if (trim((string) ($evaluation['recommendations'] ?? '')) !== ''): ?><p><strong>Recommendations:</strong> <?=nl2br(esc($evaluation['recommendations']))?></p><?php endif; ?>
                  <?php if (trim((string) ($evaluation['required_revisions'] ?? '')) !== ''): ?><p class="required-revisions"><strong>Required revisions:</strong> <?=nl2br(esc($evaluation['required_revisions']))?></p><?php endif; ?>
                  <?php foreach ($proposalCriteria as $code => $criterion): $comment = trim((string) ($evaluation[$criterion['comment_key']] ?? '')); ?><?php if ($comment !== ''): ?><p class="criterion-comment"><strong><?=esc($code)?> · <?=esc($criterion['label'])?>:</strong> <?=nl2br(esc($comment))?></p><?php endif; ?><?php endforeach; ?>
                </article>
              <?php endforeach; ?>
              <?php if ($revisionSummary): ?>
                <?php foreach ($revisionSummary['reviews'] as $review): if (($review['decision'] ?? 'pending') !== 'pending'): ?>
                  <article class="panel-feedback-card revision-decision-feedback"><header><div><span class="panel-avatar" aria-hidden="true">✓</span><strong><?=esc($review['full_name'])?></strong><small>Revision decision</small></div><b class="revision-decision-pill <?=esc($review['decision'])?>"><?=esc($review['decision'] === 'accepted' ? 'Revision Accepted' : 'Returned for Further Corrections')?></b></header><?php if (trim((string) ($review['comments'] ?? '')) !== ''): ?><p><strong>Evaluator feedback:</strong> <?=nl2br(esc($review['comments']))?></p><?php endif; ?><?php if (!empty($review['submitted_at'])): ?><p class="revision-decision-date">Decision recorded <?=esc($formatDate($review['submitted_at']))?></p><?php endif; ?></article>
                <?php endif; endforeach; ?>
              <?php endif; ?>
            </div></details>
          </section>
        <?php endif; ?>

        <section class="portal-panel">
          <div class="proposal-context"><div><span class="eyebrow">REGISTERED PROJECT</span><strong><?=esc($project['title'] ?? 'No project registered yet')?></strong><?php if (!empty($project['code'])): ?><small class="proposal-project-code">Project code: <?=esc($project['code'])?></small><?php endif; ?></div><span class="proposal-context-mark" aria-hidden="true">01</span></div>
          <?php if (!$project): ?>
            <div class="empty-state"><strong>Your papers will be available after your project is registered.</strong><br>The Chairperson or adviser must first link a capstone project to this student account.</div>
          <?php elseif (!$tableReady): ?>
            <div class="empty-state">Submission storage is not configured. Run the existing submission migrations and <code>sql/migrations/019_stage_submission_workflow.sql</code>.</div>
          <?php else: ?>
            <?php
              // Keep the timeline scoped to the submission being displayed. A
              // previous panel may be shown above as context for a revision.
              $timelineSubmissionId = (int) ($proposalSubmission['id'] ?? 0);
              $timelineIsRevision = $revisionCycle && $timelineSubmissionId > 0
                  && (int) ($revisionCycle['revision_submission_id'] ?? 0) === $timelineSubmissionId;
              $panelMatchesSubmission = $proposalPercentage !== null && $timelineSubmissionId > 0 && count($proposalEvaluations) > 0;
              foreach ($proposalEvaluations as $evaluation) {
                  if ((int) ($evaluation['proposal_submission_id'] ?? 0) !== $timelineSubmissionId) $panelMatchesSubmission = false;
              }
              $timelineCompleted = $timelineIsRevision ? $revisionAccepted : $panelMatchesSubmission;
              $proposalStarted = $timelineIsRevision
                  ? in_array((string) ($revisionCycle['status'] ?? ''), ['pending_panel_review', 'accepted', 'returned'], true)
                  : ($panelMatchesSubmission || (int) ($proposalPanel['submitted_count'] ?? 0) > 0 || in_array((string) ($proposalSubmission['status'] ?? ''), ['under_evaluation', 'evaluated', 'accepted', 'approved', 'revision_requested'], true));
              $completedDates = array_filter(array_column($proposalEvaluations, 'submitted_at'));
              $completedDate = $timelineIsRevision
                  ? ($revisionAccepted ? ($revisionCycle['completed_at'] ?? null) : null)
                  : ($panelMatchesSubmission && count($completedDates) === count($proposalEvaluations) ? max($completedDates) : null);
              $approvalDate = $proposalStageCompleted
                  ? ($revisionAccepted ? ($revisionCycle['completed_at'] ?? null) : ($project['proposal_confirmed_at'] ?? null))
                  : null;
              $completionPendingText = $timelineIsRevision && ($revisionCycle['status'] ?? '') === 'returned'
                  ? 'Corrections required' : 'Pending';
              $timelineItems = [
                  ['Submitted', (bool) $proposalSubmission, $proposalSubmission['created_at'] ?? null, 'Pending'],
                  ['Under Evaluation', $proposalStarted, null, 'Pending'],
                  ['Completed', $timelineCompleted, $completedDate, $completionPendingText],
                  ['Approved', (bool) $proposalStageCompleted, $approvalDate, 'Pending'],
              ];
            ?>
            <div class="proposal-timeline" aria-label="Proposal evaluation timeline"><span class="eyebrow">STAGE 1 &mdash; PROPOSAL EVALUATION</span><ol>
              <?php foreach ($timelineItems as [$timelineLabel, $timelineDone, $timelineDate, $timelinePendingText]): ?><li class="<?= $timelineDone ? 'is-complete' : 'is-pending' ?>"><span class="proposal-timeline-mark" aria-hidden="true"><?= $timelineDone ? '&#10003;' : '&#9675;' ?></span><span><strong><?=esc($timelineLabel)?></strong><small><?= $timelineDone ? ($timelineDate ? esc($formatDate($timelineDate)) : 'Recorded') : esc($timelinePendingText) ?></small></span></li><?php endforeach; ?>
            </ol></div>
            <div class="panel-heading">
              <div><span class="eyebrow">STAGE 1</span><h3>Proposal Paper Submission</h3></div>
              <span class="status-pill <?=in_array($latestProposalStatus, ['Approved', 'Accepted'], true) ? 'success' : (in_array($latestProposalStatus, ['Revision Required', 'Under Evaluation'], true) ? 'warning' : ($proposalSubmission ? 'info' : 'muted'))?>">● <?=esc($latestProposalStatus)?></span>
            </div>
            <?php if ($proposalSubmission): ?>
              <div class="current-submission">
                <div><strong><?=esc($proposalSubmission['original_filename'])?></strong><small>Proposal Paper · <?=esc($formatDate($proposalSubmission['created_at']))?> · <?=esc($latestProposalStatus)?></small></div>
                <?php if (!empty($proposalSubmission['stored_filename'])): ?><a class="btn ghost" href="view_submission.php?id=<?=esc($proposalSubmission['id'])?>" target="_blank" rel="noopener">View PDF</a><?php elseif (!empty($proposalSubmission['submission_url'])): ?><a class="btn ghost" href="<?=esc($proposalSubmission['submission_url'])?>" target="_blank" rel="noopener">Open Link</a><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($proposalUploadAllowed && !$majorRevisionRequired): ?>
              <form class="submission-form" method="post" action="submit_proposal.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
                <input type="hidden" name="stage" value="proposal">
                <div class="submission-title-field"><label for="proposal-title">Project title</label><input id="proposal-title" name="project_title" type="text" value="<?=esc($project['title'])?>" required></div>
                <div class="proposal-upload"><label for="proposal-file"><?=$majorRevisionRequired ? 'Revised Proposal PDF' : 'Proposal Paper PDF'?></label><div class="proposal-upload-surface"><span class="proposal-upload-icon" aria-hidden="true">↑</span><strong><?=$majorRevisionRequired ? 'Choose your revised proposal PDF' : 'Choose your proposal PDF'?></strong><span>PDF only · Maximum 10 MB</span><input id="proposal-file" name="proposal" type="file" accept="application/pdf" required></div></div>
                <fieldset class="proposal-resources">
                  <legend>Project resources</legend>
                  <div class="proposal-resource-row"><span class="proposal-resource-icon" aria-hidden="true">↗</span><div class="submission-resource-field"><label for="google-drive-url">Google Drive project link</label><input id="google-drive-url" name="google_drive_url" type="url" value="<?=esc($project['google_drive_url'] ?? '')?>" placeholder="https://drive.google.com/..."></div></div>
                  <div class="proposal-resource-row"><span class="proposal-resource-icon proposal-github-icon" aria-hidden="true">⌘</span><div class="submission-resource-field"><label for="github-url">GitHub project link</label><input id="github-url" name="github_url" type="url" value="<?=esc($project['github_url'] ?? '')?>" placeholder="https://github.com/..."></div></div>
                  <div class="proposal-resource-row"><span class="proposal-resource-icon" aria-hidden="true">↗</span><div class="submission-resource-field"><label for="other-project-url">Other project link</label><input id="other-project-url" name="other_project_url" type="url" maxlength="1000" value="<?=esc($project['other_project_url'] ?? '')?>" placeholder="https://example.com/..."></div></div>
                </fieldset>
                <div class="proposal-form-footer"><small><?=$majorRevisionRequired ? 'This revision will be sent to the original assigned panel evaluators for review.' : 'Upload a revised paper only after corrections are requested.'?></small><button class="btn primary" type="submit"><?=$proposalSubmission ? 'Upload Revised Proposal' : 'Submit Proposal Paper'?></button></div>
              </form>
            <?php elseif (!$majorRevisionRequired): ?>
              <p class="submission-help"><?php
                echo esc(match ($revisionUploadState) {
                    'schema_required' => 'Proposal revision setup is pending. An administrator must apply migration 023 before you can submit the required revision.',
                    'pending' => 'Your revised proposal is currently under panel re-evaluation. You can submit another version after the original panel completes this review.',
                    'accepted' => 'Your proposal revision has been accepted. Further proposal revisions are locked; continue with the Final Paper stage when it is available.',
                    default => 'A submitted proposal cannot be replaced while it is under evaluation or awaiting the Chairperson’s official decision.',
                });
              ?></p>
            <?php endif; ?>
            <?php if (!$proposalStageCompleted && !empty($project['proposal_required_revisions']) && !empty($project['proposal_confirmed_at'])): ?>
              <div class="proposal-student-revisions"><strong>Required Proposal Revisions</strong><p><?=nl2br(esc($project['proposal_required_revisions']))?></p></div>
            <?php endif; ?>

        </section>
        <section class="portal-panel">
            <div class="panel-heading" style="margin-top:24px">
              <div><span class="eyebrow">STAGE 2</span><h3>Final Defense Submission (Final Paper &amp; Project)</h3></div>
              <span class="status-pill <?=esc($finalDefenseState['class'])?>">● <?=esc($finalDefenseState['label'])?></span>
            </div>
            <div class="proposal-student-revisions <?= $finalDefenseState['class'] === 'success' ? 'final-defense-available' : '' ?>"><strong><?=esc($finalDefenseState['label'])?></strong><p><?=esc($finalDefenseState['message'])?></p></div>
            <?php if ($finalSubmission): ?>
              <?php if (!empty($finalSubmission['submission_url'])): ?><p class="submission-help">Project Resource Link: <a href="<?=esc($finalSubmission['submission_url'])?>" target="_blank" rel="noopener">Open submitted project resource</a></p><?php endif; ?>
              <div class="current-submission">
                <div><strong><?=esc($finalSubmission['original_filename'])?></strong><small>Final Defense · <?=esc($formatDate($finalSubmission['created_at']))?> · <?=esc($latestFinalStatus)?></small></div>
                <?php if (!empty($finalSubmission['stored_filename'])): ?><a class="btn ghost" href="view_submission.php?id=<?=esc($finalSubmission['id'])?>" target="_blank" rel="noopener">View PDF</a><?php endif; ?>
              </div>
            <?php endif; ?>
            <?php if ($finalUploadAllowed): ?>
              <form class="submission-form" method="post" action="submit_proposal.php" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
                <input type="hidden" name="stage" value="final">
                <div class="final-defense-layout">
                  <div class="final-defense-fields">
                    <div class="submission-title-field"><label>Registered Project Title</label><div class="current-submission"><strong><?=esc($project['title'])?></strong><small>This registered project will be included with your Final Defense submission.</small></div></div>
                    <div class="proposal-upload"><label for="final-file">Final Paper PDF</label><div class="proposal-upload-surface"><span class="proposal-upload-icon" aria-hidden="true">↑</span><strong>Choose your final paper PDF</strong><span>PDF only · Maximum 10 MB</span><input id="final-file" name="proposal" type="file" accept="application/pdf" required></div></div>
                    <div class="submission-title-field"><label for="final-project-resource">Project Resource Link <small>(optional)</small></label><input id="final-project-resource" name="project_resource_url" type="url" maxlength="1000" placeholder="https://github.com/your-project or https://drive.google.com/..."><small>Attach the final project repository, drive folder, demo, or other resource without changing your registered project.</small></div>
                  </div>
                  <aside class="final-defense-guidelines" aria-labelledby="final-defense-guidelines-title"><span aria-hidden="true">ⓘ</span><div><strong id="final-defense-guidelines-title">Guidelines</strong><ul><li>Submit your complete, final manuscript in PDF format.</li><li>Make sure the file is the revised, defense-ready version.</li><li>You may include a project resource link such as GitHub or Google Drive.</li><li>Your submission will be sent to the IT Chairperson for review and evaluator assignment.</li></ul></div></aside>
                </div>
                <div class="proposal-form-footer"><small><?=$finalSubmission ? 'Upload a revised Final Defense only after the IT Chairperson requests corrections.' : 'Your combined Final Paper and Project submission will be sent to the IT Chairperson for review and evaluator assignment.'?></small><button class="btn primary" type="submit"><?=$finalSubmission ? 'Submit Revised Final Defense' : 'Submit Final Defense'?></button></div>
              </form>
            <?php elseif (!$finalUnlocked): ?>
              <div class="empty-state">Final Defense opens only after the IT Chairperson formally approves the completed proposal stage.</div>
            <?php else: ?>
              <p class="submission-help">A submitted final paper cannot be replaced while it is under evaluation or awaiting the Chairperson’s official decision.</p>
            <?php endif; ?>
          <?php endif; ?>
        </section>

        <?php if ($project && $tableReady): ?>
          <?php if ($proposalPercentage === null): ?><section class="portal-panel proposal-student-result">
            <div class="panel-heading"><div><span class="eyebrow">PROPOSAL EVALUATION RESULTS</span><h3>Proposal Evaluation Results</h3></div><strong class="panel-score"><?=$proposalPercentage === null ? 'Pending' : number_format($proposalPercentage, 2) . '%'?></strong></div>
            <?php if ($proposalPercentage === null): ?>
              <div class="empty-state">Pending Panel Evaluation<?php if ($proposalPanel): ?> — <?=esc((string) $proposalPanel['submitted_count'])?> of <?=esc((string) $proposalPanel['assigned_count'])?> assigned evaluators have submitted complete evaluations.<?php else: ?>.<?php endif; ?></div>
            <?php else: ?>
              <div class="detail-grid">
                <div><small>Consolidated score</small><strong><?=number_format($proposalPanelTotal, 2)?> / 100</strong></div>
                <div><small>Fuzzy linguistic rating</small><strong><?=esc($proposalRecommendation['fuzzy']['rating'])?></strong></div>
                <div><small>Defuzzified output</small><strong><?=number_format((float) $proposalRecommendation['fuzzy']['defuzz'], 2)?> / 100</strong></div>
                <div><small>Panel recommendation</small><strong><?=esc($proposalRecommendation['label'])?></strong></div>
              </div>
              <div class="proposal-student-revisions"><strong>Panel evaluation complete</strong><p>All assigned evaluators submitted complete CEIT-T07A evaluation sheets.</p></div>
              <?php foreach ($proposalEvaluations as $evaluation): ?>
                <?php $evaluatorName = $proposalEvaluatorNames[(int) $evaluation['evaluator_id']] ?? 'Panel evaluator'; ?>
                <div class="proposal-student-revisions">
                  <strong><?=esc($evaluatorName)?></strong><p>Panel score: <?=number_format((float) $evaluation['total_score'], 2)?> / 100</p>
                  <?php foreach ($proposalCriteria as $code => $criterion): $comment = trim((string) ($evaluation[$criterion['comment_key']] ?? '')); ?>
                    <?php if ($comment !== ''): ?><p><strong><?=esc($code)?> · <?=esc($criterion['label'])?>:</strong><br><?=nl2br(esc($comment))?></p><?php endif; ?>
                  <?php endforeach; ?>
                  <?php if (trim((string) ($evaluation['overall_comments'] ?? '')) !== ''): ?><p><strong>Overall comments:</strong><br><?=nl2br(esc($evaluation['overall_comments']))?></p><?php endif; ?>
                  <?php if (trim((string) ($evaluation['recommendations'] ?? '')) !== ''): ?><p><strong>Recommendations:</strong><br><?=nl2br(esc($evaluation['recommendations']))?></p><?php endif; ?>
                  <?php if (trim((string) ($evaluation['required_revisions'] ?? '')) !== ''): ?><p><strong>Required revisions / suggestions:</strong><br><?=nl2br(esc($evaluation['required_revisions']))?></p><?php endif; ?>
                </div>
              <?php endforeach; ?>
              <?php if (!empty($project['proposal_confirmed_at']) && !empty($project['proposal_official_verdict'])): ?><div class="proposal-student-revisions"><strong>IT Chairperson record: <?=esc($project['proposal_official_verdict'])?></strong><p>Confirmed <?=esc($formatDate($project['proposal_confirmed_at']))?></p></div><?php endif; ?>
              <?php if (!empty($project['proposal_chairperson_comments'])): ?><div class="proposal-student-revisions"><strong>IT Chairperson comments</strong><p><?=nl2br(esc($project['proposal_chairperson_comments']))?></p></div><?php endif; ?>
              <?php if (!$proposalStageCompleted && !empty($project['proposal_required_revisions'])): ?><div class="proposal-student-revisions"><strong>Authorized revisions</strong><p><?=nl2br(esc($project['proposal_required_revisions']))?></p></div><?php endif; ?>
              <?php if ($majorRevisionRequired): ?><div class="proposal-student-revisions"><strong>Major Revision Workflow</strong><p>1. Major Revision Required · 2. <?=$revisionCycle ? 'Revised Proposal Submitted' : 'Submit Revised Proposal'?> · 3. <?=$revisionCycle && $revisionCycle['status'] === 'pending_panel_review' ? 'Pending Panel Re-evaluation' : 'Panel Re-evaluation'?> · 4. <?=$revisionCycle ? esc(ucwords(str_replace('_', ' ', $revisionCycle['status']))) : 'Revision Accepted or Returned'?></p><?php if ($revisionSummary): ?><p><?=$revisionSummary['accepted_count']?> accepted · <?=$revisionSummary['pending_count']?> pending · <?=$revisionSummary['returned_count']?> returned</p><?php foreach ($revisionSummary['reviews'] as $review): if (($review['decision'] ?? 'pending') !== 'pending'): ?><p><strong><?=esc($review['full_name'])?>:</strong> <?=esc(ucfirst($review['decision']))?><?php if (!empty($review['comments'])): ?><br><?=nl2br(esc($review['comments']))?><?php endif; ?></p><?php endif; endforeach; ?><?php endif; ?></div><?php endif; ?>
            <?php endif; ?>
          </section><?php endif; ?>

          <section class="final-defense-results" aria-labelledby="final-defense-results-heading">
            <?php if (!$finalConsolidated || $finalConsolidated['calculated_score'] === null): ?>
              <div class="portal-panel proposal-student-result"><div class="panel-heading"><div><span class="eyebrow">FINAL HEARING EVALUATION RESULTS</span><h3 id="final-defense-results-heading">Final Defense Evaluation Results</h3></div><strong class="panel-score">Pending</strong></div><div class="empty-state">Final hearing results will appear after every evaluator assigned to this Final Defense submission has submitted an evaluation.<?php if ($finalPanel): ?> <?=esc((string) $finalPanel['submitted_count'])?> of <?=esc((string) $finalPanel['assigned_count'])?> assigned evaluators have submitted.<?php endif; ?></div></div>
            <?php else: ?>
              <?php $finalRecommendation = e3_stage_verdict_from_score((float) $finalConsolidated['calculated_score']); ?>
              <header class="final-results-header"><div><span class="eyebrow">FINAL DEFENSE EVALUATION RESULTS</span><h2 id="final-defense-results-heading">Final Defense Evaluation Results</h2><p>Panel evaluation and final result for your capstone project defense (Final Hearing).</p></div><div class="final-results-score"><span aria-hidden="true">🏆</span><strong><?=number_format((float) $finalConsolidated['calculated_score'], 2)?><small>/ 100</small></strong></div></header>
              <div class="final-results-summary" aria-label="Final Defense evaluation summary">
                <article><span class="final-summary-icon is-score" aria-hidden="true">&#9632;</span><div><small>Consolidated Score</small><strong><?=number_format((float) $finalConsolidated['calculated_score'], 2)?> / 100</strong></div></article>
                <article class="fuzzy"><span class="final-summary-icon is-fuzzy" aria-hidden="true">&#9670;</span><div><small>Fuzzy Linguistic Rating</small><strong><?=esc($finalRecommendation['fuzzy']['rating'])?></strong></div></article>
                <article><span class="final-summary-icon is-output" aria-hidden="true">&#9671;</span><div><small>Defuzzified Output</small><strong><?=number_format((float) $finalRecommendation['fuzzy']['defuzz'], 2)?> / 100</strong></div></article>
                <article class="recommendation"><span class="final-summary-icon is-recommendation" aria-hidden="true">&#10038;</span><div><small>Panel Recommendation</small><strong><?=esc($finalRecommendation['label'])?></strong></div></article>
                <article><span class="final-summary-icon is-status" aria-hidden="true">&#10003;</span><div><small>Panel Evaluation Status</small><strong>Completed</strong><em><?=esc((string) $finalPanel['submitted_count'])?> of <?=esc((string) $finalPanel['assigned_count'])?> submitted</em></div></article>
              </div>
              <div class="final-results-complete"><span aria-hidden="true">✓</span><div><strong>Final Defense Evaluation Completed</strong><p>All <?=esc((string) $finalPanel['assigned_count'])?> assigned evaluator<?=($finalPanel['assigned_count'] ?? 0) === 1 ? '' : 's'?> submitted their evaluations. <?=$finalVerdict ? 'The IT Chairperson has confirmed the official verdict.' : 'The computed result is available while the official verdict is pending IT Chairperson confirmation.'?></p></div></div>
              <ol class="final-results-timeline"><li class="done"><b>✓</b><strong>Submit Final Paper &amp; Project</strong><small>Final thesis and project submitted</small></li><li class="done"><b>✓</b><strong>Panel Evaluation</strong><small>Evaluation by assigned evaluator(s)</small></li><li class="done"><b>✓</b><strong>Evaluation Completed</strong><small>Final score and recommendation generated</small></li><li class="<?=$finalVerdict ? 'done' : 'pending'?>"><b><?=$finalVerdict ? '✓' : '◷'?></b><strong>Official Verdict</strong><small><?=$finalVerdict ? 'Chairperson confirmation recorded' : 'Pending Chairperson confirmation'?></small></li></ol>
              <div class="final-results-status">Current status: <strong>Evaluation Completed</strong> · <b><?=$finalVerdict ? 'Official Verdict Confirmed' : 'Official Verdict Pending'?></b></div>
              <div class="final-results-layout"><section class="final-results-breakdown"><h3><span>▥</span> Evaluation Breakdown</h3><div class="final-breakdown-scroll"><table><thead><tr><th>Criteria</th><th>Score</th><th>Weight</th><th>Weighted Score</th></tr></thead><tbody><?php foreach ($finalConsolidated['criteria'] as $code => $score): $criterion = e3_criteria()[$code]; $weight = (float) $criterion['maximum']; ?><tr><td><strong><?=esc($code)?></strong> — <?=esc($criterion['label'])?></td><td><?=number_format((float) $score, 2)?> / <?=esc((string) $criterion['maximum'])?></td><td><?=number_format($weight, 0)?>%</td><td><?=number_format((float) $score, 2)?></td></tr><?php endforeach; ?></tbody></table></div><footer>Total Final Hearing Score <strong><?=number_format((float) $finalConsolidated['calculated_score'], 2)?> / 100</strong></footer></section><aside class="final-results-aside"><section class="final-fuzzy-card"><h3><span>✣</span> Mamdani Fuzzy Logic Output</h3><dl><div><dt>Fuzzy Score (Defuzzified)</dt><dd><?=number_format((float) $finalRecommendation['fuzzy']['defuzz'], 2)?></dd></div><div><dt>Membership Level</dt><dd><?=esc($finalRecommendation['fuzzy']['rating'])?></dd></div><div><dt>Recommended Verdict</dt><dd><?=esc($finalRecommendation['label'])?></dd></div></dl></section><section class="final-comments-card"><h3><span>◌</span> Evaluator Comments</h3><?php $hasFinalFeedback = false; foreach ($finalEvaluations as $evaluation) { if (trim((string) ($evaluation['remarks'] ?? '')) !== '' || trim((string) ($evaluation['revisions'] ?? '')) !== '') { $hasFinalFeedback = true; break; } } ?><?php if (!$hasFinalFeedback): ?><p class="final-comments-empty">No additional evaluator comments or recommendations were submitted.</p><?php else: ?><?php foreach ($finalEvaluations as $evaluation): ?><?php if (trim((string) ($evaluation['remarks'] ?? '')) !== '' || trim((string) ($evaluation['revisions'] ?? '')) !== ''): ?><article><strong><?=esc($finalEvaluatorNames[(int) $evaluation['evaluator_id']] ?? 'Final Hearing evaluator')?></strong><?php if (trim((string) ($evaluation['remarks'] ?? '')) !== ''): ?><p><?=nl2br(esc($evaluation['remarks']))?></p><?php endif; ?><?php if (trim((string) ($evaluation['revisions'] ?? '')) !== ''): ?><small><?=nl2br(esc($evaluation['revisions']))?></small><?php endif; ?></article><?php endif; ?><?php endforeach; ?><?php endif; ?></section><section class="final-official-card"><h3><span>⚖</span> Official Verdict <b><?=$finalVerdict ? 'Confirmed' : 'Pending Confirmation'?></b></h3><?php if ($finalVerdict): ?><p><strong><?=esc($finalVerdict['verdict_label'])?></strong><br>Confirmed <?=esc($formatDate($finalVerdict['published_at']))?></p><?php else: ?><p>The official verdict is pending IT Chairperson confirmation.</p><?php endif; ?><?php if ($finalVerdict && !empty($finalVerdict['chairperson_comments'])): ?><small><?=nl2br(esc($finalVerdict['chairperson_comments']))?></small><?php endif; ?></section></aside></div>
            <?php endif; ?>
          </section>

          <section class="portal-panel">
            <div class="panel-heading"><div><span class="eyebrow">SUBMISSION HISTORY</span><h3>Previous documents</h3></div></div>
            <?php if (!$submissions): ?><div class="empty-state">No papers submitted yet.</div><?php else: ?>
              <div class="submission-history-list">
                <?php foreach ($submissions as $submission): ?>
                  <div class="current-submission">
                    <?php $submissionLabel = $submission['stage'] === 'final' ? 'Final Paper' : (isset($revisionNumbersBySubmission[(int) $submission['id']]) ? 'Revised Proposal (Rev. ' . $revisionNumbersBySubmission[(int) $submission['id']] . ')' : 'Original Proposal'); ?>
                    <div><strong><?=esc($submission['original_filename'])?></strong><small><?=esc($submissionLabel)?> · <?=esc($formatDate($submission['created_at']))?> · <?=esc(stage_submission_status_label($submission))?></small></div>
                    <?php if (!empty($submission['stored_filename'])): ?><a class="btn ghost" href="view_submission.php?id=<?=esc($submission['id'])?>" target="_blank" rel="noopener">View PDF</a><?php elseif (!empty($submission['submission_url'])): ?><a class="btn ghost" href="<?=esc($submission['submission_url'])?>" target="_blank" rel="noopener">Open Link</a><?php endif; ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </section>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>
<script>
(() => {
  const file = document.querySelector('[data-revision-file]');
  const dropzone = document.querySelector('[data-dropzone]');
  const fileName = document.querySelector('[data-revision-file-name]');
  if (!file || !dropzone || !fileName) return;
  const updateName = () => { fileName.textContent = file.files.length ? file.files[0].name : 'No file selected'; };
  file.addEventListener('change', updateName);
  ['dragenter', 'dragover'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => { event.preventDefault(); dropzone.classList.add('is-dragging'); }));
  ['dragleave', 'drop'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => { event.preventDefault(); dropzone.classList.remove('is-dragging'); }));
  dropzone.addEventListener('drop', (event) => {
    if (!event.dataTransfer.files.length) return;
    file.files = event.dataTransfer.files;
    updateName();
  });
})();
</script>
</body>
</html>
