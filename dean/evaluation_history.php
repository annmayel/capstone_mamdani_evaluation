<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/submissions.php';
require_once __DIR__ . '/../php/e4.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'dean') {
    header('Location: ../index.php');
    exit;
}
$chairpersonId = (int) $_SESSION['user']['id'];
$profileStmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id=? AND role=? LIMIT 1');
$profileStmt->execute([$chairpersonId, 'dean']);
$profile = $profileStmt->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => 'IT Chairperson', 'email' => ''];
$rows = [];
$average = null;
$scoreTotal = 0.0;
$scoreCount = 0;
try {
    $stmt = $pdo->prepare(
        'SELECT DISTINCT p.* FROM projects p
         INNER JOIN final_defense_evaluator_assignments a ON a.project_id=p.id
         WHERE a.assigned_by=? ORDER BY p.id DESC'
    );
    $stmt->execute([$chairpersonId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $project) {
        $submission = latest_stage_submission($pdo, (int) $project['id'], 'final');
        if (!$submission || !e4_authorized_chairperson($pdo, (int) $project['id'], (int) $submission['id'], $chairpersonId)) continue;
        $record = null;
        if (e4_table_available($pdo)) {
            $recordStmt = $pdo->prepare('SELECT status, final_score, updated_at, published_at FROM ceit_ur_e4_verdicts WHERE project_id=? AND final_submission_id=? LIMIT 1');
            $recordStmt->execute([(int) $project['id'], (int) $submission['id']]);
            $record = $recordStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        }
        $score = $record && is_numeric($record['final_score'] ?? null) ? (float) $record['final_score'] : null;
        if ($score !== null) { $scoreTotal += $score; $scoreCount++; }
        $rows[] = [
            'project' => $project,
            'submission' => $submission,
            'record' => $record,
            'score' => $score,
            'status' => $record && $record['status'] === 'published' ? 'Completed' : ($record ? 'In Progress' : 'Not Started'),
            'date' => $record ? ($record['published_at'] ?: $record['updated_at']) : null,
        ];
    }
} catch (Throwable $error) {
    error_log('[chairperson history] ' . $error->getMessage());
}
if ($scoreCount) $average = $scoreTotal / $scoreCount;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Evaluation History</title>
  <link rel="stylesheet" href="../assets/style.css?v=20261202-csucc">
  <link rel="stylesheet" href="../evaluator/evaluator-content.css?v=20261202">
  <link rel="stylesheet" href="../evaluator/evaluator-typography.css?v=20261202">
  <link rel="stylesheet" href="../evaluator/evaluation-history.css?v=2">
</head>
<body class="evaluator-content-page">
<div class="dashboard-layout evaluator-layout">
<?php $activeChairNav='evaluation-history'; $unreadNotifications=0; require __DIR__.'/sidebar.php'; ?>
<button class="chair-mobile-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>
<main class="main-content history-page">
<div class="evaluator-topbar"><button class="chair-mobile-toggle mobile-menu-toggle" type="button" aria-label="Open navigation menu"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><div class="evaluator-topbar-end"><div class="account-avatar"><?=esc(strtoupper(substr((string)$profile['full_name'],0,1)))?></div><span><?=esc($profile['full_name'])?></span></div></div>
<header class="main-header history-heading"><div class="main-header-text"><span class="page-eyebrow">Your evaluation record</span><h1>Evaluation <span>History</span></h1><p>A record of CEIT-UR-E4 evaluations completed for your assigned Final Hearing projects.</p></div></header>
<section class="history-metrics" aria-label="Evaluation summary">
  <article class="history-metric"><span class="history-metric-icon">E4</span><div><span>Total Evaluations</span><strong><?=count($rows)?></strong></div></article>
  <article class="history-metric"><span class="history-metric-icon">✓</span><div><span>Submitted</span><strong><?=count(array_filter($rows, static fn($row) => $row['status'] === 'Completed'))?></strong></div></article>
  <article class="history-metric"><span class="history-metric-icon">◷</span><div><span>In Progress</span><strong><?=count(array_filter($rows, static fn($row) => $row['status'] === 'In Progress'))?></strong></div></article>
  <article class="history-metric"><span class="history-metric-icon">★</span><div><span>Average Score</span><strong><?= $average === null ? '—' : esc(number_format($average,2)) ?></strong></div></article>
</section>
<section class="history-panel">
<div class="history-panel-head"><span class="history-panel-icon">E4</span><div><h2>CEIT-UR-E4 Records</h2><p>View your assigned Final Hearing evaluation records.</p></div></div>
<?php if (!$rows): ?>
  <div class="empty-state"><h3>No assigned projects yet</h3><p>Final Hearing records assigned to you will appear here.</p></div>
<?php else: ?>
<div class="history-table-scroll"><table class="history-table"><thead><tr><th>Project Title</th><th>Group</th><th>Status</th><th>Final Score</th><th>Last Evaluated</th><th>Action</th></tr></thead><tbody>
<?php foreach ($rows as $row): $project=$row['project']; ?>
<tr><td class="history-project"><?=esc($project['title'])?></td><td><?=esc($project['group_name'] ?: 'Not set')?></td><td><span class="history-badge is-<?=esc(strtolower(str_replace(' ','_',$row['status'])))?>"><?=esc($row['status'])?></span></td><td><?= $row['score'] === null ? '—' : esc(number_format($row['score'],2).' / 100') ?></td><td><?= $row['date'] ? esc(date('M j, Y', strtotime($row['date']))) : '—' ?></td><td><a class="history-action" href="evaluate_selection.php?project_id=<?=esc($project['id'])?>">View Details</a></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>
</main></div>
<script src="../evaluator/evaluator-content.js?v=20261106" defer></script>
</body></html>
