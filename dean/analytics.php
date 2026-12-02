<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/fuzzy_engine.php';
require_once __DIR__ . '/../php/analytics_e3_verdicts.php';
require_once __DIR__ . '/auth.php';
require_dean_access();

$filters = [
    'from' => trim((string) ($_GET['from'] ?? '')),
    'to' => trim((string) ($_GET['to'] ?? '')),
    'evaluator' => (int) ($_GET['evaluator'] ?? 0),
    'type' => in_array($_GET['type'] ?? 'all', ['all', 'proposal', 'final'], true) ? (string) ($_GET['type'] ?? 'all') : 'all',
    'rating' => trim((string) ($_GET['rating'] ?? '')),
];
$isValidDate = static function (string $date): bool {
    $parsed = DateTime::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date;
};
if (!$isValidDate($filters['from'])) $filters['from'] = '';
if (!$isValidDate($filters['to'])) $filters['to'] = '';

$evaluators = $pdo->query("SELECT id, full_name FROM users WHERE role = 'evaluator' OR (role = 'dean' AND can_evaluate = 1) ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
$evaluationQuery = "SELECT 'proposal' AS evaluation_type, e.project_id, e.evaluator_id, e.total_score, COALESCE(e.submitted_at,e.created_at) AS created_at, p.code, p.title, u.full_name AS evaluator_name
    FROM proposal_evaluations e INNER JOIN projects p ON p.id = e.project_id INNER JOIN users u ON u.id = e.evaluator_id
    INNER JOIN student_submissions s ON s.id=e.proposal_submission_id AND s.project_id=e.project_id AND s.stage='proposal'
    WHERE e.status='submitted' AND s.id=(SELECT MAX(s2.id) FROM student_submissions s2 WHERE s2.project_id=e.project_id AND s2.stage='proposal')
      AND EXISTS (SELECT 1 FROM evaluator_assignments a WHERE a.project_id=e.project_id AND a.evaluator_id=e.evaluator_id)
    UNION ALL
    SELECT 'final' AS evaluation_type, e.project_id, e.evaluator_id, e.total_score, COALESCE(e.submitted_at,e.created_at) AS created_at, p.code, p.title, u.full_name AS evaluator_name
    FROM e3_evaluations e INNER JOIN projects p ON p.id = e.project_id INNER JOIN users u ON u.id = e.evaluator_id
    INNER JOIN student_submissions s ON s.id=e.final_submission_id AND s.project_id=e.project_id AND s.stage='final'
    WHERE e.status='submitted' AND s.id=(SELECT MAX(s2.id) FROM student_submissions s2 WHERE s2.project_id=e.project_id AND s2.stage='final')
      AND EXISTS (SELECT 1 FROM final_defense_evaluator_assignments a WHERE a.project_id=e.project_id AND a.final_submission_id=e.final_submission_id AND a.evaluator_id=e.evaluator_id)";
$evaluationRows = $pdo->query($evaluationQuery)->fetchAll(PDO::FETCH_ASSOC);
$projectRatings = analytics_published_e3_verdicts($pdo);
$filteredRows = array_values(array_filter($evaluationRows, static function ($row) use ($filters, $projectRatings): bool {
    $createdAt = substr((string) $row['created_at'], 0, 10);
    if ($filters['from'] !== '' && $createdAt < $filters['from']) return false;
    if ($filters['to'] !== '' && $createdAt > $filters['to']) return false;
    if ($filters['evaluator'] > 0 && (int) $row['evaluator_id'] !== $filters['evaluator']) return false;
    if ($filters['type'] !== 'all' && $row['evaluation_type'] !== $filters['type']) return false;
    if ($filters['rating'] !== '' && ($projectRatings[(int) $row['project_id']] ?? '') !== $filters['rating']) return false;
    return true;
}));

$evaluatorStats = [];
$proposalScoreValues = [];
$finalScoreValues = [];
$filteredProjectIds = [];
foreach ($filteredRows as $row) {
    $evaluatorId = (int) $row['evaluator_id'];
    if (!isset($evaluatorStats[$evaluatorId])) {
        $evaluatorStats[$evaluatorId] = ['full_name' => $row['evaluator_name'], 'proposal_evals' => 0, 'final_evals' => 0];
    }
    $evaluatorStats[$evaluatorId][$row['evaluation_type'] . '_evals']++;
    $filteredProjectIds[(int) $row['project_id']] = true;
    if ($row['total_score'] !== null) {
        if ($row['evaluation_type'] === 'proposal') $proposalScoreValues[] = (float) $row['total_score'];
        else $finalScoreValues[] = (float) $row['total_score'];
    }
}
$evals = array_values($evaluatorStats);
$dist = [];
// Date, evaluator and type filters select matching evaluation records; with no
// such filters, include published E3 verdicts even without matching evaluations.
$hasEvaluationFilters = $filters['from'] !== '' || $filters['to'] !== '' || $filters['evaluator'] > 0 || $filters['type'] !== 'all';
$verdictProjectIds = $hasEvaluationFilters ? array_keys($filteredProjectIds) : array_keys($projectRatings);
foreach ($verdictProjectIds as $projectId) {
    $rating = $projectRatings[$projectId] ?? null;
    if ($rating !== null && ($filters['rating'] === '' || $rating === $filters['rating'])) $dist[$rating] = ($dist[$rating] ?? 0) + 1;
}
$dist = array_map(static fn($rating, $count) => ['rating' => $rating, 'cnt' => $count], array_keys($dist), array_values($dist));
$totalEvaluations = count($filteredRows);
$avgProposal = $proposalScoreValues ? round(array_sum($proposalScoreValues) / count($proposalScoreValues), 2) : null;
$avgFinal = $finalScoreValues ? round(array_sum($finalScoreValues) / count($finalScoreValues), 2) : null;
$totalRated = array_sum(array_map(static fn($row) => (int) $row['cnt'], $dist));
$ratingOptions = array_values(array_unique(array_values($projectRatings)));
sort($ratingOptions);

?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Analytics</title>
<link rel="stylesheet" href="../assets/style.css?v=20261202-csucc">
<link rel="stylesheet" href="analytics.css?v=20261202">
<link rel="icon" type="image/png" href="../favicon.png?v=20261016">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head><body class="dean-module-page dean-analytics-page">
    <header class="analytics-heading"><span class="analytics-heading-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18M7 16v-4m5 4V7m5 9V4"/></svg></span><div><span class="analytics-eyebrow">CHAIRPERSON PORTAL</span><h1>Analytics</h1><p>Explore evaluator activity, scores and final ratings.</p></div></header>
    <section class="analytics-filter-card" aria-label="Analytics filters">
      <form class="analytics-filter-toolbar" method="get"><input type="hidden" name="embedded" value="1"><label>From<input type="date" name="from" value="<?=esc($filters['from'])?>"></label><label>To<input type="date" name="to" value="<?=esc($filters['to'])?>"></label><label>Evaluator<select name="evaluator"><option value="0">All evaluators</option><?php foreach ($evaluators as $evaluator): ?><option value="<?=esc($evaluator['id'])?>" <?=$filters['evaluator'] === (int) $evaluator['id'] ? 'selected' : ''?>><?=esc($evaluator['full_name'])?></option><?php endforeach; ?></select></label><label>Evaluation Type<select name="type"><option value="all" <?=$filters['type'] === 'all' ? 'selected' : ''?>>All types</option><option value="proposal" <?=$filters['type'] === 'proposal' ? 'selected' : ''?>>Proposal</option><option value="final" <?=$filters['type'] === 'final' ? 'selected' : ''?>>Final Hearing</option></select></label><label>Final Rating<select name="rating"><option value="">All ratings</option><?php foreach ($ratingOptions as $rating): ?><option value="<?=esc($rating)?>" <?=$filters['rating'] === $rating ? 'selected' : ''?>><?=esc($rating)?></option><?php endforeach; ?></select></label><button class="btn primary" type="submit">Apply Filters</button><a class="btn ghost" href="analytics.php?embedded=1">Reset</a></form>
      <p class="analytics-filter-note"><span aria-hidden="true">ⓘ</span> Evaluation Type refers to the stage of assessment: Proposal or Final Hearing.</p>
    </section>
    <div class="analytics-summary" aria-label="Analytics summary">
      <article><span class="analytics-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5h6M9 9h6M9 13h6M9 17h4"/></svg></span><div><span>Total Evaluations</span><strong><?=esc($totalEvaluations)?></strong><small>Records matching current filters</small></div></article>
      <article><span class="analytics-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/></svg></span><div><span>Average Proposal Score</span><strong><?= $avgProposal === null ? '&mdash;' : esc($avgProposal) ?><small>/ 100</small></strong><small>Filtered proposal evaluations</small></div></article>
      <article><span class="analytics-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h8l4 4v14H6zM14 3v5h4M9 12h6M9 16h6"/></svg></span><div><span>Average Final Hearing Score</span><strong><?= $avgFinal === null ? '&mdash;' : esc($avgFinal) ?><small>/ 100</small></strong><small>Filtered Final Hearing evaluations</small></div></article>
      <article><span class="analytics-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="5"/><path d="m8 12-1 9 5-3 5 3-1-9"/></svg></span><div><span>Rated Projects</span><strong><?=esc($totalRated)?></strong><small>Matching projects with a final rating</small></div></article>
    </div>
    <div class="analytics-grid"><section class="analytics-card"><h2>Evaluations by Evaluator</h2><p>Compare Proposal and Final Hearing evaluation records.</p><?php if (!$evals): ?><div class="dean-empty-state">No evaluations match these filters.</div><?php else: ?><div class="analytics-chart"><canvas id="evalByEval" role="img" aria-label="Proposal and Final Hearing evaluation counts by evaluator"></canvas></div><?php endif; ?></section><section class="analytics-card"><h2>Final Rating Distribution</h2><p>Published official Final Hearing verdicts for matching projects.</p><?php if (!$dist): ?><div class="dean-empty-state"><?= $hasEvaluationFilters || $filters['rating'] !== '' ? 'No published Final Hearing verdicts match these filters.' : 'No published Final Hearing verdicts yet.' ?></div><?php else: ?><div class="analytics-chart analytics-chart-donut"><canvas id="ratingDist" role="img" aria-label="Distribution of published official Final Hearing verdicts"></canvas></div><?php endif; ?></section></div>
  <script>
    const evals = <?=json_encode($evals, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)?>;
  const labels = evals.map(e=>e.full_name);
    if (document.getElementById('evalByEval')) new Chart(document.getElementById('evalByEval'),{type:'bar',data:{labels,datasets:[{label:'Proposal evaluations',data:evals.map(e=>Number(e.proposal_evals)),backgroundColor:'#006b45',borderRadius:4},{label:'Final Hearing evaluations',data:evals.map(e=>Number(e.final_evals)),backgroundColor:'#78b84b',borderRadius:4}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'bottom'}},scales:{x:{title:{display:true,text:'Evaluator'},grid:{display:false}},y:{title:{display:true,text:'Evaluations'},beginAtZero:true,ticks:{precision:0},grid:{color:'#edf1f3'}}}}});

    const dist = <?=json_encode($dist, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)?>;
  const rlabels = dist.map(d=>d.rating);
  const rdata = dist.map(d=>d.cnt);
    if (document.getElementById('ratingDist')) new Chart(document.getElementById('ratingDist'),{type:'doughnut',data:{labels:rlabels,datasets:[{data:rdata,backgroundColor:['#007b50','#70ae4d','#004f37','#a4ce79','#4f9075'],borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,cutout:'68%',plugins:{legend:{position:'bottom'}}}});
  </script>
</body></html>
