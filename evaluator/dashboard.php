<?php
require_once __DIR__ . '/../config.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'evaluator') { header('Location: ../index.php'); exit; }
$uid = $_SESSION['user']['id'];
$evaluatorUser = $_SESSION['user'] ?? [];

$evaluatorFullName = trim((string)($evaluatorUser['full_name'] ?? 'Evaluator'));
$evaluatorEmail = trim((string)($evaluatorUser['email'] ?? ''));
$evaluatorInitial = strtoupper(substr($evaluatorFullName ?: 'E', 0, 1));
$displayName = $evaluatorFullName ?: 'Evaluator';
$evaluationError = $_GET['evaluation_error'] ?? '';
$projects = $pdo->prepare(
  'SELECT p.*, a.status AS assignment_status, a.created_at AS assigned_at,
    EXISTS(SELECT 1 FROM evaluations_project ep WHERE ep.project_id = p.id AND ep.evaluator_id = a.evaluator_id) AS has_project_evaluation,
    EXISTS(SELECT 1 FROM evaluations_paper er WHERE er.project_id = p.id AND er.evaluator_id = a.evaluator_id) AS has_paper_evaluation
   FROM projects p INNER JOIN evaluator_assignments a ON a.project_id = p.id
   WHERE a.evaluator_id = ? ORDER BY p.id DESC'
);
$projects->execute([$uid]);
$projects = $projects->fetchAll(PDO::FETCH_ASSOC);
$assignedProjectIds = array_map(static fn($project) => (int) $project['id'], $projects);
$pendingProjectReviews = count(array_filter($projects, static fn($project) => empty($project['has_project_evaluation'])));
$pendingPaperReviews = count(array_filter($projects, static fn($project) => empty($project['has_paper_evaluation'])));
$completedEvaluations = count(array_filter($projects, static fn($project) => !empty($project['has_project_evaluation']) && !empty($project['has_paper_evaluation'])));
$averageScore = 0;
if ($assignedProjectIds) {
  $marks = implode(',', array_fill(0, count($assignedProjectIds), '?'));
  $averageStmt = $pdo->prepare("SELECT AVG(total_score) FROM evaluations_project WHERE evaluator_id = ? AND project_id IN ($marks)");
  $averageStmt->execute(array_merge([$uid], $assignedProjectIds));
  $averageScore = round((float) ($averageStmt->fetchColumn() ?: 0), 2);
}
$displayEmail = $evaluatorEmail ?: 'No email available';
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Capstone Evaluation System - Evaluator Portal</title>
  <link rel="stylesheet" href="../assets/style.css?v=20261202-csucc">
  <link rel="stylesheet" href="evaluator-typography.css?v=20261202">
<link rel="icon" type="image/png" href="../favicon.png?v=20261016">
</head>
<body class="evaluator-dashboard-page">
  <div class="dashboard-layout evaluator-layout">
    <?php $sidebarActive = 'dashboard'; $sidebarName = $displayName; $sidebarEmail = $displayEmail; require __DIR__ . '/sidebar.php'; ?>
