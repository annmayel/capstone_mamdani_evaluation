<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/evaluator_history.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'evaluator') { header('Location: ../index.php'); exit; }
$evaluatorId=(int)$_SESSION['user']['id'];
try { $history=evaluator_history_load($pdo,$evaluatorId); }
catch (Throwable $error) { error_log('[evaluator history] '.$error->getMessage()); http_response_code(503); exit('Evaluation records are temporarily unavailable.'); }
$displayName=trim((string)($_SESSION['user']['full_name']??''))?:'Evaluator';
$displayEmail=trim((string)($_SESSION['user']['email']??''))?:'No email available';
$stageLabel=['completed'=>'Completed','in_progress'=>'In Progress','not_started'=>'Not Started'];
$progressLabel=['completed'=>'Completed','ongoing'=>'Ongoing','not_started'=>'Not Started'];
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Evaluation History</title>
<link rel="stylesheet" href="../assets/style.css?v=20261202-csucc"><link rel="stylesheet" href="evaluator-content.css?v=20261202"><link rel="stylesheet" href="evaluator-typography.css?v=20261202"><link rel="stylesheet" href="evaluation-history.css?v=1"><link rel="icon" type="image/png" href="../favicon.png?v=20261016"></head>
<body class="evaluator-content-page"><div class="dashboard-layout evaluator-layout">
<?php $sidebarActive='history';$sidebarName=$displayName;$sidebarEmail=$displayEmail;require __DIR__.'/sidebar.php'; ?>
<button class="sidebar-backdrop" type="button" aria-label="Close navigation" tabindex="-1"></button><main class="main-content history-page">
<div class="evaluator-topbar"><button class="mobile-menu-toggle" type="button" aria-label="Open navigation menu" aria-controls="evaluator-sidebar" aria-expanded="false"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg></button><div class="evaluator-topbar-end"><div class="account-avatar" aria-hidden="true"><?=esc(strtoupper(substr($displayName,0,1)))?></div><span><?=esc($displayName)?></span></div></div>
<header class="main-header history-heading"><div class="main-header-text"><span class="page-eyebrow">Your evaluation record</span><h1>Evaluation <span>History</span></h1><p>A record of evaluations you have completed for each assigned capstone project, including Proposal and Final Hearing.</p></div></header>
<section class="history-metrics" aria-label="Evaluation summary">
<?php foreach ([['Total Evaluations',$history['total_count'],'▤'],['Proposal Evaluations',$history['proposal_count'],'▧'],['Final Hearing Evaluations',$history['final_count'],'⚑'],['Average Score',$history['average']===null?'—':number_format($history['average'],2),'☆']] as [$label,$value,$icon]): ?>
<article class="history-metric"><span class="history-metric-icon" aria-hidden="true"><?=esc($icon)?></span><div><span><?=esc($label)?></span><strong><?=esc($value)?></strong></div></article><?php endforeach; ?>
</section>
<section class="history-panel" aria-labelledby="history-title"><div class="history-panel-head"><span class="history-panel-icon" aria-hidden="true">▤</span><div><h2 id="history-title">Evaluation Records</h2><p>View the evaluation history of your assigned capstone projects.</p></div></div>
<p class="history-note">Counts use your latest submitted evaluation per project and stage; the average uses available scores from those evaluations. An overall score combining both stages is not defined. Score filters match either submitted stage, or the selected stage. Score sorting uses the highest or lowest available stage score.</p>
<div class="history-filters" aria-label="Evaluation history filters">
<div class="history-field history-search"><label for="history-search">Search records</label><input id="history-search" type="search" placeholder="Project title or group" data-history-filter="search"></div>
<div class="history-field"><label for="history-stage">Evaluation stage</label><select id="history-stage" data-history-filter="stage"><option value="">All stages</option><option value="proposal">Proposal</option><option value="final">Final Hearing</option></select></div>
<div class="history-field"><label for="history-score-min">Score at least</label><input id="history-score-min" type="number" min="0" max="100" step="0.01" placeholder="0" data-history-filter="score-min"></div>
<div class="history-field"><label for="history-score-max">Score at most</label><input id="history-score-max" type="number" min="0" max="100" step="0.01" placeholder="100" data-history-filter="score-max"></div>
<div class="history-field"><label for="history-date-from">Date from</label><input id="history-date-from" type="date" data-history-filter="date-from"></div><div class="history-field"><label for="history-date-to">Date to</label><input id="history-date-to" type="date" data-history-filter="date-to"></div>
<div class="history-field"><label for="history-status">Status</label><select id="history-status" data-history-filter="status"><option value="">All statuses</option><option value="completed">Completed</option><option value="ongoing">Ongoing</option><option value="not_started">Not Started</option></select></div>
<div class="history-field"><label for="history-sort">Sort by</label><select id="history-sort" data-history-filter="sort"><option value="">Newest first</option><option value="date-oldest">Oldest first</option><option value="score-high">Score: high to low</option><option value="score-low">Score: low to high</option><option value="title-asc">Project: A to Z</option></select></div><button class="history-reset" type="button" data-history-reset>Reset filters</button>
</div>
<?php if (!$history['rows']): ?><div class="empty-state"><h3>No assigned projects yet</h3><p>Assigned projects and your evaluation records will appear here.</p></div><?php else: ?>
<div class="history-table-scroll"><table class="history-table" aria-describedby="history-range"><thead><tr><th scope="col">Project Title</th><th scope="col">Group</th><th scope="col">Proposal</th><th scope="col">Final Hearing</th><th scope="col">Overall Score</th><th scope="col">Last Evaluated</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody>
<?php foreach($history['rows'] as $row): $date=$row['last_evaluated'];$dateKey=$date?substr($date,0,10):''; ?>
<tr data-history-record data-title="<?=esc($row['title'])?>" data-search="<?=esc($row['title'].' '.($row['group_name']??''))?>" data-proposal="<?=esc($row['proposal_state'])?>" data-final="<?=esc($row['final_state'])?>" data-proposal-score="<?=esc($row['proposal_score']??'')?>" data-final-score="<?=esc($row['final_score']??'')?>" data-date="<?=esc($dateKey)?>" data-status="<?=esc($row['progress'])?>">
<td class="history-project"><?=esc($row['title'])?></td><td><?=esc($row['group_name']?:'Not set')?></td>
<?php foreach(['proposal','final'] as $stage): ?><td><span class="history-badge is-<?=esc($row[$stage.'_state'])?>"><?=esc($stageLabel[$row[$stage.'_state']])?></span><small class="history-stage-score"><?=$row[$stage.'_score']===null?'—':esc(number_format($row[$stage.'_score'],2))?> / 100</small></td><?php endforeach; ?>
<td><span title="No combined Proposal and Final Hearing score is defined">—</span></td><td><?=$date && strtotime($date)!==false?esc(date('M j, Y',strtotime($date))):'—'?></td><td><span class="history-badge is-<?=esc($row['progress'])?>"><?=esc($progressLabel[$row['progress']])?></span></td><td><a class="history-action" href="evaluate_selection.php?project_id=<?=esc($row['id'])?>">View Details</a></td></tr><?php endforeach; ?>
<tr data-history-empty hidden><td colspan="8">No projects match these filters. Adjust or reset your filters.</td></tr></tbody></table></div>
<div class="history-footer"><span id="history-range" aria-live="polite"></span><label>Rows <select data-history-page-size aria-label="Rows per page"><option>10</option><option>25</option><option>50</option></select></label><nav data-history-pagination aria-label="History list pages"></nav></div>
<?php endif; ?></section></main></div><script src="evaluator-content.js?v=20261106" defer></script><script src="evaluation-history.js?v=1" defer></script></body></html>
