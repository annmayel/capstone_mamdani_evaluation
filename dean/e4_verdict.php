<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/e3.php';
require_once __DIR__ . '/../php/e4.php';
require_once __DIR__ . '/../php/submissions.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'dean') { header('Location: ../index.php'); exit; }
$chairpersonId = (int) $_SESSION['user']['id'];
$projectId = max(0, (int) ($_GET['project_id'] ?? 0));
if (!e4_table_available($pdo)) { http_response_code(503); exit('CEIT-UR-E4 storage is not ready. Apply migration 026 in this environment first.'); }
$project = null;
$finalSubmission = null;
$panel = ['assignments'=>[], 'evaluations'=>[], 'complete'=>false, 'calculated_score'=>null, 'chairperson_id'=>0];
$proposalDetails = ['submission_id'=>null,'official_score'=>null,'calculated_score'=>null,'evaluations'=>[]];
$record = null;
$authorized = false;
$availableProjects = [];
if ($projectId > 0) {
    $stmt = $pdo->prepare(
        'SELECT p.*, s.department AS programme
         FROM projects p
         LEFT JOIN users s ON s.id = p.student_id AND s.role = ?
         WHERE p.id = ? LIMIT 1'
    );
    $stmt->execute(['student', $projectId]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    if (!$project) { http_response_code(404); exit('Project not found.'); }
    $finalSubmission = latest_stage_submission($pdo, $projectId, 'final');
    if (!$finalSubmission) { http_response_code(404); exit('Final Hearing submission not found.'); }
    $authorized = e4_authorized_chairperson($pdo, $projectId, (int)$finalSubmission['id'], $chairpersonId);
    if (!$authorized) { http_response_code(403); exit('Only the assigned Final Hearing Chairperson may access this CEIT-UR-E4.'); }
    try {
        $panel = e4_panel_data($pdo, $projectId, (int)$finalSubmission['id']);
        $proposalDetails = e4_proposal_data($pdo, $project);
    }
    catch (Throwable $error) { log_workflow_database_error('ceit_ur_e4','load_panel_scores',$error,'024/026'); http_response_code(503); exit('E4 panel score data is unavailable. Apply workflow migrations 024 and 026, then retry.'); }
    $stmt = $pdo->prepare('SELECT * FROM ceit_ur_e4_verdicts WHERE project_id=? AND final_submission_id=? LIMIT 1');
    $stmt->execute([$projectId, (int)$finalSubmission['id']]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
} else {
    $stmt = $pdo->prepare('SELECT DISTINCT p.id,p.title,p.code,p.group_name,p.adviser FROM projects p INNER JOIN final_defense_evaluator_assignments a ON a.project_id=p.id WHERE a.assigned_by=? ORDER BY p.title');
    $stmt->execute([$chairpersonId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $candidate) {
        $submission = latest_stage_submission($pdo, (int)$candidate['id'], 'final');
        if ($submission && e4_authorized_chairperson($pdo, (int)$candidate['id'], (int)$submission['id'], $chairpersonId)) {
            $candidate['final_submission'] = $submission;
            $availableProjects[] = $candidate;
        }
    }
}
$errors = [];
$success = isset($_GET['saved']) ? 'CEIT-UR-E4 draft saved.' : '';
$gate = json_decode((string)($record['gate_check_json'] ?? ''), true) ?: [];
$hearing = json_decode((string)($record['hearing_json'] ?? ''), true) ?: [];
$revisions = json_decode((string)($record['revisions_json'] ?? ''), true) ?: ['items'=>'','routing'=>''];
$signatures = json_decode((string)($record['signatures_json'] ?? ''), true) ?: [];
$chairpersonComments = (string)($record['chairperson_comments'] ?? '');
$savedGate = $gate;
$savedHearing = $hearing;
$savedRevisions = $revisions;
$savedSignatures = $signatures;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $project && $finalSubmission) {
    if (!csrf_check($_POST['csrf'] ?? '')) $errors[] = 'Your session could not be verified.';
    elseif (!$authorized) $errors[] = 'Only the assigned Final Hearing Chairperson may create or change this CEIT-UR-E4.';
    elseif (($record['status'] ?? '') === 'published') $errors[] = 'The published CEIT-UR-E4 cannot be changed.';
    else {
        $action = (string)($_POST['action'] ?? 'draft');
        $gate = [];
        foreach (e4_gate_requirements() as $key=>$label) {
            $gate[$key] = ($_POST['gate'][$key] ?? '0') === '1';
            $gate['evidence'][$key] = trim((string)($_POST['gate_evidence'][$key] ?? ''));
        }
        $gate['venue'] = trim((string)($_POST['venue'] ?? ''));
        $gate['actual_start'] = trim((string)($_POST['actual_start'] ?? ''));
        $gate['actual_end'] = trim((string)($_POST['actual_end'] ?? ''));
        $hearing = [];
        foreach (['pack_version','private_start','private_end','adviser_withdrawal_return','recorder_minutes','essential_outcome','basis','selected_evidence','member_qa_record','public_summary'] as $key) $hearing[$key] = trim((string)($_POST[$key] ?? ''));
        $revisions = ['items'=>trim((string)($_POST['revisions_items'] ?? '')), 'routing'=>trim((string)($_POST['revision_routing'] ?? ''))];
        $signatures = [
          'proponent_1'=>trim((string)($_POST['proponent_1'] ?? '')), 'proponent_2'=>trim((string)($_POST['proponent_2'] ?? '')),
          'adviser'=>trim((string)($_POST['adviser_signature'] ?? '')), 'chairperson'=>trim((string)($_POST['chairperson_signature'] ?? ($_SESSION['user']['full_name'] ?? ''))),
          'member_1'=>trim((string)($_POST['member_1_signature'] ?? '')), 'member_2'=>trim((string)($_POST['member_2_signature'] ?? '')),
          'proponent_1_date'=>trim((string)($_POST['proponent_1_date'] ?? '')), 'proponent_2_date'=>trim((string)($_POST['proponent_2_date'] ?? '')),
          'adviser_date'=>trim((string)($_POST['adviser_date'] ?? '')), 'chairperson_date'=>trim((string)($_POST['chairperson_date'] ?? '')),
          'member_1_date'=>trim((string)($_POST['member_1_date'] ?? '')), 'member_2_date'=>trim((string)($_POST['member_2_date'] ?? '')),
        ];
        $scoreInput = trim((string)($_POST['final_score'] ?? ''));
        $finalScore = $scoreInput === '' ? null : (is_numeric($scoreInput) ? (float)$scoreInput : NAN);
        $reason = trim((string)($_POST['departure_reason'] ?? ''));
        $authority = trim((string)($_POST['departure_authority'] ?? ''));
        $chairpersonComments = trim((string)($_POST['chairperson_comments'] ?? ''));
        $hasDeparture = $panel['calculated_score'] !== null && $finalScore !== null && abs($finalScore-(float)$panel['calculated_score']) > 0.009;
        if (!in_array($action, ['draft','publish'], true)) $errors[] = 'Invalid CEIT-UR-E4 action.';
        elseif ($action === 'publish') {
            if ($finalScore === null) $errors[] = 'Enter the final score before releasing the record.';
            else $errors = array_merge($errors, e4_release_validation($panel,$gate,$hearing,$revisions,$signatures,$finalScore,$reason,$authority));
        } elseif ($finalScore !== null && (!is_finite($finalScore) || $finalScore < 0 || $finalScore > 100)) $errors[] = 'Final score must be from 0 to 100.';
        if (!$errors) {
            $verdict = $finalScore !== null && is_finite($finalScore) && $finalScore >= 0 && $finalScore <= 100 ? e4_official_verdict($finalScore) : null;
            $status = $action === 'publish' ? 'published' : 'draft';
            try {
                $pdo->beginTransaction();
                $gateJson = json_encode($gate, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $hearingJson = json_encode($hearing, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $revisionsJson = json_encode($revisions, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $signaturesJson = json_encode($signatures, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $publishedAt = $status === 'published' ? date('Y-m-d H:i:s') : null;
                if ($record) {
                    $lock = $pdo->prepare('SELECT status FROM ceit_ur_e4_verdicts WHERE id=? FOR UPDATE');
                    $lock->execute([(int)$record['id']]);
                    if ($lock->fetchColumn() !== 'draft') throw new RuntimeException('The published CEIT-UR-E4 cannot be changed.');
                    $stmt = $pdo->prepare('UPDATE ceit_ur_e4_verdicts SET status=?,calculated_score=?,final_score=?,verdict_label=?,gate_check_json=?,hearing_json=?,revisions_json=?,signatures_json=?,has_departure=?,departure_reason=?,departure_authority=?,chairperson_comments=?,updated_by=?,released_by=?,published_at=? WHERE id=? AND status=?');
                    $stmt->execute([$status,$panel['calculated_score'],$finalScore,$verdict['label']??null,$gateJson,$hearingJson,$revisionsJson,$signaturesJson,$hasDeparture?1:0,$reason?:null,$authority?:null,$chairpersonComments?:null,$chairpersonId,$status==='published'?$chairpersonId:null,$publishedAt,(int)$record['id'],'draft']);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO ceit_ur_e4_verdicts(project_id,final_submission_id,chairperson_id,status,calculated_score,final_score,verdict_label,gate_check_json,hearing_json,revisions_json,signatures_json,has_departure,departure_reason,departure_authority,chairperson_comments,created_by,updated_by,released_by,published_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$projectId,(int)$finalSubmission['id'],$chairpersonId,$status,$panel['calculated_score'],$finalScore,$verdict['label']??null,$gateJson,$hearingJson,$revisionsJson,$signaturesJson,$hasDeparture?1:0,$reason?:null,$authority?:null,$chairpersonComments?:null,$chairpersonId,$chairpersonId,$status==='published'?$chairpersonId:null,$publishedAt]);
                }
                $pdo->commit();
                header('Location: e4_verdict.php?project_id='.$projectId.'&saved=1'); exit;
            } catch (Throwable $error) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                log_workflow_database_error('ceit_ur_e4','save_or_release',$error);
                $errors[] = $error instanceof RuntimeException ? $error->getMessage() : 'The CEIT-UR-E4 could not be saved.';
            }
        }
    }
}
$isPublished = ($record['status'] ?? '') === 'published';
$gateConfirmed = count(array_filter(array_keys(e4_gate_requirements()), static fn(string $key): bool => !empty($savedGate[$key])));
$finalScore = is_numeric($record['final_score'] ?? null) ? (float)$record['final_score'] : ($panel['calculated_score'] !== null ? (float)$panel['calculated_score'] : null);
$verdict = $finalScore !== null ? e4_official_verdict($finalScore) : null;
$releaseErrors = e4_release_validation(
    $panel,
    $savedGate,
    $savedHearing,
    $savedRevisions,
    $savedSignatures,
    is_numeric($record['final_score'] ?? null) ? (float)$record['final_score'] : NAN,
    (string)($record['departure_reason'] ?? ''),
    (string)($record['departure_authority'] ?? '')
);
$recordReady = $record && !$releaseErrors;
$gateReady = $record && $gateConfirmed === count(e4_gate_requirements())
    && trim((string)($savedGate['venue'] ?? '')) !== ''
    && e4_gate_times_valid($savedGate);
$recordFinalScore = is_numeric($record['final_score'] ?? null) ? (float)$record['final_score'] : null;
$verdictReady = $record && $panel['complete'] && $recordFinalScore !== null
    && is_finite($recordFinalScore) && $recordFinalScore >= 0 && $recordFinalScore <= 100
    && ($panel['calculated_score'] === null || abs($recordFinalScore - (float)$panel['calculated_score']) <= 0.009
        || (trim((string)($record['departure_reason'] ?? '')) !== '' && trim((string)($record['departure_authority'] ?? '')) !== ''));
$revisionsReady = $record && ($recordFinalScore === null || $recordFinalScore < 60 || $recordFinalScore >= 95
    || (trim((string)($savedRevisions['items'] ?? '')) !== '' && trim((string)($savedRevisions['routing'] ?? '')) !== ''));
$hearingFields = ['pack_version','private_start','private_end','adviser_withdrawal_return','recorder_minutes','essential_outcome','basis','selected_evidence','member_qa_record','public_summary'];
$hearingReady = $record && count(array_filter($hearingFields, static fn(string $key): bool => trim((string)($savedHearing[$key] ?? '')) !== '')) === count($hearingFields);
$signatureNames = ['proponent_1','proponent_2','adviser','chairperson','member_1','member_2'];
$signatureDates = array_map(static fn(string $key): string => $key . '_date', $signatureNames);
$signaturesReady = $record && count(array_filter($signatureNames, static fn(string $key): bool => trim((string)($savedSignatures[$key] ?? '')) !== '')) === count($signatureNames)
    && count(array_filter($signatureDates, static function (string $key) use ($savedSignatures): bool {
        $date = trim((string)($savedSignatures[$key] ?? ''));
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    })) === count($signatureDates);
$progressSteps = [
    ['Part 1: Gate Check', 'gate', $gateReady, $gateReady ? 'Completed' : $gateConfirmed . ' of 6 confirmed'],
    ['Part 2: Panel Scoring', 'scoring', (bool)$panel['complete'], $panel['complete'] ? 'Completed from E3' : count($panel['evaluations']) . ' / 3 submitted'],
    ['Part 3: Final Verdict', 'verdict', $verdictReady, $verdictReady ? 'Validated' : 'Pending validation'],
    ['Part 4: Revisions', 'revisions', $revisionsReady, $revisionsReady ? 'Validated' : 'Required details pending'],
    ['Hearing Record', 'hearing', $hearingReady, $hearingReady ? 'Validated' : 'Required details pending'],
    ['Part 5: Signatures', 'signatures', $signaturesReady, $signaturesReady ? 'Validated' : 'Signatures pending'],
    ['Preview E4', 'preview', (bool)$recordReady, $recordReady ? 'Ready for release' : 'Complete and validate remaining sections'],
];
$completedSteps = count(array_filter($progressSteps, static fn(array $step): bool => $step[2]));
$continueTab = 'preview';
foreach ($progressSteps as $step) {
    if (!$step[2]) {
        $continueTab = $step[1];
        break;
    }
}
$railCompletedSteps = (int)(bool)$finalSubmission + (int)(bool)$panel['complete'] + (int)(bool)$recordReady + (int)$isPublished;
$progress = (int)round(($completedSteps + (int)$isPublished) / (count($progressSteps) + 1) * 100);
$esc = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>CEIT-UR-E4 · Chairperson Portal</title><link rel="stylesheet" href="../assets/style.css?v=20261203"><link rel="stylesheet" href="dashboard-overview.css?v=20261202-3"><link rel="stylesheet" href="e4-verdict.css?v=20261205"></head>
<body class="dean-dashboard e4-chair-page"><div class="dashboard-layout dean-dashboard-layout">
  <?php $deanProfile = $_SESSION['user']; $unreadNotifications = 0; $activeChairNav = 'e4'; require __DIR__ . '/sidebar.php'; ?>
  <div class="main-content"><header class="dean-topbar"><button class="chair-mobile-toggle" type="button" aria-label="Open navigation" aria-controls="chairperson-sidebar" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><div class="dean-topbar-title"><strong>CEIT-UR-E4 Workspace</strong><small>Capstone Evaluation System · Chairperson Portal</small></div><div class="dean-topbar-actions"><div class="e4-chair-account"><span class="dean-account-avatar"><?=esc(strtoupper(substr((string)($deanProfile['full_name'] ?? 'C'),0,1)))?></span><span><strong><?=esc($deanProfile['full_name'] ?? 'Chairperson')?></strong><small>Chairperson</small></span></div></div></header>
<main class="e4-chair-shell">
  <header class="e4-page-heading"><div><span class="e4-eyebrow">FINAL HEARING · CHAIRPERSON WORKSPACE</span><h1>E4 — Panel’s Consolidated Verdict</h1><p>Complete the official gate, consolidated score, verdict, and released record.</p></div><a class="e4-back-link" href="dashboard.php">← Chairperson portal</a></header>
  <?php if ($success !== ''): ?><div class="e4-notice is-success" role="status"><?=esc($success)?></div><?php endif; ?>
  <?php if ($errors): ?><div class="e4-notice is-error" role="alert"><strong>Check the following before continuing:</strong><ul><?php foreach (array_unique($errors) as $error): ?><li><?=esc($error)?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <?php if ($projectId === 0): ?>
    <section class="e4-panel e4-project-picker"><div class="e4-panel-heading"><div><span class="e4-eyebrow">ASSIGNED FINAL HEARINGS</span><h2>Select a project</h2></div></div>
      <?php if (!$availableProjects): ?><p class="e4-empty-state">No Final Hearing projects are currently assigned to you as Chairperson.</p><?php else: ?>
        <div class="e4-project-list"><?php foreach ($availableProjects as $candidate): ?><a href="e4_verdict.php?project_id=<?=(int)$candidate['id']?>"><span><strong><?=esc($candidate['title'])?></strong><small><?=esc($candidate['code'] ?: $candidate['group_name'] ?: 'Final Hearing')?> · <?=esc($candidate['adviser'] ?: 'Adviser not listed')?></small></span><b>Open E4 →</b></a><?php endforeach; ?></div>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <?php $projectDate = trim((string)($project['defense_date'] ?? '')); $projectTime = trim((string)($project['defense_time'] ?? '')); $createdAt = (string)($finalSubmission['created_at'] ?? ''); $e3Count = count($panel['evaluations']); $isPanelChair = static fn(array $evaluation): bool => (int)$evaluation['evaluator_id'] === (int)$panel['chairperson_id']; ?>
    <section class="e4-progress-rail" aria-label="E4 release progress">
      <?php foreach ([['Final submission',(bool)$finalSubmission,$createdAt !== '' ? date('M j, Y',strtotime($createdAt)) : 'Received'],['E3 evaluations',(bool)$panel['complete'],$e3Count.' / 3 submitted'],['E4 consolidation',(bool)$recordReady,$isPublished ? 'Complete' : ($record ? 'Draft saved' : 'In progress')],['Released',$isPublished,$isPublished ? date('M j, Y',strtotime((string)$record['published_at'])) : 'Pending']] as $index => [$label,$done,$detail]): ?>
        <div class="e4-rail-step <?=$done?'is-done':($index===$railCompletedSteps?'is-current':'')?>"><span class="e4-rail-marker"><?=$done?'✓':$index+1?></span><span><strong><?=esc($label)?></strong><small><?=esc($detail)?></small></span></div>
      <?php endforeach; ?>
    </section>
    <div class="e4-workspace-grid"><div class="e4-workspace-main">
      <div class="e4-summary-grid">
        <section class="e4-panel e4-project-card"><div class="e4-panel-heading"><span class="e4-panel-icon">▤</span><div><span class="e4-eyebrow">PROJECT INFORMATION</span><h2><?=esc($project['title'])?></h2></div></div>
          <dl class="e4-project-details"><div><dt>Programme</dt><dd><?=esc($project['programme'] ?: 'Not recorded')?></dd></div><div><dt>Proponents</dt><dd><?=esc($project['members'] ?: $project['group_name'] ?: 'Not listed')?></dd></div><div><dt>Adviser</dt><dd><?=esc($project['adviser'] ?: 'Not listed')?></dd></div><div><dt>Hearing schedule</dt><dd><?=esc(trim($projectDate.' '.$projectTime) ?: 'Not scheduled')?></dd></div><div><dt>Final submission</dt><dd><?=esc($finalSubmission['original_filename'] ?? 'Received')?></dd></div></dl>
        </section>
        <section class="e4-panel e4-e3-card"><div class="e4-panel-heading"><span class="e4-panel-icon">◫</span><div><span class="e4-eyebrow">SOURCE RECORD · CEIT-UR-E3</span><h2>Panel scoring summary</h2></div><span class="e4-count-pill"><?=$e3Count?> / 3 received</span></div>
          <div class="e4-table-scroll"><table class="e4-data-table"><thead><tr><th>Role</th><th>Assigned evaluator</th><th>Verdict (E3)</th><th>Score / 100</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($panel['evaluations'] as $evaluation): ?><tr><td><?=$isPanelChair($evaluation)?'Chairperson':'Member'?></td><td><?=esc($evaluation['full_name'])?></td><td><?=esc(e3_verdict((float)$evaluation['total_score'])['label'])?></td><td><?=number_format((float)$evaluation['total_score'],2)?></td><td><span class="e4-signed-status">✓ Submitted</span></td></tr><?php endforeach; ?>
            <?php if ($e3Count < 3): ?><tr><td colspan="5" class="e4-pending-row">Waiting for the remaining submitted CEIT-UR-E3 sheets.</td></tr><?php endif; ?>
            <tr class="e4-average-row"><th colspan="3">Final Hearing average</th><td><?=$panel['calculated_score']===null?'Pending':number_format((float)$panel['calculated_score'],2)?></td><td><?=$panel['complete']?'Ready':'Pending'?></td></tr>
          </tbody></table></div>
        </section>
      </div>
      <section class="e4-panel e4-source-details"><details><summary><strong>Proposal Evaluation — Individual Evaluator Scores and Comments</strong><span>Reference only · does not determine the Final Hearing verdict</span></summary>
        <?php if (!$proposalDetails['evaluations']): ?><p class="e4-empty-state">No complete submitted evaluator sheets were found for the official Proposal submission.</p><?php else: ?>
          <?php foreach ($proposalDetails['evaluations'] as $proposalEvaluation): ?><details class="e4-evaluator-detail"><summary><?=esc($proposalEvaluation['evaluator_name'])?> · <?=number_format((float)$proposalEvaluation['total_score'],2)?> / 100</summary><div class="e4-table-scroll"><table class="e4-data-table"><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody><?php foreach ($proposalEvaluation['criterion_details'] as $code=>$detail): ?><tr><td><?=esc($code)?></td><td><?=esc($detail['label'])?></td><td><?=number_format((float)$detail['score'],2)?> / <?=number_format((float)$detail['maximum'],2)?></td><td><?=nl2br(esc($detail['comment'] !== '' ? $detail['comment'] : 'No comment recorded.'))?></td></tr><?php endforeach; ?></tbody></table></div><p><strong>Overall comments:</strong> <?=nl2br(esc(trim((string)($proposalEvaluation['overall_comments'] ?? '')) ?: 'No comment recorded.'))?></p><p><strong>Recommendations:</strong> <?=nl2br(esc(trim((string)($proposalEvaluation['recommendations'] ?? '')) ?: 'No recommendations recorded.'))?></p><p><strong>Required revisions:</strong> <?=nl2br(esc(trim((string)($proposalEvaluation['required_revisions'] ?? '')) ?: 'No revisions recorded.'))?></p></details><?php endforeach; ?>
        <?php endif; ?></details></section>
      <section class="e4-panel e4-source-details"><details><summary><strong>Final Hearing E3 — Individual Evaluator Scores and Comments</strong><span>Submitted CEIT-UR-E3 source sheets</span></summary>
        <?php foreach ($panel['evaluations'] as $evaluation): ?><details class="e4-evaluator-detail"><summary><?=esc($evaluation['full_name'])?> · <?=number_format((float)$evaluation['total_score'],2)?> / 100</summary><div class="e4-table-scroll"><table class="e4-data-table"><thead><tr><th>Item code</th><th>Criterion</th><th>Score</th><th>Evaluator comment</th></tr></thead><tbody><?php foreach ($evaluation['criterion_details'] as $code=>$detail): ?><tr><td><?=esc($code)?></td><td><?=esc($detail['label'])?></td><td><?=number_format((float)$detail['score'],2)?> / <?=number_format((float)$detail['maximum'],2)?></td><td><?=nl2br(esc($detail['comment'] !== '' ? $detail['comment'] : 'No comment recorded.'))?></td></tr><?php endforeach; ?></tbody></table><p><strong>General comments:</strong> <?=nl2br(esc(trim((string)($evaluation['remarks'] ?? '')) ?: 'No comment recorded.'))?></p><p><strong>Revisions:</strong> <?=nl2br(esc(trim((string)($evaluation['revisions'] ?? '')) ?: 'No revisions recorded.'))?></p></details><?php endforeach; ?>
      </details></section>
      <form method="post" id="e4-editor" class="e4-editor" action="e4_verdict.php?project_id=<?=$projectId?>" autocomplete="off" data-section-status="<?=esc(json_encode(['gate'=>$gateReady,'scoring'=>(bool)$panel['complete'],'verdict'=>$verdictReady,'revisions'=>$revisionsReady,'hearing'=>$hearingReady,'signatures'=>$signaturesReady,'preview'=>(bool)$recordReady], JSON_THROW_ON_ERROR))?>"><input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
        <nav class="e4-tabs" role="tablist" aria-label="CEIT-UR-E4 sections">
          <?php foreach (['gate'=>'1 · Gate Check','scoring'=>'2 · Panel Scoring','verdict'=>'3 · Verdict','revisions'=>'4 · Revisions','hearing'=>'Hearing Record','signatures'=>'5 · Signatures','preview'=>'Preview & Release'] as $key=>$label): ?><button type="button" class="e4-tab <?=$key==='gate'?'is-active':''?>" role="tab" id="e4-tab-<?=$key?>" aria-controls="e4-panel-<?=$key?>" aria-selected="<?=$key==='gate'?'true':'false'?>" data-e4-tab="<?=$key?>"><?=esc($label)?></button><?php endforeach; ?>
        </nav>
        <fieldset class="e4-fields" <?=$isPublished?'disabled':''?>><legend class="e4-visually-hidden">CEIT-UR-E4 editable record</legend>
          <section class="e4-tab-panel" id="e4-panel-gate" role="tabpanel" aria-labelledby="e4-tab-gate" data-e4-panel="gate">
            <div class="e4-panel-heading"><div><span class="e4-eyebrow">PART 1</span><h2>Gate check</h2></div><span class="e4-count-pill"><?=$gateConfirmed?> / 6 confirmed</span></div><p class="e4-section-note">Confirm the official requirements and record a concise evidence reference. Do not enter private deliberation notes here.</p>
            <div class="e4-gate-list"><div class="e4-gate-header"><span>Requirement</span><span>Confirmed</span><span>Evidence / remarks (optional)</span></div>
              <?php foreach (e4_gate_requirements() as $key=>$label): ?><div class="e4-gate-row"><label class="e4-gate-label" for="gate-<?=esc($key)?>"><span class="e4-document-mark">▤</span><?=esc($label)?></label><span class="e4-gate-check"><input id="gate-<?=esc($key)?>" type="checkbox" name="gate[<?=esc($key)?>]" value="1" <?=!empty($gate[$key])?'checked':''?> aria-label="Confirm <?=esc($label)?>"></span><label class="e4-visually-hidden" for="evidence-<?=esc($key)?>">Evidence reference for <?=esc($label)?></label><input id="evidence-<?=esc($key)?>" class="e4-input" type="text" name="gate_evidence[<?=esc($key)?>]" value="<?=esc($gate['evidence'][$key] ?? '')?>" placeholder="Reference or short note (optional)"></div><?php endforeach; ?>
            </div>
            <div class="e4-hearing-times"><label>Venue<input class="e4-input" name="venue" value="<?=esc($gate['venue'] ?? '')?>" placeholder="Room / venue"></label><label>Actual start<input class="e4-input" type="time" name="actual_start" value="<?=esc($gate['actual_start'] ?? '')?>"></label><label>Actual end<input class="e4-input" type="time" name="actual_end" value="<?=esc($gate['actual_end'] ?? '')?>"></label></div>
          </section>
          <section class="e4-tab-panel" id="e4-panel-scoring" role="tabpanel" aria-labelledby="e4-tab-scoring" data-e4-panel="scoring" hidden>
            <div class="e4-panel-heading"><div><span class="e4-eyebrow">PART 2</span><h2>Panel of evaluators — scoring</h2></div><span class="e4-count-pill"><?=$e3Count?> / 3 sheets received</span></div><p class="e4-section-note">Scores are read from submitted CEIT-UR-E3 sheets for this exact Final Hearing submission. They are not editable here.</p>
            <div class="e4-table-scroll"><table class="e4-data-table"><thead><tr><th>Role</th><th>Evaluator</th><th>Verdict (E3)</th><th>Score / 100</th><th>Sheet</th></tr></thead><tbody><?php foreach ($panel['evaluations'] as $evaluation): ?><tr><td><?=$isPanelChair($evaluation)?'Chairperson':'Member'?></td><td><?=esc($evaluation['full_name'])?></td><td><?=esc(e3_verdict((float)$evaluation['total_score'])['label'])?></td><td><?=number_format((float)$evaluation['total_score'],2)?></td><td>Submitted</td></tr><?php endforeach; ?><tr class="e4-average-row"><th colspan="3">Average</th><td><?=$panel['calculated_score']===null?'Pending':number_format((float)$panel['calculated_score'],2)?></td><td>/ 100</td></tr></tbody></table></div>
            <?php if (!$panel['complete']): ?><p class="e4-inline-warning">All three assigned evaluators must submit a valid E3 sheet before E4 can be released.</p><?php endif; ?>
          </section>
          <section class="e4-tab-panel" id="e4-panel-verdict" role="tabpanel" aria-labelledby="e4-tab-verdict" data-e4-panel="verdict" hidden>
            <div class="e4-panel-heading"><div><span class="e4-eyebrow">PART 3</span><h2>Final score and verdict</h2></div></div><p class="e4-section-note">Apply the official CEIT-UR-E4 score bands. The E3 average is preserved; any permitted departure requires its adopted authority and reasons.</p>
            <div class="e4-verdict-entry"><label for="final-score">Final calculated average <span>/ 100</span></label><input id="final-score" class="e4-score-input" type="number" name="final_score" min="0" max="100" step="0.01" value="<?=esc((string)($record['final_score'] ?? $panel['calculated_score'] ?? ''))?>"><div class="e4-score-band"><strong id="e4-verdict-label"><?=esc($verdict['label'] ?? 'Awaiting all E3 scores')?></strong><span id="e4-verdict-range"><?=esc($verdict['range'] ?? '—')?></span></div></div>
            <div class="e4-two-fields"><label>Reason for score / band departure<textarea class="e4-input" name="departure_reason" rows="3"><?=esc($record['departure_reason'] ?? '')?></textarea></label><label>Adopted authority<textarea class="e4-input" name="departure_authority" rows="3"><?=esc($record['departure_authority'] ?? '')?></textarea></label></div>
            <ol class="e4-band-reference"><li><strong>95–100</strong><span>PASSED / APPROVED (No Revision)</span></li><li><strong>80–&lt;95</strong><span>PASSED / APPROVED (Minor Revision)</span></li><li><strong>60–&lt;80</strong><span>PASSED / APPROVED (Major Revision)</span></li><li><strong>50–&lt;60</strong><span>REDEFENSE</span></li><li><strong>Below 50</strong><span>FAILED</span></li></ol>
          </section>
          <section class="e4-tab-panel" id="e4-panel-revisions" role="tabpanel" aria-labelledby="e4-tab-revisions" data-e4-panel="revisions" hidden>
            <div class="e4-panel-heading"><div><span class="e4-eyebrow">PART 4</span><h2>Revisions, comments and recommendations</h2></div></div><p class="e4-section-note">Enter Chairperson-approved instructions for release. Keep REQUIRED corrections distinct from OPTIONAL improvements; do not identify individual evaluators.</p>
            <label class="e4-block-label">Consolidated revision items<textarea class="e4-input" name="revisions_items" rows="8" placeholder="Item code — required correction or optional improvement"><?=esc($revisions['items'] ?? '')?></textarea></label>
            <label class="e4-block-label">Routing, verifier and deadline<textarea class="e4-input" name="revision_routing" rows="4" placeholder="Verifier, submission route, and due date when applicable"><?=esc($revisions['routing'] ?? '')?></textarea></label>
            <label class="e4-block-label">Chairperson working note (not shown to students)<textarea class="e4-input" name="chairperson_comments" rows="3"><?=esc($chairpersonComments)?></textarea></label><p class="e4-privacy-note">Revision forms and E5 follow the released verdict band. E5 is not a universal next step.</p>
          </section>
          <section class="e4-tab-panel" id="e4-panel-hearing" role="tabpanel" aria-labelledby="e4-tab-hearing" data-e4-panel="hearing" hidden>
            <div class="e4-panel-heading"><div><span class="e4-eyebrow">HEARING CONTINUATION</span><h2>Evidence and deliberation record</h2></div></div><p class="e4-section-note">The detailed hearing record stays in the controlled institutional file. Only the public summary below is included in the student-visible E4.</p>
            <div class="e4-two-fields"><label>Versioned pack<input class="e4-input" name="pack_version" value="<?=esc($hearing['pack_version'] ?? '')?>"></label><label>Recorder / minutes reference<input class="e4-input" name="recorder_minutes" value="<?=esc($hearing['recorder_minutes'] ?? '')?>"></label><label>Private session start<input class="e4-input" name="private_start" type="time" value="<?=esc($hearing['private_start'] ?? '')?>"></label><label>Private session end<input class="e4-input" name="private_end" type="time" value="<?=esc($hearing['private_end'] ?? '')?>"></label><label>Adviser withdrawal / return record<input class="e4-input" name="adviser_withdrawal_return" value="<?=esc($hearing['adviser_withdrawal_return'] ?? '')?>"></label><label>Essential outcome / disposition<select class="e4-input" name="essential_outcome"><option value="">Select disposition</option><?php foreach (['Met','Correction','Reassessment'] as $option): ?><option value="<?=esc($option)?>" <?=($hearing['essential_outcome'] ?? '') === $option ? 'selected' : ''?>><?=esc($option)?></option><?php endforeach; ?></select></label></div>
            <label class="e4-block-label">Basis (restricted hearing record)<textarea class="e4-input" name="basis" rows="3"><?=esc($hearing['basis'] ?? '')?></textarea></label><label class="e4-block-label">Selected claims / tests / evidence examined (restricted record)<textarea class="e4-input" name="selected_evidence" rows="3"><?=esc($hearing['selected_evidence'] ?? '')?></textarea></label><label class="e4-block-label">Member-specific examination record reference (restricted)<textarea class="e4-input" name="member_qa_record" rows="2"><?=esc($hearing['member_qa_record'] ?? '')?></textarea></label>
            <label class="e4-block-label e4-public-summary-label">Released evidence summary <span>Student-visible · required · do not include private comments or deliberations</span><textarea class="e4-input" name="public_summary" rows="4"><?=esc($hearing['public_summary'] ?? '')?></textarea></label>
          </section>
          <section class="e4-tab-panel" id="e4-panel-signatures" role="tabpanel" aria-labelledby="e4-tab-signatures" data-e4-panel="signatures" hidden>
            <div class="e4-panel-heading"><div><span class="e4-eyebrow">PART 5</span><h2>Signatures and acknowledgement</h2></div></div><p class="e4-section-note">Typed names are recorded as acknowledgements; they do not represent cryptographic signatures.</p>
            <div class="e4-signature-grid"><?php foreach ([['proponent_1','Proponent 1','proponent_1'],['proponent_2','Proponent 2','proponent_2'],['adviser','Adviser','adviser_signature'],['chairperson','Panel Chairperson','chairperson_signature'],['member_1','Panel Member 1','member_1_signature'],['member_2','Panel Member 2','member_2_signature']] as [$key,$label,$inputName]): ?><fieldset class="e4-signature-row"><legend><?=esc($label)?></legend><label>Name / typed acknowledgement<input class="e4-input" name="<?=esc($inputName)?>" value="<?=esc($signatures[$key] ?? ($key==='chairperson' ? ($_SESSION['user']['full_name'] ?? '') : ''))?>"></label><label>Date<input class="e4-input" type="date" name="<?=esc($key.'_date')?>" value="<?=esc($signatures[$key.'_date'] ?? '')?>"></label></fieldset><?php endforeach; ?></div>
          </section>
          <section class="e4-tab-panel" id="e4-panel-preview" role="tabpanel" aria-labelledby="e4-tab-preview" data-e4-panel="preview" hidden>
            <div class="e4-panel-heading"><div><span class="e4-eyebrow">OFFICIAL CEIT-UR-E4</span><h2>Preview and release</h2></div><span class="e4-status-pill <?=$isPublished?'is-released':'is-draft'?>"><?=$isPublished?'Released':'Draft'?></span></div>
            <p class="e4-section-note">The official record preserves the five-page CEIT-UR-E4 order. Student access is limited to this project’s released record and excludes restricted hearing notes and individual evaluator comments.</p>
            <?php if ($record): ?><a class="e4-secondary-button" href="view_e4_pdf.php?project_id=<?=$projectId?>" target="_blank" rel="noopener">View official five-page PDF preview</a><?php else: ?><p class="e4-inline-warning">Save a draft to preview the official PDF.</p><?php endif; ?>
            <?php if ($isPublished): ?><div class="e4-release-receipt"><strong>Record released</strong><span><?=esc(date('M j, Y · g:i A',strtotime((string)$record['published_at'])))?></span><small>This official release is immutable.</small></div><?php else: ?><div class="e4-release-checklist"><strong>Release checks</strong><span><?=$panel['complete']?'✓':'○'?> All three valid E3 sheets</span><span><?=$gateReady?'✓':'○'?> Six gate checks and hearing details</span><span><?=$verdictReady?'✓':'○'?> Final verdict and any required authority</span><span><?=$revisionsReady?'✓':'○'?> Revision requirements for this verdict</span><span><?=$hearingReady?'✓':'○'?> Hearing record and public summary</span><span><?=$signaturesReady?'✓':'○'?> Part 5 signatures and dates</span></div><?php endif; ?>
          </section>
        </fieldset>
        <?php if (!$isPublished): ?><div class="e4-form-actions"><button class="e4-secondary-button" type="submit" name="action" value="draft" formnovalidate>Save draft</button><button class="e4-primary-button" type="submit" name="action" value="publish" onclick="return confirm('Release this official CEIT-UR-E4? The released record is final and cannot be changed.');">Confirm and release</button></div><?php endif; ?>
      </form>
    </div>
    <aside class="e4-progress-card"><div class="e4-progress-heading"><span class="e4-eyebrow">E4 PROGRESS</span><strong><?=$progress?>%</strong></div><div class="e4-progress-track"><span style="width:<?=$progress?>%"></span></div>
      <ol><?php foreach ($progressSteps as $index => [$step,$tab,$done,$detail]): ?><li class="<?=$done?'is-complete':''?>"><span><?=$done?'✓':$index+1?></span><div><strong><?=esc($step)?></strong><small><?=esc($detail)?></small></div></li><?php endforeach; ?></ol>
      <div class="e4-progress-actions"><?php if ($isPublished): ?><a class="e4-primary-button" href="view_e4_pdf.php?project_id=<?=$projectId?>" target="_blank" rel="noopener">View released PDF</a><?php else: ?><button class="e4-secondary-button" type="submit" form="e4-editor" name="action" value="draft" formnovalidate>Save as Draft</button><button class="e4-secondary-button" type="button" data-e4-open-tab="<?=$esc($continueTab)?>">Continue Editing</button><button class="e4-secondary-button" type="button" data-e4-next-tab>Proceed to Next Part</button><button class="e4-primary-button" type="button" data-e4-open-tab="preview">Preview E4</button><?php endif; ?></div>
    </aside></div>
  <?php endif; ?>
</main></div></div>
<script>
(() => {
  const menuToggle = document.querySelector('.chair-mobile-toggle');
  const menuBackdrop = document.querySelector('.chair-mobile-backdrop');
  const setMenu = (open) => {
    document.body.classList.toggle('chair-nav-open', open);
    if (menuToggle) menuToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  };
  menuToggle?.addEventListener('click', () => setMenu(!document.body.classList.contains('chair-nav-open')));
  menuBackdrop?.addEventListener('click', () => setMenu(false));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') setMenu(false);
  });
  window.showSection = (section) => { window.location.href = 'dashboard.php#' + encodeURIComponent(section); return false; };
  const tabs = Array.from(document.querySelectorAll('[data-e4-tab]'));
  const panels = Array.from(document.querySelectorAll('[data-e4-panel]'));
  const form = document.getElementById('e4-editor');
  const sectionStatus = form ? JSON.parse(form.dataset.sectionStatus || '{}') : {};
  const initialFormState = form ? new URLSearchParams(new FormData(form)).toString() : '';
  const activate = (key) => {
    tabs.forEach((tab) => { const active = tab.dataset.e4Tab === key; tab.classList.toggle('is-active', active); tab.setAttribute('aria-selected', active ? 'true' : 'false'); tab.tabIndex = active ? 0 : -1; });
    panels.forEach((panel) => { panel.hidden = panel.dataset.e4Panel !== key; });
  };
  tabs.forEach((tab) => tab.addEventListener('click', () => activate(tab.dataset.e4Tab)));
  document.querySelectorAll('[data-e4-open-tab]').forEach((button) => button.addEventListener('click', () => { activate(button.dataset.e4OpenTab); document.getElementById('e4-tab-' + button.dataset.e4OpenTab)?.focus(); }));
  document.querySelectorAll('[data-e4-next-tab]').forEach((button) => button.addEventListener('click', () => {
    const active = tabs.findIndex((tab) => tab.getAttribute('aria-selected') === 'true');
    const activeKey = tabs[active]?.dataset.e4Tab;
    if (!activeKey || !sectionStatus[activeKey]) {
      window.alert('Complete and save this section before proceeding to the next part.');
      return;
    }
    if (new URLSearchParams(new FormData(form)).toString() !== initialFormState) {
      window.alert('Save your draft before proceeding. Your unsaved information will remain on this page.');
      return;
    }
    const next = tabs[Math.min(active + 1, tabs.length - 1)];
    if (next) { activate(next.dataset.e4Tab); next.focus(); }
  }));
  const score = document.getElementById('final-score');
  const label = document.getElementById('e4-verdict-label');
  const range = document.getElementById('e4-verdict-range');
  const bands = [[95,'PASSED / APPROVED (No Revision)','95–100'],[80,'PASSED / APPROVED (Minor Revision)','80–<95'],[60,'PASSED / APPROVED (Major Revision)','60–<80'],[50,'REDEFENSE','50–<60'],[0,'FAILED','Below 50']];
  score?.addEventListener('input', () => { const value = Number(score.value); const band = bands.find(([minimum]) => value >= minimum); if (band) { label.textContent = band[1]; range.textContent = band[2]; } });
})();
</script></body></html>