<div class="main-content">
      <div class="main-header">
        <div class="main-header-text">
          <h1>Welcome back, <?=esc($displayName)?>!</h1>
          <p>Here are your assigned projects for evaluation.</p>
        </div>
        <div class="main-header-actions">
          <div class="date-selector">📅 This Week</div>
          <button class="btn-export">📥 Export Report</button>
        </div>
      </div>
      <?php if ($evaluationError === 'not_assigned'): ?><div class="home-alert" style="margin-bottom:18px;">This project is not assigned to your evaluator account. Ask the Dean to assign it to you, then open the evaluation tab again.</div><?php endif; ?>
      <div class="stat-grid">
        <div class="stat-card-v2">
          <span class="dashboard-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg></span>
          <div class="card-title">Assigned Projects</div>
          <div class="card-value"><?=esc(count($projects))?></div>
          <div class="trend">Assigned to you</div>
        </div>
        <div class="stat-card-v2">
          <span class="dashboard-kpi-icon is-pending" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 9h6M9 13h6M9 17h4"/></svg></span>
          <div class="card-title">Pending Reviews</div>
          <div class="card-value"><?=esc($pendingProjectReviews + $pendingPaperReviews)?></div>
          <div class="trend">Project + paper reviews</div>
        </div>
        <div class="stat-card-v2">
          <span class="dashboard-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg></span>
          <div class="card-title">Completed</div>
          <div class="card-value"><?=esc($completedEvaluations)?></div>
          <div class="trend">Completed assignments</div>
        </div>
        <div class="stat-card-v2">
          <span class="dashboard-kpi-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 20v-6h3v6M10 20V9h3v11M16 20V4h3v16M3 20h18"/></svg></span>
          <div class="card-title">Avg Score Given</div>
          <div class="card-value"><?=esc(number_format($averageScore, 2))?> <small>/ 100</small></div>
          <div class="trend">Current average</div>
        </div>
      </div>
      <div class="table-container" id="assigned-projects">
        <div class="dashboard-projects-heading">
          <h3>Assigned Projects for Evaluation</h3>
          <div class="dashboard-project-controls">
            <label class="dashboard-search-label" for="dashboard-project-search">Search projects</label>
            <input id="dashboard-project-search" type="search" placeholder="Search title, group, or adviser" autocomplete="off" aria-controls="dashboard-project-rows">
            <label class="dashboard-search-label" for="dashboard-status-filter">Filter by status</label>
            <select id="dashboard-status-filter" aria-controls="dashboard-project-rows"><option value="">All statuses</option></select>
          </div>
        </div>
        <div class="dashboard-project-table-scroll"><table>
          <thead>
            <tr><th>Title</th><th>Group</th><th>Adviser</th><th>Defense Date</th><th>Status</th><th>Actions</th></tr>
          </thead>
          <tbody id="dashboard-project-rows">
            <?php foreach($projects as $p): ?>
              <tr>
                <td><?=esc($p['title'])?></td>
                <td><?=esc($p['group_name'])?></td>
                <td><?=esc($p['adviser'])?></td>
                <td><?=esc($p['defense_date'])?></td>
                <td><span style="color: #F59E0B; font-weight: 600;"> <?=esc(ucwords(str_replace('_', ' ', $p['assignment_status'] ?? 'assigned')))?> </span></td>
                <td>
                  <a href="evaluate_selection.php?project_id=<?=esc($p['id'])?>" class="evaluate-submission-action"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M13 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h7M13 3l4 4h-4zM8 10h5M8 14h4M14 18l1-3 5-5 2 2-5 5z"/></svg><span>Evaluate Submission</span><svg class="evaluate-submission-chevron" viewBox="0 0 24 24" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg></a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table></div>
        <p class="dashboard-search-empty" id="dashboard-search-empty" role="status" hidden>No projects match your search and filter.</p>
      </div>
    </div>

  </div>
<script>
(() => {
  const search = document.getElementById('dashboard-project-search');
  const filter = document.getElementById('dashboard-status-filter');
  const rows = Array.from(document.querySelectorAll('#dashboard-project-rows tr'));
  const empty = document.getElementById('dashboard-search-empty');
  const normalize = value => value.trim().toLocaleLowerCase();
  const statuses = new Map();
  rows.forEach(row => { const label = row.cells[4].textContent.trim(); if (label) statuses.set(normalize(label), label); });
  [...statuses].sort((a, b) => a[1].localeCompare(b[1])).forEach(([value, label]) => filter.add(new Option(label, value)));
  const update = () => {
    const query = normalize(search.value);
    let visible = 0;
    rows.forEach(row => {
      const matchesText = [0, 1, 2].some(index => normalize(row.cells[index].textContent).includes(query));
      const matchesStatus = !filter.value || normalize(row.cells[4].textContent) === filter.value;
      row.hidden = !(matchesText && matchesStatus);
      if (!row.hidden) visible++;
    });
    empty.hidden = rows.length === 0 || visible > 0;
  };
  search.addEventListener('input', update);
  filter.addEventListener('change', update);
})();
</script>
</body></html>
