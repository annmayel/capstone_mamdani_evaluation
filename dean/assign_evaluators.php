<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../php/final_defense_assignments.php';
require_once __DIR__ . '/../php/chairperson_evaluation.php';
require_dean_access();

$message = '';
$selectedProjectId = (int) ($_GET['project_id'] ?? 0);
$selectedFinalSubmissionId = (int) ($_GET['final_submission_id'] ?? 0);
$selectedStage = $selectedFinalSubmissionId > 0 || ($_GET['stage'] ?? '') === 'final' ? 'final' : 'proposal';
// Project selection for Final Hearing resolves to the latest final submission.
// Explicit submission links, including historical ones, retain their exact ID.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $selectedStage === 'final' && $selectedProjectId > 0 && $selectedFinalSubmissionId === 0) {
    $latestStmt = $pdo->prepare("SELECT id FROM student_submissions WHERE project_id = ? AND stage = 'final' ORDER BY id DESC LIMIT 1");
    $latestStmt->execute([$selectedProjectId]);
    $latestId = (int) $latestStmt->fetchColumn();
    if ($latestId > 0) {
        $query = ['stage' => 'final', 'project_id' => $selectedProjectId, 'final_submission_id' => $latestId];
        if (($_GET['embedded'] ?? '') === '1') $query['embedded'] = '1';
        header('Location: assign_evaluators.php?' . http_build_query($query));
        exit;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        die('CSRF validation failed');
    }

    $assignmentAction = (string) ($_POST['chairperson_action'] ?? '');
    if (in_array($assignmentAction, ['appoint', 'revoke'], true)) {
        $projectId = (int) ($_POST['project_id'] ?? 0);
        $finalSubmissionId = (int) ($_POST['final_submission_id'] ?? 0);
        $actorId = (int) ($_SESSION['user']['id'] ?? 0);
        if ($projectId < 1 || $finalSubmissionId < 1) {
            $message = 'Select an exact Final Hearing submission before managing the Chairperson appointment.';
        } elseif (!final_defense_assignment_schema_available($pdo) || !chairperson_schema_available($pdo)) {
            $message = 'Apply migration 029 before Chairperson appointment management.';
        } else {
            $submissionStmt = $pdo->prepare("SELECT id FROM student_submissions WHERE id=? AND project_id=? AND stage='final' LIMIT 1");
            $submissionStmt->execute([$finalSubmissionId, $projectId]);
            if (!$submissionStmt->fetchColumn()) {
                $message = 'The selected Final Hearing submission is not available.';
            } else {
                try {
                    $pdo->beginTransaction();
                    if ($assignmentAction === 'appoint') {
                        $lock = $pdo->prepare('SELECT id FROM final_hearing_chairperson_appointments WHERE project_id=? AND final_submission_id=? FOR UPDATE');
                        $lock->execute([$projectId, $finalSubmissionId]);
                        $existing = $lock->fetch(PDO::FETCH_ASSOC);
                        if ($existing) {
                            $update = $pdo->prepare("UPDATE final_hearing_chairperson_appointments SET chairperson_id=?,appointed_by=?,status='active',revoked_at=NULL,updated_at=CURRENT_TIMESTAMP WHERE id=?");
                            $update->execute([$actorId, $actorId, (int) $existing['id']]);
                            $actionName = 'reassigned';
                        } else {
                            $insert = $pdo->prepare('INSERT INTO final_hearing_chairperson_appointments(project_id,final_submission_id,chairperson_id,appointed_by,status) VALUES(?,?,?,?,\'active\')');
                            $insert->execute([$projectId, $finalSubmissionId, $actorId, $actorId]);
                            $actionName = 'appointed';
                        }
                        $auditAction = $actionName;
                        $pdo->prepare('INSERT INTO chairperson_assignment_audit(project_id,final_submission_id,chairperson_id,actor_id,action,details) VALUES(?,?,?,?,?,?)')
                            ->execute([$projectId, $finalSubmissionId, $actorId, $actorId, $auditAction, 'Chairperson self-appointed for this Final Hearing submission']);
                        $pdo->commit();
                        $message = 'Chairperson appointment saved.';
                    } else {
                        $update = $pdo->prepare("UPDATE final_hearing_chairperson_appointments SET status='revoked',revoked_at=CURRENT_TIMESTAMP,updated_at=CURRENT_TIMESTAMP WHERE project_id=? AND final_submission_id=? AND chairperson_id=? AND status='active'");
                        $update->execute([$projectId, $finalSubmissionId, $actorId]);
                        $pdo->prepare('INSERT INTO chairperson_assignment_audit(project_id,final_submission_id,chairperson_id,actor_id,action,details) VALUES(?,?,?,?,?,?)')
                            ->execute([$projectId, $finalSubmissionId, $actorId, $actorId, 'revoked', 'Chairperson appointment revoked']);
                        $pdo->commit();
                        $message = 'Chairperson appointment revoked.';
                    }
                } catch (Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    error_log('[chairperson appointment] ' . $error->getMessage());
                    $message = 'The Chairperson appointment could not be changed.';
                }
                header('Location: assign_evaluators.php?' . http_build_query(['stage' => 'final', 'project_id' => $projectId, 'final_submission_id' => $finalSubmissionId]));
                exit;
            }
        }
    }

    $projectId = intval($_POST['project_id'] ?? 0);
    $selected = array_values(array_unique(array_filter(
        array_map('intval', (array) ($_POST['evaluators'] ?? [])),
        static fn(int $id): bool => $id > 0
    )));
    $assignedBy = (int) ($_SESSION['user']['id'] ?? 0);
    $assignmentStage = ($_POST['assignment_stage'] ?? 'proposal') === 'final' ? 'final' : 'proposal';
    $finalSubmissionId = (int) ($_POST['final_submission_id'] ?? 0);

    if ($projectId < 1 || $projectId !== $selectedProjectId || $assignmentStage !== $selectedStage || ($assignmentStage === 'final' && $finalSubmissionId !== $selectedFinalSubmissionId)) {
        $message = 'The displayed project or submission changed. Reload the assignment page and try again.';
    } elseif (!empty($selected)) {
        // Never trust the IDs posted by the assignment form. The picker allows
        // regular Evaluators and only Chairpersons explicitly eligible to
        // evaluate; keep the server-side rule identical.
        $marks = implode(',', array_fill(0, count($selected), '?'));
        $eligibleStmt = $pdo->prepare("SELECT id FROM users WHERE id IN ($marks) AND role = 'evaluator'");
        $eligibleStmt->execute($selected);
        $eligibleIds = array_map('intval', $eligibleStmt->fetchAll(PDO::FETCH_COLUMN));
        if (count($eligibleIds) !== count($selected)) {
            $message = 'One or more selected accounts are not eligible evaluators.';
        } else {
        $projectStmt = $pdo->prepare('SELECT title, student_id FROM projects WHERE id = ? LIMIT 1');
        $projectStmt->execute([$projectId]);
        $project = $projectStmt->fetch(PDO::FETCH_ASSOC);
        if (!$project) {
            $message = 'The selected project is not available.';
        } elseif ($assignmentStage === 'final') {
            if (!final_defense_assignment_schema_available($pdo)) {
                $message = 'Final Defense evaluator assignments require migration 024. No assignments were changed.';
            } elseif (count($selected) !== 2) {
                $message = 'Exactly two distinct Evaluator Members must be selected for Final Hearing.';
            } else {
                $submissionStmt = $pdo->prepare("SELECT id FROM student_submissions WHERE id = ? AND project_id = ? AND stage = 'final' LIMIT 1");
                $submissionStmt->execute([$finalSubmissionId, $projectId]);
                if (!$submissionStmt->fetchColumn()) {
                    $message = 'The selected Final Defense submission is not available.';
                } else {
                    $newAssignmentCount = 0;
                    foreach ($selected as $evaluatorId) {
                        $evaluatorId = intval($evaluatorId);
                        if ($evaluatorId <= 0) continue;
                        $existingStmt = $pdo->prepare('SELECT id FROM final_defense_evaluator_assignments WHERE final_submission_id = ? AND evaluator_id = ? LIMIT 1');
                        $existingStmt->execute([$finalSubmissionId, $evaluatorId]);
                        $isNewAssignment = !(int) $existingStmt->fetchColumn();
                        $stmt = $pdo->prepare('INSERT INTO final_defense_evaluator_assignments (project_id, final_submission_id, evaluator_id, assigned_by, status) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE assigned_by = VALUES(assigned_by), status = VALUES(status), updated_at = CURRENT_TIMESTAMP');
                        $stmt->execute([$projectId, $finalSubmissionId, $evaluatorId, $assignedBy, 'assigned']);
                        if ($isNewAssignment) {
                            $newAssignmentCount++;
                            notify_user_once($pdo, $evaluatorId, 'final-defense-assigned:' . $finalSubmissionId . ':' . $evaluatorId, 'Final Hearing assignment', 'You have been assigned to review a specific Final Defense submission.', 'evaluator/projects.php');
                        }
                    }
                    if ($newAssignmentCount > 0) {
                        $pdo->prepare("UPDATE student_submissions SET status = 'under_evaluation' WHERE id = ? AND project_id = ? AND stage = 'final' AND status = 'submitted'")->execute([$finalSubmissionId, $projectId]);
                        if (!empty($project['student_id'])) {
                            notify_user_once($pdo, (int) $project['student_id'], 'student-final-defense-evaluator-assigned:' . $finalSubmissionId, 'Final Hearing evaluators assigned', 'The IT Chairperson assigned evaluators to your Final Defense submission.', 'students/proposal.php');
                        }
                    }
                    $message = 'Final Defense evaluator assignment saved.';
                }
            }
        } else {
            $newAssignmentCount = 0;
            foreach ($selected as $evaluatorId) {
                $evaluatorId = intval($evaluatorId);
                if ($evaluatorId <= 0) continue;
                $existingAssignmentStmt = $pdo->prepare('SELECT id FROM evaluator_assignments WHERE project_id = ? AND evaluator_id = ? LIMIT 1');
                $existingAssignmentStmt->execute([$projectId, $evaluatorId]);
                $existingAssignmentId = (int) $existingAssignmentStmt->fetchColumn();
                $isNewAssignment = !$existingAssignmentId;
                $stmt = $pdo->prepare('INSERT INTO evaluator_assignments (project_id, evaluator_id, assigned_by, status, created_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE assigned_by = VALUES(assigned_by), status = VALUES(status), created_at = NOW()');
                $stmt->execute([$projectId, $evaluatorId, $assignedBy, 'assigned']);
                if ($isNewAssignment) {
                    $newAssignmentCount++;
                    $assignmentIdStmt = $pdo->prepare('SELECT id FROM evaluator_assignments WHERE project_id = ? AND evaluator_id = ? LIMIT 1');
                    $assignmentIdStmt->execute([$projectId, $evaluatorId]);
                    $assignmentId = (int) $assignmentIdStmt->fetchColumn();
                    notify_user_once($pdo, $evaluatorId, 'evaluator-assigned:' . $assignmentId . ':' . $evaluatorId, 'New evaluator assignment', 'You have been assigned to evaluate "' . ($project['title'] ?? 'a capstone project') . '".', 'evaluator/dashboard.php#dashboard');
                    require_once __DIR__ . '/../php/email_notifications.php';
                    $recipientStmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE id = ? AND (role = 'evaluator' OR (role = 'dean' AND can_evaluate = 1)) LIMIT 1");
                    $recipientStmt->execute([$evaluatorId]);
                    $evaluator = $recipientStmt->fetch(PDO::FETCH_ASSOC);
                    if ($evaluator) {
                        fuzzy_email_notify($pdo, [
                            'event_key' => 'evaluator_assigned:' . $assignmentId . ':' . $evaluatorId,
                            'event_type' => 'evaluator_assigned',
                            'recipient_user_id' => (int) $evaluator['id'],
                            'recipient_email' => (string) $evaluator['email'],
                            'recipient_name' => (string) $evaluator['full_name'],
                            'project_id' => $projectId,
                            'subject' => 'A capstone evaluation has been assigned to you',
                            'heading' => 'New evaluator assignment',
                            'intro' => 'You have been assigned to evaluate a capstone project. Sign in to review the submission and complete the assigned evaluation.',
                            'sections' => [['title' => 'Project', 'rows' => [['Title', (string) ($project['title'] ?? 'Capstone project')]]]],
                            'portal_path' => '/evaluator/dashboard.php',
                        ]);
                    }
                }
            }
        if (!empty($project['student_id'])) {
            $pdo->prepare("UPDATE projects SET status = 'Awaiting Evaluation' WHERE id = ? AND status IN ('Submitted', 'Awaiting Evaluator Assignment')")->execute([$projectId]);
            $studentStmt = $pdo->prepare("SELECT id, full_name, email FROM users WHERE id = ? AND role = 'student' LIMIT 1");
            $studentStmt->execute([(int) $project['student_id']]);
            $student = $studentStmt->fetch(PDO::FETCH_ASSOC);
            if ($student && $newAssignmentCount > 0) {
                require_once __DIR__ . '/../php/email_notifications.php';
                $latestAssignmentStmt = $pdo->prepare('SELECT MAX(id) FROM evaluator_assignments WHERE project_id = ?');
                $latestAssignmentStmt->execute([$projectId]);
                $latestAssignmentId = (int) $latestAssignmentStmt->fetchColumn();
                notify_user_once($pdo, (int) $student['id'], 'student-evaluator-assigned:' . $projectId . ':' . $latestAssignmentId, 'Evaluator assigned', 'An evaluator has been assigned to your capstone project.', 'students/student_dashboard.php?view=proposal');
                fuzzy_email_notify($pdo, [
                    'event_key' => 'student_evaluator_assigned:' . $projectId . ':' . (int) $student['id'] . ':' . $latestAssignmentId,
                    'event_type' => 'evaluator_assigned',
                    'recipient_user_id' => (int) $student['id'],
                    'recipient_email' => (string) $student['email'],
                    'recipient_name' => (string) $student['full_name'],
                    'project_id' => $projectId,
                    'subject' => 'An evaluator has been assigned to your capstone project',
                    'heading' => 'Evaluator assigned',
                    'intro' => 'An evaluator has been assigned to your capstone project. Your submission is awaiting review.',
                    'sections' => [['title' => 'Project', 'rows' => [['Title', (string) ($project['title'] ?? 'Capstone project')], ['Status', 'Awaiting Evaluation']]]],
                    'portal_path' => '/students/student_dashboard.php?view=proposal',
                ]);
            }
        }
        $message = 'Evaluator assignment saved.';
        }
        }
    }
}

