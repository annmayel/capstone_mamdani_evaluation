<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/submissions.php';
require_once __DIR__ . '/../php/e4.php';
require_once __DIR__ . '/../php/e3.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'dean') {
    header('Location: ../index.php');
    exit;
}
$chairpersonId = (int) $_SESSION['user']['id'];
$projectId = (int) ($_GET['project_id'] ?? 0);
$projectStmt = $pdo->prepare('SELECT * FROM projects WHERE id=? LIMIT 1');
$projectStmt->execute([$projectId]);
$project = $projectStmt->fetch(PDO::FETCH_ASSOC);
$finalSubmission = $project ? latest_stage_submission($pdo, $projectId, 'final') : null;
if (!$project || !$finalSubmission || !e4_authorized_chairperson($pdo, $projectId, (int) $finalSubmission['id'], $chairpersonId)) {
    http_response_code(403);
    exit('Only the assigned Final Hearing Chairperson may access this project.');
}
$record = null;
if (e4_table_available($pdo)) {
    $recordStmt = $pdo->prepare('SELECT status FROM ceit_ur_e4_verdicts WHERE project_id=? AND final_submission_id=? LIMIT 1');
    $recordStmt->execute([$projectId, (int) $finalSubmission['id']]);
    $record = $recordStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$e4Status = $record ? (($record['status'] === 'published') ? 'Submitted' : 'Draft') : 'Assigned';
$panel = e4_panel_data($pdo, $projectId, (int) $finalSubmission['id']);
$profileStmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id=? AND role=? LIMIT 1');
$profileStmt->execute([$chairpersonId, 'dean']);
$profile = $profileStmt->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => 'IT Chairperson', 'email' => ''];
$name = (string) $profile['full_name'];
$email = (string) $profile['email'];
$defenseDate = trim((string) ($project['defense_date'] ?? ''));
$defenseDateLabel = $defenseDate !== '' && strtotime($defenseDate) !== false ? date('M j, Y', strtotime($defenseDate)) : 'Not scheduled';
$finalStatusLabel = $record && $record['status'] === 'published' ? 'Submitted' : ($record ? 'Draft' : 'Assigned');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Select Evaluation Type</title>
  <link rel="stylesheet" href="../assets/style.css?v=20261202-csucc">
  <link rel="stylesheet" href="../evaluator/evaluator-content.css?v=20261202">
  <link rel="stylesheet" href="../evaluator/evaluator-typography.css?v=20261202">
  <link rel="stylesheet" href="../evaluator/evaluate_selection.css?v=20261202-icons">
</head>
<body class="evaluator-content-page">
<div class="dashboard-layout evaluator-layout">
  <?php $activeChairNav = 'evaluation-workspace'; $unreadNotifications = 0; require __DIR__ . '/sidebar.php'; ?>
  <button class="chair-mobile-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>
  <main class="main-content selection-main">
    <div class="evaluator-topbar"><button class="chair-mobile-toggle mobile-menu-toggle" type="button" aria-label="Open navigation menu"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><div class="evaluator-topbar-end"><div class="account-avatar"><?=esc(strtoupper(substr($name ?: 'C', 0, 1)))?></div><span><?=esc($name)?></span></div></div>
    <a class="selection-back" href="evaluation_workspace.php"><span aria-hidden="true">&larr;</span> Evaluation Workspace</a>
    <header class="main-header selection-header"><div class="main-header-text"><span class="page-eyebrow">Evaluation workspace</span><h1><span class="selection-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m12 3 8 4-8 4-8-4 8-4Z"/><path d="m4 12 8 4 8-4"/><path d="m4 17 8 4 8-4"/></svg></span>Select Evaluation Type</h1><p>Choose the appropriate evaluation workflow for this capstone project.</p></div></header>
    <section class="selection-project-banner" aria-label="Project information">
      <div class="selection-project-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/></svg></div>
      <div class="selection-project-copy"><h2><?=esc((string) $project['title'])?></h2><div class="selection-project-meta"><span><b>Group</b> <?=esc((string) ($project['group_name'] ?? 'Not set'))?></span><span><b>Adviser</b> <?=esc((string) ($project['adviser'] ?? 'Not assigned'))?></span><span><b>Defense date</b> <?=esc($defenseDateLabel)?></span></div></div>
    </section>
    <section class="selection-grid" aria-label="Evaluation type">
      <article class="selection-card selection-card-proposal is-locked" aria-disabled="true">
        <div class="selection-card-top"><div class="selection-card-icon proposal-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8l6 6v4"/><path d="M14 2v6h6M8 13h4M8 17h3"/></svg></div><div class="selection-card-heading"><h2>Proposal Evaluation</h2><p>CEIT-T07A</p></div><span class="selection-status status-not-assigned">Not Assigned</span></div>
        <p class="selection-description">You are assigned to Final Hearing only; proposal scoring is not part of this Chairperson assignment.</p>
        <dl class="selection-details"><div><dt>Rubric</dt><dd>CEIT-T07A Proposal Evaluation</dd></div><div><dt>Panel status</dt><dd>Not assigned to proposal panel</dd></div></dl>
        <span class="selection-action"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg> Proposal evaluation not assigned</span>
      </article>
      <a class="selection-card selection-card-final" href="e4_verdict.php?project_id=<?=$projectId?>">
        <div class="selection-card-top"><div class="selection-card-icon hearing-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 3h20M4 3v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V3M8 21l4-4 4 4M12 17v4"/><path d="M8 12l3-3 2 2 3-4"/></svg></div><div class="selection-card-heading"><h2>Final Hearing Evaluation</h2><p>CEIT-UR-E4</p></div><span class="selection-status status-<?=esc(strtolower(str_replace(' ', '-', $finalStatusLabel)))?>"><?=esc($finalStatusLabel)?></span></div>
        <p class="selection-description">Complete the official CEIT-UR-E4 Final Hearing evaluation and consolidated verdict.</p>
        <dl class="selection-details"><div><dt>Rubric</dt><dd>CEIT-UR-E4 Final Hearing</dd></div><div><dt>Total points</dt><dd>100 points</dd></div><div><dt>Status</dt><dd><?= $panel['complete'] ? 'Panel Completed' : 'Pending Panel Evaluation' ?></dd></div></dl>
        <span class="selection-action"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/></svg> <?= $record && $record['status'] === 'published' ? 'View Submitted Evaluation' : 'Open CEIT-UR-E4 Evaluation' ?></span>
      </a>
    </section>
  </main>
</div>
<script src="../evaluator/evaluator-content.js?v=20261124" defer></script>
</body>
</html>
