<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/submissions.php';
require_once __DIR__ . '/../php/final_defense_assignments.php';
require_once __DIR__ . '/../php/e4.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'dean') {
    header('Location: ../index.php');
    exit;
}

$chairpersonId = (int) $_SESSION['user']['id'];
$deanProfileStmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id=? AND role=? LIMIT 1');
$deanProfileStmt->execute([$chairpersonId, 'dean']);
$deanProfile = $deanProfileStmt->fetch(PDO::FETCH_ASSOC) ?: ['full_name' => 'IT Chairperson', 'email' => ''];
$displayName = (string) $deanProfile['full_name'];
$displayEmail = (string) $deanProfile['email'];
$projects = [];

try {
    $stmt = $pdo->prepare(
        'SELECT DISTINCT p.*
         FROM projects p
         INNER JOIN final_defense_evaluator_assignments a ON a.project_id=p.id
         WHERE a.assigned_by=? ORDER BY p.id DESC'
    );
    $stmt->execute([$chairpersonId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $project) {
        $submission = latest_stage_submission($pdo, (int) $project['id'], 'final');
        if (!$submission || !e4_authorized_chairperson($pdo, (int) $project['id'], (int) $submission['id'], $chairpersonId)) {
            continue;
        }
        $project['final_submission_id'] = (int) $submission['id'];
        $project['e4_status'] = 'Assigned';
        if (e4_table_available($pdo)) {
            $recordStmt = $pdo->prepare('SELECT status FROM ceit_ur_e4_verdicts WHERE project_id=? AND final_submission_id=? LIMIT 1');
            $recordStmt->execute([(int) $project['id'], (int) $submission['id']]);
            $recordStatus = (string) $recordStmt->fetchColumn();
            if ($recordStatus === 'published') $project['e4_status'] = 'Submitted';
            elseif ($recordStatus === 'draft') $project['e4_status'] = 'Draft';
        }
        $panel = e4_panel_data($pdo, (int) $project['id'], (int) $submission['id']);
        $project['panel_complete'] = $panel['complete'];
        $projects[] = $project;
    }
} catch (Throwable $error) {
    error_log('[chairperson workspace] ' . $error->getMessage());
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Evaluation Workspace</title>
  <link rel="stylesheet" href="../assets/style.css?v=20261202-csucc">
  <link rel="stylesheet" href="../evaluator/evaluator-content.css?v=20261202">
  <link rel="stylesheet" href="../evaluator/evaluator-typography.css?v=20261202">
  <link rel="stylesheet" href="../evaluator/evaluator-workspace.css?v=20261202-1">
</head>
<body class="evaluator-content-page">
  <div class="dashboard-layout evaluator-layout">
    <?php $activeChairNav = 'evaluation-workspace'; $unreadNotifications = 0; require __DIR__ . '/sidebar.php'; ?>
    <button class="chair-mobile-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button>
    <main class="main-content evaluation-workspace">
      <div class="evaluator-topbar">
        <button class="chair-mobile-toggle mobile-menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="chairperson-sidebar" aria-expanded="false">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </button>
        <div class="evaluator-topbar-end"><div class="account-avatar" aria-hidden="true"><?=esc(strtoupper(substr($displayName ?: 'C', 0, 1)))?></div><span><?=esc($displayName)?></span></div>
      </div>
      <header class="main-header">
        <div class="main-header-text"><span class="page-eyebrow">Final Hearing</span><h1>Evaluation <span>Workspace</span></h1><p>Complete the CEIT-UR-E4 Final Hearing evaluation for projects assigned to you as Panel Chairperson.</p></div>
        <div class="assigned-count"><span class="workspace-count-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5"/></svg></span><span><strong><?=count($projects)?></strong><span>assigned <?=count($projects) === 1 ? 'submission' : 'submissions'?></span></span></div>
      </header>
      <section class="work-panel" aria-labelledby="project-list-title">
        <div class="work-panel-head"><span class="workspace-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7Z"/></svg></span><div><h2 id="project-list-title">Assigned Final Hearing Projects</h2><p>Only projects where you are the assigned Final Hearing Chairperson are shown.</p></div></div>
        <?php if (!$projects): ?>
          <div class="empty-state"><div class="empty-state-mark" aria-hidden="true">⌑</div><h3>No submissions assigned yet</h3><p>Final Hearing submissions assigned to you will appear here.</p></div>
        <?php else: ?>
          <div class="table-scroll">
            <table class="data-table">
              <thead><tr><th>Project title</th><th>Group</th><th>Adviser</th><th>Defense date</th><th>CEIT-UR-E4 Status</th><th>Panel</th><th>Action</th></tr></thead>
              <tbody>
              <?php foreach ($projects as $project):
                $statusClass = strtolower(str_replace(' ', '-', (string) $project['e4_status']));
                $defenseDate = (string) ($project['defense_date'] ?? '');
              ?>
                <tr>
                  <td class="title-cell"><span class="project-title"><?=esc($project['title'])?></span></td>
                  <td><?=esc($project['group_name'] ?: 'Not set')?></td>
                  <td><?=esc($project['adviser'] ?: 'Not assigned')?></td>
                  <td><?= $defenseDate !== '' ? esc(date('M j, Y', strtotime($defenseDate))) : '<span class="muted-cell">Not set</span>' ?></td>
                  <td><span class="status-pill status-<?=esc($statusClass)?>"><?=esc($project['e4_status'])?></span></td>
                  <td><?= $project['panel_complete'] ? '<span class="muted-cell">Panel Completed</span>' : '<span class="muted-cell">Pending Panel Evaluation</span>' ?></td>
                  <td><a class="action-link" href="evaluate_selection.php?project_id=<?=esc($project['id'])?>">View E4 Evaluation</a></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </main>
  </div>
  <script src="../evaluator/evaluator-content.js?v=20261106" defer></script>
</body>
</html>
