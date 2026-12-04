<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/project_links.php';
require_once __DIR__ . '/auth.php';
require_dean_access();

$schemaError = false;
try {
  $submissionUrlColumn = $pdo->query("SHOW COLUMNS FROM student_submissions LIKE 'submission_url'")->fetch(PDO::FETCH_ASSOC);
  $submissionUrlSelect = $submissionUrlColumn ? 's.submission_url' : 'NULL AS submission_url';
  $projectLinkColumns = $pdo->query("SHOW COLUMNS FROM projects WHERE Field IN ('google_drive_url', 'github_url', 'other_project_url')")->fetchAll(PDO::FETCH_COLUMN);
  $driveUrlSelect = in_array('google_drive_url', $projectLinkColumns, true) ? 'p.google_drive_url' : 'NULL AS google_drive_url';
  $githubUrlSelect = in_array('github_url', $projectLinkColumns, true) ? 'p.github_url' : 'NULL AS github_url';
  $otherUrlSelect = in_array('other_project_url', $projectLinkColumns, true) ? 'p.other_project_url' : 'NULL AS other_project_url';
  $stmt = $pdo->query(
    "SELECT p.*, p.id AS project_id, s.id AS submission_id, s.stage AS submission_stage, s.status AS submission_status, s.original_filename, {$submissionUrlSelect}, {$driveUrlSelect}, {$githubUrlSelect}, {$otherUrlSelect}, s.created_at AS submitted_at,
        (SELECT GROUP_CONCAT(DISTINCT assigned_user.full_name ORDER BY assigned_user.full_name SEPARATOR ', ')
         FROM evaluator_assignments assigned
         INNER JOIN users assigned_user ON assigned_user.id = assigned.evaluator_id
         WHERE assigned.project_id = p.id) AS evaluators
     FROM projects p
     LEFT JOIN student_submissions s ON s.id = (
       SELECT latest_submission.id
       FROM student_submissions latest_submission
       WHERE latest_submission.project_id = p.id
       ORDER BY latest_submission.created_at DESC, latest_submission.id DESC
       LIMIT 1
     )
     ORDER BY s.created_at DESC, p.id DESC"
  );
  $submissions = $stmt->fetchAll(PDO::FETCH_ASSOC);
  $submissionsByProject = [];
  $projectIds = array_values(array_filter(array_map(static fn($row) => (int) $row['project_id'], $submissions)));
  if ($projectIds) {
    $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
    $resourceUrlSelect = $submissionUrlColumn ? 'ss.submission_url' : 'NULL AS submission_url';
    $resourceStmt = $pdo->prepare("SELECT ss.id, ss.project_id, ss.stage, ss.original_filename, {$resourceUrlSelect}, ss.created_at, ss.status FROM student_submissions ss WHERE ss.project_id IN ({$placeholders}) ORDER BY ss.created_at DESC, ss.id DESC");
    $resourceStmt->execute($projectIds);
    foreach ($resourceStmt->fetchAll(PDO::FETCH_ASSOC) as $resource) {
      $submissionsByProject[(int) $resource['project_id']][] = $resource;
    }
  }
} catch (PDOException $exception) {
  $schemaError = true;
  $submissions = [];
  $submissionsByProject = [];
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Capstone Submissions</title>
  <link rel="stylesheet" href="../assets/style.css?v=20261204-scroll">
  <link rel="stylesheet" href="submissions.css?v=20261202-2">
  <link rel="icon" type="image/png" href="../favicon.png?v=20261016">
  <script defer src="../assets/dean-table.js"></script><script defer src="submissions.js?v=20261202"></script>
</head>
<body class="dean-module-page dean-submissions-page">
<main class="submissions-shell">
  <section class="submissions-card" data-dean-table>
    <header class="submissions-header"><span class="submissions-header-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/></svg></span><div><h1>Capstone Submissions</h1><p>Manage and review submitted capstone documents (Proposal and Final Defense).</p></div></header>
    <?php if ($schemaError): ?><div class="home-alert">Submission storage is not configured. Run <code>sql/migrations/001_student_submissions.sql</code> in the <code>capstone_fuzzy_eval</code> database, then refresh this page.</div><?php endif; ?>
    <?php $statusOptions = []; foreach ($submissions as $item) { $status = trim((string) ($item['submission_status'] ?? '')); if ($status !== '') $statusOptions[$status] = true; } ksort($statusOptions); ?>
    <div class="submissions-content">
      <div class="submissions-toolbar" aria-label="Filter submissions">
        <label class="submissions-search"><span>Search</span><input type="search" data-table-search placeholder="Search title, code, file name or group"></label>
        <label><span>Latest stage</span><select data-table-filter="stage"><option value="">All stages</option><option value="proposal">Proposal</option><option value="final">Final Defense</option></select></label>
        <label><span>Latest status</span><select data-table-filter="status"><option value="">All statuses</option><?php foreach (array_keys($statusOptions) as $status): ?><option value="<?=esc($status)?>"><?=esc(ucwords(str_replace('_', ' ', $status)))?></option><?php endforeach; ?></select></label>
        <label><span>Latest submission date</span><input type="date" data-table-filter="date"></label>
        <button class="submissions-reset" type="button" data-submissions-reset>Reset</button>
      </div>
      <p class="submissions-scope">Each row represents a project. Filters, date, status and actions use its latest submission; earlier resources are listed for reference. Evaluators are project-level assignments.</p>
      <div class="submissions-table-scroll" role="region" aria-label="Capstone submissions table; scroll horizontally to view all columns" tabindex="0">
      <table class="submissions-table">
        <thead><tr><th>Submitted Resource</th><th>Project</th><th>Submitted</th><th>Status</th><th>Project Evaluators</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($submissions as $submission): ?>
          <?php
            $hasSubmission = !empty($submission['submission_id']);
            $stage = $hasSubmission ? (string) ($submission['submission_stage'] ?? '') : '';
            $isFinalDefense = ($submission['submission_stage'] ?? 'proposal') === 'final';
            $projectResources = $submissionsByProject[(int) $submission['project_id']] ?? [];
            $searchParts = [(string) ($submission['title'] ?? ''), (string) ($submission['code'] ?? ''), (string) ($submission['group_name'] ?? '')];
            foreach ($projectResources as $resource) $searchParts[] = (string) ($resource['original_filename'] ?? '');
            $rawStatus = (string) ($submission['submission_status'] ?? '');
            $statusClass = in_array($rawStatus, ['completed', 'evaluated', 'accepted'], true) ? 'is-complete' : (in_array($rawStatus, ['under_evaluation', 'revision_requested', 'revision_required'], true) ? 'is-progress' : '');
            $submittedAt = (string) ($submission['submitted_at'] ?? '');
            $time = $submittedAt !== '' ? strtotime($submittedAt) : false;
          ?>
          <tr data-table-row data-stage="<?=esc($stage)?>" data-status="<?=esc($rawStatus)?>" data-date="<?=esc(substr($submittedAt, 0, 10))?>" data-search="<?=esc(implode(' ', $searchParts))?>">
            <td><div class="submission-resources"><?php if ($projectResources): foreach ($projectResources as $resource): ?>
              <?php $resourceStage = ($resource['stage'] ?? '') === 'final' ? 'Final Defense' : (($resource['stage'] ?? '') === 'proposal' ? 'Proposal' : 'Stage unavailable'); ?>
              <div class="submission-resource"><span class="submission-stage <?= $resourceStage === 'Final Defense' ? 'is-final' : '' ?>"><?=esc($resourceStage)?></span><?php if ((int) $resource['id'] === (int) $submission['submission_id']): ?> <span class="submission-latest">Latest</span><?php endif; ?>
                <?php if (!empty($resource['original_filename'])): ?><div class="submission-file"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/></svg><div><strong class="submission-filename" title="<?=esc($resource['original_filename'])?>"><?=esc($resource['original_filename'])?></strong><small>PDF submitted by student</small></div></div><?php endif; ?>
                <?php if (!empty($resource['original_filename'])): ?><button class="resource-preview" type="button" data-preview-submission="<?=esc($resource['id'])?>" aria-label="View <?=esc($resourceStage)?> PDF: <?=esc($resource['original_filename'])?>">View PDF</button><?php endif; ?>
                <?php if (!empty($resource['submission_url'])): ?><?php if (fuzzy_project_link_is_valid((string) $resource['submission_url'])): ?><a href="<?=esc($resource['submission_url'])?>" target="_blank" rel="noopener">Open project resource link</a><small>Project resource link</small><?php else: ?><small>Resource link unavailable: invalid URL</small><?php endif; ?><?php endif; ?>
              </div>
              <?php endforeach; else: ?><strong>No file submitted</strong><?php endif; ?></div></td>
            <td><strong><?=esc($submission['title'])?></strong><small>Code: <?=esc($submission['code'] ?? 'Not set')?></small><small>Group: <?=esc($submission['group_name'] ?? 'Not set')?></small><div class="submission-links">
              <?php if (!empty($submission['google_drive_url'])): ?><?php if (fuzzy_project_link_is_valid((string) $submission['google_drive_url'])): ?><a href="<?=esc($submission['google_drive_url'])?>" target="_blank" rel="noopener">Google Drive</a><?php else: ?><small>Google Drive link unavailable: invalid URL</small><?php endif; ?><?php endif; ?>
              <?php if (!empty($submission['github_url'])): ?><?php if (fuzzy_project_link_is_valid((string) $submission['github_url'])): ?><a href="<?=esc($submission['github_url'])?>" target="_blank" rel="noopener">GitHub</a><?php else: ?><small>GitHub link unavailable: invalid URL</small><?php endif; ?><?php endif; ?>
              <?php if (!empty($submission['other_project_url'])): ?><?php if (fuzzy_project_link_is_valid((string) $submission['other_project_url'])): ?><a href="<?=esc($submission['other_project_url'])?>" target="_blank" rel="noopener noreferrer">Other project link</a><?php else: ?><small>Other project link unavailable: invalid URL</small><?php endif; ?><?php endif; ?>
              <?php if (empty($submission['google_drive_url']) && empty($submission['github_url']) && empty($submission['other_project_url'])): ?><small>No project links</small><?php endif; ?>
            </div></td>
            <td><?php if ($time !== false): ?><strong><?=esc(date('M j, Y', $time))?></strong><small><?=esc(date('h:i:s A', $time))?></small><?php else: ?><?=esc($submittedAt !== '' ? $submittedAt : 'Not submitted')?><?php endif; ?></td>
            <td><span class="submission-status <?=$statusClass?>"><?=esc($rawStatus !== '' ? ucwords(str_replace('_', ' ', $rawStatus)) : 'Unknown')?></span></td>
            <td class="submission-evaluators"><?=esc($submission['evaluators'] ?? 'Not assigned')?></td>
            <td><div class="submission-actions">
              <?php if ($submission['submission_id']): ?><button class="btn ghost" type="button" data-preview-submission="<?=esc($submission['submission_id'])?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>View <?= $isFinalDefense ? 'Final PDF' : 'PDF' ?></button><?php endif; ?>
              <?php if (!empty($submission['submission_url']) && fuzzy_project_link_is_valid((string) $submission['submission_url'])): ?><a class="btn ghost" target="_blank" rel="noopener" href="<?=esc($submission['submission_url'])?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M13 5h6v6M19 5l-9 9M19 13v6H5V5h6"/></svg>Open Project Link</a><?php elseif (!empty($submission['submission_url'])): ?><small>Project link unavailable: invalid URL</small><?php endif; ?>
              <a class="btn primary" href="assign_evaluators.php?project_id=<?=esc($submission['project_id'])?><?= $isFinalDefense ? '&amp;final_submission_id=' . esc($submission['submission_id']) : '' ?>"><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M17 11h5M19.5 8.5v5"/></svg><?= $isFinalDefense ? 'Assign Final Hearing Evaluators' : 'Assign Evaluators' ?></a>
              <?php if ($isFinalDefense): ?><a class="btn ghost" href="e3_verdict.php?project_id=<?=esc($submission['project_id'])?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M14 2H6v20h12V8zM14 2v6h4M9 13h6M9 17h6"/></svg>Review Final Defense</a><?php else: ?><a class="btn ghost" href="proposal_verdict.php?project_id=<?=esc($submission['project_id'])?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M14 2H6v20h12V8zM14 2v6h4M9 13h6M9 17h6"/></svg>Review Proposal</a><?php endif; ?>
            </div></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <p class="submissions-empty" data-table-empty hidden>No projects match the current filters.</p>
      <div class="submissions-footer"><span data-table-count></span><nav data-table-pagination aria-label="Submission pages"><button type="button" data-page-prev>Previous</button><span data-page-indicator></span><button type="button" data-page-next>Next</button></nav><label>Rows per page <select data-page-size><option value="10">10</option><option value="25">25</option><option value="50">50</option></select></label></div>
    </div>
  </section>
</main>
<script>
  const reportContentHeight = () => window.parent.postMessage({ type: 'dean:submissions-height' }, window.location.origin);
  window.addEventListener('load', reportContentHeight);
  window.addEventListener('resize', reportContentHeight);
  new ResizeObserver(reportContentHeight).observe(document.body);
</script>
</body></html>
