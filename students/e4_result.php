<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/student_auth.php';
require_once __DIR__ . '/../php/e4.php';
require_once __DIR__ . '/../php/submissions.php';
$user = require_approved_student($pdo);
$projectStmt = $pdo->prepare(
    'SELECT p.*, u.department AS programme
     FROM projects p
     LEFT JOIN users u ON u.id = p.student_id AND u.role = ?
     WHERE p.student_id = ? LIMIT 1'
);
$projectStmt->execute(['student', (int)$user['id']]);
$project = $projectStmt->fetch(PDO::FETCH_ASSOC) ?: null;
$finalSubmission = null;
$e3Record = null;
$record = null;
$gate = [];
$hearing = [];
$revisions = ['items'=>'','routing'=>''];
if ($project) {
    $finalSubmission = latest_stage_submission($pdo, (int)$project['id'], 'final');
    if ($finalSubmission) {
        $e3Stmt = $pdo->prepare(
            'SELECT * FROM e3_final_verdicts
             WHERE project_id = ? AND final_submission_id = ? AND published_at IS NOT NULL
             ORDER BY id DESC LIMIT 1'
        );
        $e3Stmt->execute([(int)$project['id'], (int)$finalSubmission['id']]);
        $e3Record = $e3Stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if ($finalSubmission && e4_table_available($pdo)) {
        $stmt = $pdo->prepare('SELECT v.* FROM ceit_ur_e4_verdicts v WHERE v.project_id=? AND v.final_submission_id=? AND v.status=? AND v.published_at IS NOT NULL LIMIT 1');
        $stmt->execute([(int)$project['id'], (int)$finalSubmission['id'], 'published']);
        $record = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
}
if ($record) {
    $gate = json_decode((string)$record['gate_check_json'], true) ?: [];
    $hearing = json_decode((string)$record['hearing_json'], true) ?: [];
    $revisions = json_decode((string)$record['revisions_json'], true) ?: $revisions;
}
$publicRevisionItems = [];
foreach (preg_split('/\R/u', (string)($revisions['items'] ?? '')) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || preg_match('/\[Source:/i', $line)) continue;
    if (preg_match('/^(.+?)\s+[—–-]\s+(.*)$/u', $line, $matches)) $publicRevisionItems[] = ['code'=>trim($matches[1]), 'text'=>trim($matches[2])];
    else $publicRevisionItems[] = ['code'=>'Revision', 'text'=>$line];
}
$score = $record && is_numeric($record['final_score']) ? (float)$record['final_score'] : null;
$e3Score = $e3Record && is_numeric($e3Record['calculated_score'] ?? null) ? (float)$e3Record['calculated_score'] : null;
$e4Average = $record && is_numeric($record['calculated_score']) ? (float)$record['calculated_score'] : null;
$verdict = $score !== null ? e4_official_verdict($score) : null;
$e3Verdict = $e3Record['verdict_label'] ?? null;
$e3SubmittedCount = 0;
if ($project && $finalSubmission) {
    $countStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM e3_evaluations
         WHERE project_id = ? AND final_submission_id = ? AND status = ?'
    );
    $countStmt->execute([(int)$project['id'], (int)$finalSubmission['id'], 'submitted']);
    $e3SubmittedCount = (int)$countStmt->fetchColumn();
}
$proposalComplete = $project && !empty($project['proposal_confirmed_at']) && !empty($project['proposal_official_verdict']);
$displayName = trim((string)($user['full_name'] ?? 'Student')) ?: 'Student';
$initial = strtoupper(substr($displayName, 0, 1));
$view = 'e4';
$unreadNotificationCount = 0;
$formatDate = static function ($value): string {
    if (!$value || strtotime((string)$value) === false) return 'Not recorded';
    return date('M j, Y', strtotime((string)$value));
};
$esc = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>E4 Consolidated Verdict · Student Portal</title><link rel="stylesheet" href="../assets/style.css?v=20261203-csucc"><link rel="stylesheet" href="student-portal-theme.css?v=20261203"><link rel="stylesheet" href="e4-result.css?v=20261205"></head>
<body class="student-portal e4-student-page"><div class="student-shell">
<?php require __DIR__ . '/sidebar.php'; ?>
<main class="student-main"><header class="student-topbar"><div><span class="eyebrow">CAPSTONE EVALUATION SYSTEM</span><strong>Student Portal</strong></div><div class="student-account"><span class="student-avatar"><?=esc($initial)?></span><span><strong><?=esc($displayName)?></strong><small><?=esc($project['programme'] ?? 'Student')?></small></span></div></header>
<div class="student-content">
  <div class="student-page-heading e4-student-heading"><div><span class="eyebrow">FINAL HEARING · CEIT-UR-E4</span><h1>Welcome, <?=esc($displayName)?></h1><p>Track your evaluation progress and view your official released Final Hearing record.</p></div><?php if ($record): ?><span class="status-pill success">● Released</span><?php else: ?><span class="status-pill info">● Pending</span><?php endif; ?></div>
  <?php if (!$project): ?>
    <section class="portal-panel e4-student-empty"><span class="e4-student-mark">▤</span><h2>No project is linked to your account</h2><p>Your CEIT-UR-E4 will appear here after a project and Final Hearing record are available.</p><a class="btn ghost" href="student_dashboard.php?view=overview">Back to dashboard</a></section>
  <?php else: ?>
    <section class="portal-panel e4-project-summary"><div class="e4-summary-icon">▤</div><div><span class="eyebrow">PROJECT INFORMATION</span><h2><?=esc($project['title'])?></h2><dl><div><dt>Programme</dt><dd><?=esc($project['programme'] ?: 'Not recorded')?></dd></div><div><dt>Proponents</dt><dd><?=esc($project['members'] ?: $project['group_name'] ?: 'Not listed')?></dd></div><div><dt>Adviser</dt><dd><?=esc($project['adviser'] ?: 'Not listed')?></dd></div></dl></div></section>
    <section class="portal-panel e4-flow-panel"><div class="panel-heading"><div><span class="eyebrow">YOUR EVALUATION FLOW</span><h2>Final Hearing to verdict</h2></div></div><ol class="e4-student-flow"><li class="<?=$proposalComplete?'is-done':''?>"><span><?=$proposalComplete?'✓':'1'?></span><strong>Proposal</strong><small><?=$proposalComplete?'Completed':'Pending'?></small></li><li class="<?=$e3Record?'is-done':''?>"><span><?=$e3Record?'✓':'2'?></span><strong>E3 · Final Hearing</strong><small><?=$e3Record?'Completed':'In progress'?></small></li><li class="<?=$record?'is-current':''?>"><span><?=$record?'✓':'3'?></span><strong>E4 · Consolidated Verdict</strong><small><?=$record?'Released':'Pending release'?></small></li><li class="<?=($score !== null && $score >= 60 && $score < 95)?'is-next':''?>"><span>4</span><strong>E5 · Revisions</strong><small><?= $score === null ? 'If required by verdict' : ($score >= 95 ? 'Not required' : ($score >= 60 ? 'As specified' : 'Not applicable')) ?></small></li></ol></section>
    <section class="portal-panel e4-e3-result"><div class="panel-heading"><div><span class="eyebrow">CEIT-UR-E3</span><h2>Final Hearing result</h2></div><span class="e4-mini-status"><?=$e3Record?'Completed':'Pending'?></span></div><div class="e4-result-stat"><span>Panel average</span><strong><?=$e3Score === null?'Pending':number_format($e3Score,2)?><small><?=$e3Score === null?'':' / 100'?></small></strong></div><div class="e4-result-line"><span>Panel verdict</span><strong><?=esc($e3Verdict ?: 'Pending')?></strong></div><div class="e4-result-line"><span>Date completed</span><strong><?=esc($formatDate($e3Record['published_at'] ?? null))?></strong></div></section>
    <?php if (!$record): ?>
      <section class="portal-panel e4-pending-card"><div class="e4-pending-icon">◷</div><div><span class="eyebrow">OFFICIAL RECORD</span><h2>CEIT-UR-E4 is not released yet</h2><p>The student portal only displays the official E4 after the assigned Chairperson releases it. Draft scores, gate evidence, panel identities, and deliberation notes remain private.</p></div></section>
    <?php else: ?>
      <?php $gateLabels = e4_gate_requirements(); $publishedLabel = $formatDate($record['published_at']); $schedule = trim((string)($gate['venue'] ?? '').' · '.(string)($gate['actual_start'] ?? '').'–'.(string)($gate['actual_end'] ?? '')); ?>
      <div class="e4-student-result-grid">
        <div class="e4-result-side">
          <section class="portal-panel e4-release-card"><div class="panel-heading"><div><span class="eyebrow">OFFICIAL RELEASE</span><h2>E4 · Consolidated Verdict</h2></div><span class="e4-mini-status is-released">Released</span></div><div class="e4-result-line"><span>Final calculated average</span><strong><?=number_format($e4Average ?? 0,2)?> / 100</strong></div><div class="e4-result-line"><span>Adopted final score</span><strong><?=number_format($score ?? 0,2)?> / 100</strong></div><div class="e4-result-line"><span>Official verdict</span><strong class="e4-verdict-chip"><?=esc($record['verdict_label'] ?? $verdict['label'] ?? 'Recorded')?></strong></div><div class="e4-result-line"><span>Released on</span><strong><?=esc($publishedLabel)?></strong></div><a class="e4-download-button" href="view_e4_pdf.php?project_id=<?=(int)$project['id']?>&amp;download=1" target="_blank" rel="noopener">⇩ Download official PDF</a></section>
        </div>
        <section class="portal-panel e4-details-panel"><nav class="e4-student-tabs" role="tablist" aria-label="Released E4 details"><?php foreach (['overview'=>'E4 Overview','gate'=>'Gate Check','scores'=>'Panel Scores','revisions'=>'Revisions','hearing'=>'Hearing Record'] as $key=>$label): ?><button type="button" class="<?=$key==='overview'?'is-active':''?>" role="tab" id="e4-student-tab-<?=$key?>" aria-controls="e4-student-panel-<?=$key?>" aria-selected="<?=$key==='overview'?'true':'false'?>" data-student-tab="<?=$key?>"><?=esc($label)?></button><?php endforeach; ?></nav>          <section class="e4-student-tab-panel" id="e4-student-panel-overview" role="tabpanel" aria-labelledby="e4-student-tab-overview" data-student-panel="overview">
            <header class="e4-verdict-banner"><div><span class="eyebrow">CEIT-UR-E4 · FINAL HEARING</span><h2>Panel’s consolidated verdict</h2><p>Official record · <?=esc($project['code'] ?? 'Final Hearing')?></p></div><span class="e4-mini-status is-released">✓ Released</span></header>
            <div class="e4-final-score"><div><span>Final calculated average</span><strong><?=number_format($e4Average ?? 0,2)?><small> / 100</small></strong></div><div><span>Adopted final score</span><strong><?=number_format($score ?? 0,2)?><small> / 100</small></strong></div><div><span>Final verdict</span><strong class="e4-verdict-chip"><?=esc($record['verdict_label'] ?? $verdict['label'] ?? 'Recorded')?></strong></div></div>
            <section class="e4-revision-section"><h3>Revisions, comments and recommendations</h3><?php if ($publicRevisionItems): ?><div class="e4-revisions-table-wrap"><table class="e4-revisions-table"><thead><tr><th>Item code</th><th>Released instructions</th><th>Due</th></tr></thead><tbody><?php foreach ($publicRevisionItems as $item): ?><tr><th><?=esc($item['code'])?></th><td><?=nl2br(esc($item['text']))?></td><td><?=esc(trim((string)($revisions['routing'] ?? '')) ?: 'Not specified')?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="e4-no-revisions">No revision items were included in the released record.</p><?php endif; ?></section>
            <div class="e4-next-step"><strong>Next step</strong><p><?php if ($score >= 95): ?>No E5 revision record is required for this verdict. Continue the remaining documentary and clearance requirements.<?php elseif ($score >= 80): ?>Complete the released minor corrections by the stated deadline and verifier. Use E5 only if your Chairperson routes the corrections for E5 verification.<?php elseif ($score >= 60): ?>Complete the listed major technical revisions and follow the Chairperson’s E5 verification instructions before routing the documents.<?php elseif ($score >= 50): ?>A renewed oral or technical assessment is required. Follow the Chairperson’s instructions for a fresh CEIT-UR-E2 and repeat hearing.<?php else: ?>Follow the institutional review, second-defense, and course rules before re-enrolment or selecting a new topic.<?php endif; ?>
              <?php if ($score >= 60 && $score < 95): ?><button type="button" class="e4-next-step-link" data-student-open-tab="revisions">View released revision instructions</button><?php elseif ($score >= 50 && $score < 60): ?><a class="e4-next-step-link" href="e3_result.php">Review your E3 Final Hearing result</a><?php elseif ($score < 50): ?><a class="e4-next-step-link" href="student_dashboard.php?view=history">View evaluation history</a><?php endif; ?>
            </div>
          </section>
          <section class="e4-student-tab-panel" id="e4-student-panel-gate" role="tabpanel" aria-labelledby="e4-student-tab-gate" data-student-panel="gate" hidden><span class="eyebrow">PART 1 · RELEASED RECORD</span><h2>Gate check</h2><p class="e4-safe-note">Official confirmation status only. Evidence references and restricted hearing notes are not shown in the student portal.</p><ul class="e4-gate-status-list"><?php foreach ($gateLabels as $key=>$label): ?><li><span class="<?=$gate[$key] ?? false?'is-confirmed':'is-unconfirmed'?>"><?=$gate[$key] ?? false?'✓':'—'?></span><span><?=esc($label)?></span><strong><?=$gate[$key] ?? false?'Confirmed':'Not confirmed'?></strong></li><?php endforeach; ?></ul></section>
          <section class="e4-student-tab-panel" id="e4-student-panel-scores" role="tabpanel" aria-labelledby="e4-student-tab-scores" data-student-panel="scores" hidden><span class="eyebrow">PART 2 · SOURCE RECORD</span><h2>Panel scoring</h2><p>The CEIT-UR-E3 sheets have been consolidated for your Final Hearing. Individual evaluator scores, comments, and identities are not displayed in this student view.</p><div class="e4-score-summary"><div><span>Submitted CEIT-UR-E3 sheets</span><strong><?=esc($e3SubmittedCount)?> / 3</strong></div><div><span>Final Hearing panel average</span><strong><?=number_format($e3Score ?? 0,2)?> / 100</strong></div><div><span>CEIT-UR-E3 status</span><strong><?=esc($e3Record ? 'Completed' : 'Pending')?></strong></div></div></section>
          <section class="e4-student-tab-panel" id="e4-student-panel-revisions" role="tabpanel" aria-labelledby="e4-student-tab-revisions" data-student-panel="revisions" hidden><span class="eyebrow">PART 4 · RELEASED INSTRUCTIONS</span><h2>Revisions and recommendations</h2><?php if ($publicRevisionItems): ?><div class="e4-revisions-table-wrap"><table class="e4-revisions-table"><thead><tr><th>Item code</th><th>Released instructions</th><th>Due</th></tr></thead><tbody><?php foreach ($publicRevisionItems as $item): ?><tr><th><?=esc($item['code'])?></th><td><?=nl2br(esc($item['text']))?></td><td><?=esc(trim((string)($revisions['routing'] ?? '')) ?: 'Not specified')?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="e4-no-revisions">No revision items were included in the released record.</p><?php endif; ?><?php if (trim((string)($revisions['routing'] ?? '')) !== ''): ?><div class="e4-routing-note"><strong>Routing and deadline</strong><p><?=nl2br(esc($revisions['routing']))?></p></div><?php endif; ?></section>
          <section class="e4-student-tab-panel" id="e4-student-panel-hearing" role="tabpanel" aria-labelledby="e4-student-tab-hearing" data-student-panel="hearing" hidden><span class="eyebrow">HEARING RECORD</span><h2>Released hearing summary</h2><dl class="e4-public-hearing"><div><dt>Venue / actual start / actual end</dt><dd><?=esc($schedule !== ' · –' ? $schedule : 'Not recorded')?></dd></div><div><dt>Essential outcome</dt><dd><?=esc($hearing['essential_outcome'] ?? 'Recorded')?></dd></div><div><dt>Released evidence summary</dt><dd><?=nl2br(esc($hearing['public_summary'] ?? 'No public summary was recorded.'))?></dd></div><div><dt>Release date</dt><dd><?=esc($publishedLabel)?></dd></div></dl><p class="e4-safe-note">Private deliberations, member-specific examination records, and internal evidence references remain in the restricted institutional record.</p></section>
        </section>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div></main></div>
<script>
(() => {
  const tabs = Array.from(document.querySelectorAll('[data-student-tab]'));
  const panels = Array.from(document.querySelectorAll('[data-student-panel]'));
  const activate = (tab) => {
    const key = tab.dataset.studentTab;
    tabs.forEach((item) => { const active = item === tab; item.classList.toggle('is-active', active); item.setAttribute('aria-selected', active ? 'true' : 'false'); item.tabIndex = active ? 0 : -1; });
    panels.forEach((panel) => { panel.hidden = panel.dataset.studentPanel !== key; });
  };
  tabs.forEach((tab) => tab.addEventListener('click', () => activate(tab)));
  document.querySelectorAll('[data-student-open-tab]').forEach((button) => button.addEventListener('click', () => {
    const target = tabs.find((tab) => tab.dataset.studentTab === button.dataset.studentOpenTab);
    if (target) { activate(target); target.focus(); }
  }));
})();
</script></body></html>