$projects = $pdo->query('SELECT * FROM projects ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
if ($selectedProjectId > 0 && !in_array($selectedProjectId, array_map(static fn($project) => (int) $project['id'], $projects), true)) {
    $message = 'The selected project is not available.';
    $selectedProjectId = 0;
}
$selectedProject = null;
foreach ($projects as $project) {
    if ((int) $project['id'] === $selectedProjectId) { $selectedProject = $project; break; }
}
$evaluators = $pdo->query("SELECT * FROM users WHERE role='evaluator' ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$assignmentMap = [];
$rows = $pdo->query('SELECT project_id, evaluator_id FROM evaluator_assignments ORDER BY project_id, evaluator_id')->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $row) {
    $assignmentMap[$row['project_id']][] = (int) $row['evaluator_id'];
}
$finalAssignmentMap = [];
$finalContexts = [];
$selectedFinalSubmission = null;
if (final_defense_assignment_schema_available($pdo)) {
    $finalRows = $pdo->query("SELECT a.project_id, a.final_submission_id, a.evaluator_id FROM final_defense_evaluator_assignments a INNER JOIN student_submissions s ON s.id=a.final_submission_id AND s.project_id=a.project_id AND s.stage='final' ORDER BY a.project_id, a.final_submission_id, a.evaluator_id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($finalRows as $row) {
        $finalAssignmentMap[(int) $row['final_submission_id']][] = (int) $row['evaluator_id'];
    }
    $finalContexts = $pdo->query("SELECT DISTINCT s.id, s.project_id, s.original_filename, p.title, p.code, p.group_name FROM final_defense_evaluator_assignments a INNER JOIN student_submissions s ON s.id=a.final_submission_id AND s.project_id=a.project_id AND s.stage='final' INNER JOIN projects p ON p.id=s.project_id ORDER BY s.id DESC")->fetchAll(PDO::FETCH_ASSOC);
}
if ($selectedStage === 'final') {
    $finalContextStmt = $pdo->prepare("SELECT s.id, s.project_id, s.original_filename, p.title FROM student_submissions s INNER JOIN projects p ON p.id = s.project_id WHERE s.id = ? AND s.project_id = ? AND s.stage = 'final' LIMIT 1");
    $finalContextStmt->execute([$selectedFinalSubmissionId, $selectedProjectId]);
    $selectedFinalSubmission = $finalContextStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$chairpersonAppointment = null;
if ($selectedStage === 'final' && $selectedFinalSubmission && chairperson_schema_available($pdo)) {
    $chairStmt = $pdo->prepare("SELECT a.*,u.full_name,u.email FROM final_hearing_chairperson_appointments a JOIN users u ON u.id=a.chairperson_id WHERE a.project_id=? AND a.final_submission_id=? AND a.status='active' LIMIT 1");
    $chairStmt->execute([(int)$selectedFinalSubmission['project_id'], (int)$selectedFinalSubmission['id']]);
    $chairpersonAppointment = $chairStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Assign Evaluators</title>
  <link rel="stylesheet" href="../assets/style.css?v=20261202-csucc">
  <style>
    .assignment-page {
      --assignment-ink: #10232a;
      --assignment-muted: #64727a;
      --assignment-border: #e5ddd8;
      --assignment-surface: #ffffff;
      --assignment-soft: #faf8f6;
      max-width: 1120px;
      margin: 0 auto;
      padding: 20px 22px 32px;
      color: var(--assignment-ink);
    }

    .assignment-header {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 18px;
      margin-bottom: 20px;
    }

    .assignment-kicker {
      margin: 0 0 5px;
      color: #b58863;
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 1.4px;
      text-transform: uppercase;
    }

    .assignment-header h1 {
      margin: 0;
      font-size: clamp(24px, 3vw, 32px);
      line-height: 1.15;
    }

    .assignment-header p {
      max-width: 620px;
      margin: 8px 0 0;
      color: var(--assignment-muted);
      font-size: 14px;
    }

    .assignment-count {
      flex: 0 0 auto;
      padding: 10px 14px;
      border: 1px solid var(--assignment-border);
      border-radius: 10px;
      background: var(--assignment-surface);
      color: var(--assignment-muted);
      font-size: 12px;
      text-align: center;
    }

    .assignment-count strong {
      display: block;
      color: var(--assignment-ink);
      font-size: 20px;
      line-height: 1;
    }

    .assignment-form {
      display: grid;
      gap: 16px;
    }

    .assignment-card {
      border: 1px solid var(--assignment-border);
      border-radius: 12px;
      background: var(--assignment-surface);
      box-shadow: 0 8px 24px rgba(16, 35, 42, 0.05);
    }

    .project-card {
      padding: 18px;
    }

    .section-label {
      display: block;
      margin-bottom: 8px;
      color: var(--assignment-ink);
      font-size: 13px;
      font-weight: 700;
    }

    .section-hint {
      margin: -3px 0 13px;
      color: var(--assignment-muted);
      font-size: 12px;
    }

    .project-select {
      width: 100%;
      min-height: 44px;
      padding: 10px 13px;
      border: 1px solid #d8cbc2;
      border-radius: 8px;
      background: var(--assignment-soft);
      color: var(--assignment-ink);
      font: inherit;
      font-size: 14px;
    }

    .project-select:focus {
      outline: 3px solid rgba(181, 136, 99, 0.18);
      border-color: #b58863;
    }

    .evaluator-card {
      padding: 18px;
    }

    .evaluator-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 10px;
    }

    .evaluator-option {
      position: relative;
      display: flex;
      align-items: center;
      gap: 11px;
      min-width: 0;
      padding: 12px;
      border: 1px solid var(--assignment-border);
      border-radius: 9px;
      background: var(--assignment-soft);
      cursor: pointer;
      transition: border-color 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
    }

    .evaluator-option:hover,
    .evaluator-option:has(input:focus-visible) {
      border-color: #b58863;
      box-shadow: 0 0 0 3px rgba(181, 136, 99, 0.12);
    }

    .evaluator-option:has(input:checked) {
      border-color: #b58863;
      background: #fff8f2;
      box-shadow: inset 3px 0 0 #b58863;
    }

    .evaluator-option input {
      flex: 0 0 auto;
      width: 17px;
      height: 17px;
      accent-color: #b58863;
    }

    .evaluator-details {
      min-width: 0;
    }

    .evaluator-name,
    .evaluator-email {
      display: block;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
    }

    .evaluator-name {
      color: var(--assignment-ink);
      font-size: 13px;
      font-weight: 700;
    }

    .evaluator-email {
      margin-top: 2px;
      color: var(--assignment-muted);
      font-size: 11px;
    }

    .assignment-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 10px;
      align-items: center;
    }

    .assignment-actions .btn {
      min-height: 42px;
      box-sizing: border-box;
    }

    .assignment-actions .primary {
      flex: 0 0 auto;
      min-width: 190px;
    }

    .assignment-actions .ghost {
      flex: 0 0 auto;
    }

    .assignment-alert {
      margin-bottom: 16px;
      padding: 11px 13px;
      border: 1px solid #c8e4d4;
      border-radius: 8px;
      background: #effaf3;
      color: #22633d;
      font-size: 13px;
    }

    .current-assignments {
      margin-top: 24px;
    }

    .current-heading {
      display: flex;
      align-items: baseline;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 10px;
    }

    .current-heading h2 {
      margin: 0;
      font-size: 18px;
    }

    .current-heading span {
      color: var(--assignment-muted);
      font-size: 12px;
    }

    .assignment-table-wrap {
      overflow-x: auto;
      border: 1px solid var(--assignment-border);
      border-radius: 12px;
      background: var(--assignment-surface);
      box-shadow: 0 8px 24px rgba(16, 35, 42, 0.04);
    }

    .assignment-table {
      width: 100%;
      min-width: 540px;
      border-collapse: collapse;
      font-size: 13px;
    }

    .assignment-table th,
    .assignment-table td {
      padding: 13px 16px;
      border-bottom: 1px solid #eee8e4;
      text-align: left;
      vertical-align: middle;
    }

    .assignment-table th {
      background: var(--assignment-soft);
      color: var(--assignment-muted);
      font-size: 11px;
      font-weight: 700;
      letter-spacing: 0.6px;
      text-transform: uppercase;
    }

    .assignment-table tr:last-child td {
      border-bottom: 0;
    }

    .project-title {
      color: var(--assignment-ink);
      font-weight: 700;
    }

    .evaluator-pill {
      display: inline-block;
      margin: 2px 5px 2px 0;
      padding: 5px 9px;
      border: 1px solid #efd8c4;
      border-radius: 999px;
      background: #fff8f2;
      color: #765437;
      font-size: 11px;
      font-weight: 600;
    }

    .no-assignment {
      color: var(--assignment-muted);
    }

    @media (max-width: 640px) {
      .assignment-page {
        padding: 16px 14px 24px;
      }

      .assignment-header {
        display: block;
      }

      .assignment-count {
        display: inline-block;
        margin-top: 14px;
      }

      .assignment-actions {
        display: grid;
        grid-template-columns: 1fr;
      }

      .assignment-actions .btn,
      .assignment-actions .primary {
        width: 100%;
        min-width: 0;
      }
    }
  </style>
<link rel="stylesheet" href="assign-evaluators.css?v=20261202-2"><script defer src="assign-evaluators.js?v=20261202"></script>
<link rel="icon" type="image/png" href="../favicon.png?v=20261016">
</head>
<body class="dean-module-page dean-assignment-page">
  <main class="assignment-page">
    <header class="assignment-header">
      <div>
        <p class="assignment-kicker">Dean workspace</p>
        <h1><?=$selectedStage === 'final' ? 'Assign Final Hearing Evaluators' : 'Assign Evaluators'?></h1>
        <p>Pair each capstone project with the faculty members responsible for its evaluation.</p>
      </div>
      <div class="assignment-count"><strong><?=count($projects)?></strong>projects available</div>
    </header>
    <?php if ($message): ?><div class="assignment-alert"><?=esc($message)?></div><?php endif; ?>

      <section class="assignment-card stage-card" aria-labelledby="stage-heading">
        <div class="step-heading"><span class="step-number" aria-hidden="true">1</span><div><h2 class="section-label" id="stage-heading">Evaluation Stage</h2><p class="stage-hint">Select the evaluation stage you want to manage.</p></div></div>
        <nav class="stage-options" aria-label="Evaluation stage">
          <?php foreach (['proposal' => ['Proposal Evaluation', 'Assign evaluators for project proposals.'], 'final' => ['Final Hearing Evaluation', 'Assign evaluators for final defense.']] as $stageValue => $stageText): $stageQuery = ['stage' => $stageValue]; if ($selectedProjectId > 0) $stageQuery['project_id'] = $selectedProjectId; if ($stageValue === 'final' && $selectedStage === 'final' && $selectedFinalSubmissionId > 0) $stageQuery['final_submission_id'] = $selectedFinalSubmissionId; if (($_GET['embedded'] ?? '') === '1') $stageQuery['embedded'] = '1'; ?>
          <a class="stage-option assignment-edit <?=$selectedStage === $stageValue ? 'is-selected' : ''?>" href="assign_evaluators.php?<?=esc(http_build_query($stageQuery))?>" <?=$selectedStage === $stageValue ? 'aria-current="page"' : ''?>><span class="stage-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?php if ($stageValue === 'proposal'): ?><path d="M14 2H6v20h12V8zM14 2v6h4M9 13h6M9 17h6"/><?php else: ?><path d="M3 4h18v12H3zM12 16v5M8 21h8M7 12l3-3 3 2 4-4"/><?php endif; ?></svg></span><span><strong><?=esc($stageText[0])?></strong><small><?=esc($stageText[1])?></small></span><span class="stage-indicator" aria-hidden="true"><?=$selectedStage === $stageValue ? '✓' : '○'?></span></a>
          <?php endforeach; ?>
        </nav>
      </section>
      <section class="assignment-card project-card">
        <div class="step-heading"><span class="step-number" aria-hidden="true">2</span><div><?php if ($selectedFinalSubmission || $selectedProject): ?><span class="section-label">Selected Project</span><?php else: ?><label class="section-label" for="project-select">Select Project</label><?php endif; ?></div></div>
        <?php if ($selectedFinalSubmission): ?>
          <p class="section-hint"><strong><?=esc($selectedFinalSubmission['title'])?></strong><br>Final Defense submission: <?=esc($selectedFinalSubmission['original_filename'])?></p>
          <a class="assignment-edit assignment-change-project" href="assign_evaluators.php?<?=esc(http_build_query(array_filter(['stage' => 'final', 'embedded' => (($_GET['embedded'] ?? '') === '1' ? '1' : null)])))?>">Change project</a>
        <?php elseif ($selectedProject): ?>
          <p class="section-hint">Loaded project: <strong><?=esc($selectedProject['title'])?></strong></p>
          <?php if ($selectedStage === 'final'): ?><p class="section-hint"><?= $selectedFinalSubmissionId > 0 ? 'The selected Final Hearing submission is unavailable for this project. Saving is disabled.' : 'No Final Hearing submission is available for this project. Saving is disabled.' ?></p><?php endif; ?>
          <a class="assignment-edit assignment-change-project" href="assign_evaluators.php?<?=esc(http_build_query(array_filter(['stage' => $selectedStage, 'embedded' => (($_GET['embedded'] ?? '') === '1' ? '1' : null)])))?>">Change project</a>
        <?php else: ?>
          <p class="section-hint">Choose a project for the selected evaluation stage.</p>
          <form method="get" class="project-load-form" id="project-load-form">
          <input type="hidden" name="stage" value="<?=esc($selectedStage)?>">
          <?php if (($_GET['embedded'] ?? '') === '1'): ?><input type="hidden" name="embedded" value="1"><?php endif; ?>
          <select class="project-select" id="project-select" name="project_id" required>
            <option value="">Select a project</option>
            <?php foreach ($projects as $project): ?>
                <option value="<?=esc($project['id'])?>" <?=((int) $project['id'] === $selectedProjectId ? 'selected' : '')?>><?=esc($project['title'])?> (<?=esc($project['group_name'] ?? 'No group')?>)</option>
            <?php endforeach; ?>
          </select>
          <button class="assignment-load" type="submit">Load project</button>
          </form>
        <?php endif; ?>
      </section>

    <form method="post" class="assignment-form">
      <input type="hidden" name="csrf" value="<?=csrf_token()?>">
      <input type="hidden" name="assignment_stage" value="<?=esc($selectedStage)?>">
      <input type="hidden" name="project_id" value="<?=esc($selectedFinalSubmission['project_id'] ?? $selectedProjectId)?>">
      <?php if ($selectedFinalSubmission): ?><input type="hidden" name="final_submission_id" value="<?=esc($selectedFinalSubmission['id'])?>"><?php endif; ?>
      <?php if ($selectedStage === 'final'): ?>
      <section class="assignment-card evaluator-card">
        <div class="step-heading"><span class="step-number" aria-hidden="true">3</span><h2 class="section-label">Chairperson</h2></div>
        <p class="section-hint">The Dean self-appoints separately. This Chairperson evaluation is independent of both ordinary Evaluator Members.</p>
        <?php if ($chairpersonAppointment): ?>
          <div class="evaluator-option"><span class="evaluator-details"><span class="evaluator-name"><?=esc($chairpersonAppointment['full_name'])?></span><span class="evaluator-email"><?=esc($chairpersonAppointment['email'])?> · Chairperson · Active</span></span></div>
          <div class="assignment-actions" style="margin-top:12px">
            <a class="btn primary" href="chairperson_evaluate.php?project_id=<?=esc($selectedFinalSubmission['project_id'])?>&amp;final_submission_id=<?=esc($selectedFinalSubmission['id'])?>">Open Evaluation Workspace</a>
            <button class="btn ghost" type="submit" name="chairperson_action" value="revoke" onclick="return confirm('Revoke this Chairperson appointment?');">Revoke Appointment</button>
          </div>
        <?php else: ?>
          <div class="assignment-actions">
            <button class="btn primary" type="submit" name="chairperson_action" value="appoint" <?=(!$selectedFinalSubmission?'disabled':'')?>>Self-Assign as Chairperson</button>
          </div>
        <?php endif; ?>
      </section>
      <?php endif; ?>
      <section class="assignment-card evaluator-card">
        <div class="evaluator-heading"><div><div class="step-heading"><span class="step-number" aria-hidden="true"><?=$selectedStage==='final'?4:3?></span><h2 class="section-label">Select Evaluator Members</h2></div><p class="section-hint"><?= $selectedStage === 'final' ? 'Final Hearing: select exactly two distinct ordinary Evaluator Members. The Chairperson is assigned separately.' : 'Proposal' ?> panel for <strong><?=esc($selectedFinalSubmission['title'] ?? $selectedProject['title'] ?? 'no project loaded')?></strong>. Saving adds or updates selected assignments; unchecking does not remove an existing assignment.</p></div><label class="evaluator-search" hidden><span>Search evaluators</span><input type="search" id="evaluator-search" placeholder="Search name or email" autocomplete="off"></label></div>
        <div class="evaluator-grid">
          <?php foreach ($evaluators as $e): ?>
            <?php $isAssigned = in_array((int) $e['id'], $selectedStage === 'final' ? ($finalAssignmentMap[(int) ($selectedFinalSubmission['id'] ?? 0)] ?? []) : ($assignmentMap[$selectedProjectId] ?? []), true); ?>
            <label class="evaluator-option" data-evaluator-option>
              <input type="checkbox" name="evaluators[]" value="<?=esc($e['id'])?>" <?=$isAssigned ? 'checked' : ''?>>
              <span class="evaluator-avatar" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
              <span class="evaluator-details">
                <span class="evaluator-name" title="<?=esc($e['full_name'])?>"><?=esc($e['full_name'])?></span>
                <span class="evaluator-email" title="<?=esc($e['email'])?>"><?=esc($e['email'])?></span>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
        <p class="evaluator-empty" hidden>No evaluators match your search.</p>
      </section>

      <div class="assignment-actions">
        <button class="btn primary" type="submit" <?= $selectedProjectId < 1 || ($selectedStage === 'final' && !$selectedFinalSubmission) ? 'disabled' : '' ?>><?=$selectedFinalSubmission ? 'Save Final Hearing Assignment' : 'Save Assignment'?></button>
        <a class="btn ghost" href="dashboard.php#submissions" target="_top">Review Submissions</a>
        <a class="btn ghost" href="dashboard.php#dashboard" target="_top">Back to Dashboard</a>
      </div>
    </form>

    <section class="current-assignments">
      <div class="current-heading">
        <h2>Current Assignments</h2>
        <span>Proposal panels and submission-specific Final Hearing panels</span>
      </div>
      <div class="assignment-table-wrap">
      <table class="assignment-table">
        <thead>
          <tr>
            <th>Project</th>
            <th>Evaluation Stage</th>
            <th>Assigned Evaluators</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($finalContexts as $finalContext): ?>
            <tr>
              <td class="project-title"><?=esc($finalContext['title'])?><small class="project-meta">Final submission #<?=esc($finalContext['id'])?> · <?=esc($finalContext['original_filename'])?></small></td>
              <td><span class="assignment-stage-badge is-final">Final Hearing</span></td>
              <td>
                <?php $assignedFinalEvaluators = $finalAssignmentMap[(int) $finalContext['id']] ?? []; ?>
                <?php if ($assignedFinalEvaluators): ?>
                  <?php foreach ($assignedFinalEvaluators as $evaluatorId): ?>
                    <?php
                    $assigned = null;
                    foreach ($evaluators as $e) {
                        if ((int)$e['id'] === (int)$evaluatorId) { $assigned = $e; break; }
                    }
                    ?>
                    <?php if ($assigned): ?><span class="evaluator-pill"><?=esc($assigned['full_name'])?></span><?php endif; ?>
                  <?php endforeach; ?>
                <?php else: ?>
                  <span class="no-assignment">No Final Hearing evaluator assigned</span>
                <?php endif; ?>
              </td>
              <td><a class="assignment-edit" href="assign_evaluators.php?project_id=<?=esc($finalContext['project_id'])?>&amp;final_submission_id=<?=esc($finalContext['id'])?><?=($_GET['embedded'] ?? '') === '1' ? '&amp;embedded=1' : ''?>">Edit Assignment</a></td>
            </tr>
          <?php endforeach; foreach ($projects as $project): ?>
            <tr>
              <td class="project-title"><?=esc($project['title'])?><small class="project-meta">Code: <?=esc($project['code'] ?? 'Not set')?> · Group: <?=esc($project['group_name'] ?: 'Not set')?></small></td>
              <td><span class="assignment-stage-badge">Proposal</span></td>
              <td>
                <?php if (isset($assignmentMap[$project['id']])): ?>
                  <?php foreach ($assignmentMap[$project['id']] as $evaluatorId): ?>
                    <?php
                    $assigned = null;
                    foreach ($evaluators as $e) {
                        if ((int)$e['id'] === (int)$evaluatorId) { $assigned = $e; break; }
                    }
                    ?>
                    <?php if ($assigned): ?>
                      <span class="evaluator-pill">
                        <?=esc($assigned['full_name'])?>
                      </span>
                    <?php endif; ?>
                  <?php endforeach; ?>
                <?php else: ?>
                  <span class="no-assignment">No evaluator assigned</span>
                <?php endif; ?>
              </td>
              <td><a class="assignment-edit" href="assign_evaluators.php?project_id=<?=esc($project['id'])?>&amp;stage=proposal<?=($_GET['embedded'] ?? '') === '1' ? '&amp;embedded=1' : ''?>">Edit Assignment</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    </section>
  </main>
</body>
</html>
