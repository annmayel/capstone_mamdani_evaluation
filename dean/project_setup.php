<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/auth.php';
require_dean_access();

$message = '';
$error = '';
$editProjectId = (int) ($_POST['edit_project_id'] ?? $_GET['edit'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check($_POST['csrf'] ?? '')) {
        $error = 'Invalid form request. Please try again.';
    } else {
        $studentId = (int) ($_POST['student_id'] ?? 0);
        $code = trim($_POST['code'] ?? '');
        $title = trim($_POST['title'] ?? '');
        $groupName = trim($_POST['group_name'] ?? '');
        $members = trim($_POST['members'] ?? '');
        $adviser = trim($_POST['adviser'] ?? '');
        $adviserUserIdInput = trim((string) ($_POST['adviser_user_id'] ?? ''));
        $adviserUserId = 0;
        $academicYear = trim($_POST['academic_year'] ?? '');
        $defenseDate = $_POST['defense_date'] ?? null;
        $description = trim($_POST['description'] ?? '');

        if ($adviserUserIdInput !== '' && !ctype_digit($adviserUserIdInput)) {
            $error = 'Select a valid Adviser account.';
        } elseif ($adviserUserIdInput !== '') {
            $adviserUserId = (int) $adviserUserIdInput;
        }

        if ($error === '' && (!$studentId || $code === '' || $title === '')) {
            $error = 'Select a student and provide the project code and title.';
        } elseif ($error === '') {
            $stmt = $pdo->prepare('SELECT id, full_name, email FROM users WHERE id = ? AND role = \'student\' LIMIT 1');
            $stmt->execute([$studentId]);
            $student = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$student) {
                $error = 'The selected student account was not found.';
            } else {
                if ($adviserUserId > 0) {
                    $adviserStmt = $pdo->prepare('SELECT full_name FROM users WHERE id = ? AND role = \'adviser\' LIMIT 1');
                    $adviserStmt->execute([$adviserUserId]);
                    $assignedAdviserName = $adviserStmt->fetchColumn();
                    if (!$assignedAdviserName) {
                        $error = 'The selected Adviser account was not found.';
                    } else {
                        $adviser = (string) $assignedAdviserName;
                    }
                }
            }
            if ($error === '') {
                if ($editProjectId > 0) {
                    $stmt = $pdo->prepare('SELECT id, defense_date FROM projects WHERE id = ? AND student_id = ? LIMIT 1');
                    $stmt->execute([$editProjectId, $studentId]);
                } else {
                    $stmt = $pdo->prepare('SELECT id, defense_date FROM projects WHERE student_id = ? LIMIT 1');
                    $stmt->execute([$studentId]);
                }
                $existingProject = $stmt->fetch(PDO::FETCH_ASSOC);
                $existingProjectId = $existingProject['id'] ?? null;
                $projectId = 0;
                $newProject = false;
                if ($editProjectId > 0 && !$existingProjectId) {
                    $error = 'The selected project could not be found for that student.';
                } elseif ($existingProjectId) {
                    $stmt = $pdo->prepare('UPDATE projects SET code=?, title=?, group_name=?, members=?, adviser=?, adviser_user_id=?, academic_year=?, defense_date=?, description=? WHERE id=?');
                    $stmt->execute([$code, $title, $groupName, $members, $adviser, $adviserUserId ?: null, $academicYear, $defenseDate ?: null, $description, $existingProjectId]);
                    $projectId = (int) $existingProjectId;
                    $message = 'Project details updated and linked to ' . $student['full_name'] . '.';
                    $newProject = false;
                } else {
                    $stmt = $pdo->prepare('INSERT INTO projects (code,title,group_name,members,adviser,adviser_user_id,student_id,academic_year,defense_date,description,status) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$code, $title, $groupName, $members, $adviser, $adviserUserId ?: null, $studentId, $academicYear, $defenseDate ?: null, $description, 'Draft']);
                    $projectId = (int) $pdo->lastInsertId();
                    $message = 'Project registered and linked to ' . $student['full_name'] . '.';
                    $newProject = true;
                }
                if ($newProject) {
                    notify_user_once($pdo, $studentId, 'project-registered:' . $projectId . ':' . $studentId, 'Project ready for submission', 'Your capstone project is now registered. Open Proposal Status to upload your PDF.', 'students/student_dashboard.php?view=proposal');
                    require_once __DIR__ . '/../php/email_notifications.php';
                    fuzzy_email_notify($pdo, [
                        'event_key' => 'project_registered:' . $projectId . ':' . $studentId,
                        'event_type' => 'project_registered',
                        'recipient_user_id' => $studentId,
                        'recipient_email' => (string) $student['email'],
                        'recipient_name' => (string) $student['full_name'],
                        'project_id' => $projectId,
                        'subject' => 'Your capstone project is ready for submission',
                        'heading' => 'Project registered',
                        'intro' => 'Your capstone project has been linked to your portal account. You can now submit the proposal and project resources.',
                        'sections' => [[
                            'title' => 'Project details',
                            'rows' => [['Project code', $code], ['Project title', $title], ['Status', 'Draft']],
                        ]],
                        'portal_path' => '/students/student_dashboard.php?view=proposal',
                    ]);
                } elseif ($existingProject && ($existingProject['defense_date'] ?? null) !== ($defenseDate ?: null)) {
                    $oldDefenseDate = $existingProject['defense_date'] ?? null;
                    $newDefenseDate = $defenseDate ?: null;
                    $oldDateLabel = $oldDefenseDate ? date('M j, Y', strtotime($oldDefenseDate)) : 'Not set';
                    $newDateLabel = $newDefenseDate ? date('M j, Y', strtotime($newDefenseDate)) : 'Not set';
                    $eventKey = 'defense-schedule-changed:' . $projectId . ':' . ($oldDefenseDate ?? '') . ':' . ($newDefenseDate ?? '');
                    notify_user_once($pdo, $studentId, $eventKey, 'Defense schedule updated', 'Your capstone defense schedule has changed to ' . $newDateLabel . '.', 'students/student_dashboard.php?view=proposal');
                    require_once __DIR__ . '/../php/email_notifications.php';
                    fuzzy_email_notify($pdo, [
                        'event_key' => $eventKey . ':' . $studentId,
                        'event_type' => 'defense_schedule_changed',
                        'recipient_user_id' => $studentId,
                        'recipient_email' => (string) $student['email'],
                        'recipient_name' => (string) $student['full_name'],
                        'project_id' => $projectId,
                        'subject' => 'Your capstone defense schedule was updated',
                        'heading' => 'Defense schedule updated',
                        'intro' => 'The defense date associated with your capstone project has been changed.',
                        'sections' => [['title' => 'Schedule change', 'rows' => [['Previous date', $oldDateLabel], ['Current date', $newDateLabel], ['Project title', $title]]]],
                        'portal_path' => '/students/student_dashboard.php?view=proposal',
                    ]);
                }
            }
        }
    }
}
$students = $pdo->query("SELECT id, full_name, email FROM users WHERE role = 'student' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
$advisers = $pdo->query("SELECT id, full_name, email FROM users WHERE role = 'adviser' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
$projects = $pdo->query("SELECT p.id, p.code, p.title, p.status, p.group_name, p.academic_year, p.student_id, p.adviser, p.adviser_user_id, u.full_name AS student_name, a.full_name AS adviser_name FROM projects p LEFT JOIN users u ON u.id = p.student_id LEFT JOIN users a ON a.id = p.adviser_user_id AND a.role = 'adviser' ORDER BY p.id DESC")->fetchAll(PDO::FETCH_ASSOC);
$projectForEdit = null;
if ($editProjectId > 0) {
    $editProjectStmt = $pdo->prepare('SELECT id, student_id, code, title, group_name, members, adviser, adviser_user_id, academic_year, defense_date, description FROM projects WHERE id = ? LIMIT 1');
    $editProjectStmt->execute([$editProjectId]);
    $projectForEdit = $editProjectStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
$academicYears = array_values(array_unique(array_filter(array_map(static fn($project) => trim((string) ($project['academic_year'] ?? '')), $projects))));
$projectStatuses = array_values(array_unique(array_filter(array_map(static fn($project) => trim((string) ($project['status'] ?? '')), $projects))));
sort($academicYears);
sort($projectStatuses);
?>
<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Project Setup</title><link rel="stylesheet" href="../assets/style.css?v=20261202-csucc"><link rel="stylesheet" href="project-setup.css?v=20261202"><link rel="icon" type="image/png" href="../favicon.png?v=20261016"><script defer src="../assets/dean-table.js"></script></head>
<body class="setup-page"><main class="setup-shell"><div class="setup-page-heading"><div><span class="setup-kicker">CAPSTONE WORKFLOW</span><h2>Project Setup</h2><p class="setup-lead">Link a capstone project to a student so they can submit their proposal.</p></div></div>
<?php if ($message): ?><div class="setup-alert" role="status"><?=esc($message)?></div><?php endif; ?><?php if ($error): ?><div class="setup-alert setup-error" role="alert"><?=esc($error)?></div><?php endif; ?>
<section class="setup-card setup-form-card" id="project-form">
  <header class="setup-form-header">
    <span class="setup-form-header-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h8l4 4v7M14 3v5h4M6 3v18h7M9 12h5M9 16h3"/><circle cx="18" cy="18" r="3.5"/><path d="M18 16.5v3M16.5 18h3"/></svg></span>
    <div><h3><?= $projectForEdit ? 'Update student project' : 'Register or update student project' ?></h3><p>Add a new capstone project or update an existing project record.</p></div>
  </header>
  <form method="post" class="setup-project-form">
    <input type="hidden" name="csrf" value="<?=esc(csrf_token())?>">
    <input type="hidden" name="edit_project_id" value="<?=esc($editProjectId)?>">
    <div class="setup-grid">
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg><span>Student</span> <span class="setup-required" aria-hidden="true">*</span></span><select name="student_id" required><option value="">Select student</option><?php foreach ($students as $student): ?><option value="<?=esc($student['id'])?>" <?=((string) ($_POST['student_id'] ?? $projectForEdit['student_id'] ?? '') === (string) $student['id']) ? 'selected' : ''?>><?=esc($student['full_name'])?> (<?=esc($student['email'])?>)</option><?php endforeach; ?></select></label>
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.6 2H4a2 2 0 0 0-2 2v8.6a2 2 0 0 0 .6 1.4l7.4 7.4a2 2 0 0 0 2.8 0l8.6-8.6a2 2 0 0 0 0-2.8L14 2.6a2 2 0 0 0-1.4-.6Z"/><circle cx="7.5" cy="7.5" r=".5"/></svg><span>Project Code</span> <span class="setup-required" aria-hidden="true">*</span></span><input name="code" placeholder="e.g. CC-002" value="<?=esc($_POST['code'] ?? $projectForEdit['code'] ?? '')?>" required></label>
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h8"/></svg><span>Project Title</span> <span class="setup-required" aria-hidden="true">*</span></span><input name="title" placeholder="Capstone project title" value="<?=esc($_POST['title'] ?? $projectForEdit['title'] ?? '')?>" required></label>
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 21a8 8 0 0 0-16 0M22 21a8 8 0 0 0-5-7.4M16 3.1a4 4 0 0 1 0 7.8"/><circle cx="10" cy="8" r="4"/></svg><span>Group Name</span></span><input name="group_name" placeholder="Team name" value="<?=esc($_POST['group_name'] ?? $projectForEdit['group_name'] ?? '')?>"></label>
      <label class="wide"><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg><span>Members</span></span><input name="members" placeholder="Names separated by semicolons" value="<?=esc($_POST['members'] ?? $projectForEdit['members'] ?? '')?>"></label>
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="m16 11 2 2 4-4"/></svg><span>Adviser account</span></span><select name="adviser_user_id"><option value="">Not linked to an Adviser account</option><?php foreach ($advisers as $adviserAccount): ?><option value="<?=esc($adviserAccount['id'])?>" <?=((string) ($_POST['adviser_user_id'] ?? $projectForEdit['adviser_user_id'] ?? '') === (string) $adviserAccount['id']) ? 'selected' : ''?>><?=esc($adviserAccount['full_name'])?> (<?=esc($adviserAccount['email'])?>)</option><?php endforeach; ?></select></label>
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M6 16a3 3 0 0 1 6 0M15 9h3M15 13h3"/></svg><span>Adviser display name</span></span><input name="adviser" placeholder="Adviser name" value="<?=esc($_POST['adviser'] ?? $projectForEdit['adviser'] ?? '')?>"></label>
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg><span>Academic Year</span></span><input name="academic_year" placeholder="2025-2026" value="<?=esc($_POST['academic_year'] ?? $projectForEdit['academic_year'] ?? '')?>"></label>
      <label><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/><path d="M8 14h.01M12 14h.01M16 14h.01M8 17h.01M12 17h.01"/></svg><span>Defense Date</span></span><input type="date" name="defense_date" value="<?=esc($_POST['defense_date'] ?? $projectForEdit['defense_date'] ?? '')?>"></label>
      <label class="wide"><span class="setup-field-label"><svg class="setup-field-icon" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h8"/></svg><span>Description</span></span><textarea name="description" placeholder="Brief project description"><?=esc($_POST['description'] ?? $projectForEdit['description'] ?? '')?></textarea></label>
    </div>
    <button class="btn primary setup-submit" type="submit"><span aria-hidden="true" class="setup-submit-icon">+</span><?= $projectForEdit ? 'Save Project Changes' : 'Register Project' ?></button>
  </form>
</section>
<section class="setup-card setup-project-list" data-dean-table><div class="setup-table-heading"><div><h3>Registered Projects</h3><p>Search and filter capstone records.</p></div></div><div class="dean-table-toolbar"><label class="dean-search-field">Search<input type="search" data-table-search placeholder="Search title, code, group or student"></label><label>Academic Year<select data-table-filter="academicYear"><option value="">All years</option><?php foreach ($academicYears as $academicYear): ?><option value="<?=esc(strtolower($academicYear))?>"><?=esc($academicYear)?></option><?php endforeach; ?></select></label><label>Status<select data-table-filter="status"><option value="">All statuses</option><?php foreach ($projectStatuses as $projectStatus): ?><option value="<?=esc(strtolower($projectStatus))?>"><?=esc($projectStatus)?></option><?php endforeach; ?></select></label></div><div class="dean-table-scroll"><table class="setup-table dean-data-table"><thead><tr><th>Project</th><th>Group</th><th>Student</th><th>Adviser</th><th>Academic Year</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach ($projects as $project): ?><tr data-table-row data-academic-year="<?=esc(strtolower((string) $project['academic_year']))?>" data-status="<?=esc(strtolower((string) $project['status']))?>" data-search="<?=esc(strtolower(implode(' ', [$project['code'], $project['title'], $project['group_name'], $project['student_name'], $project['adviser_name'] ?: $project['adviser']])))?>"><td><strong><?=esc($project['code'])?></strong><br><?=esc($project['title'])?></td><td><?=esc($project['group_name'] ?: 'Not set')?></td><td><?=esc($project['student_name'] ?? 'Unlinked')?></td><td><?=esc($project['adviser_name'] ?: ($project['adviser'] ?: 'Not assigned'))?></td><td><?=esc($project['academic_year'] ?: 'Not set')?></td><td><span class="project-status"><?=esc($project['status'])?></span></td><td><a class="dean-action-button" href="project_setup.php?embedded=1&amp;edit=<?=esc($project['id'])?>#project-form">Edit</a></td></tr><?php endforeach; ?></tbody></table></div><div class="dean-table-footer"><span data-table-count></span><label>Rows<select data-page-size><option value="10">10</option><option value="25">25</option><option value="50">50</option></select></label><nav data-table-pagination aria-label="Project table pages"><button type="button" data-page-prev>Previous</button><span data-page-indicator></span><button type="button" data-page-next>Next</button></nav></div><div class="dean-table-empty" data-table-empty hidden>No projects match the current search and filters.</div></section>
</main></body></html>
