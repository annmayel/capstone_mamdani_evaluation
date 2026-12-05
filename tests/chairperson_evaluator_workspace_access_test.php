<?php

require_once __DIR__ . '/../php/evaluator_access.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, role TEXT, can_evaluate INTEGER)');
$pdo->exec('CREATE TABLE evaluator_assignments (project_id INTEGER, evaluator_id INTEGER)');
$pdo->exec('CREATE TABLE final_defense_evaluator_assignments (project_id INTEGER, final_submission_id INTEGER, evaluator_id INTEGER)');
$pdo->exec("INSERT INTO users VALUES (1, 'dean', 1), (2, 'dean', 1), (3, 'dean', 0), (4, 'evaluator', 0), (5, 'student', 0)");
$pdo->exec('INSERT INTO evaluator_assignments VALUES (101, 1)');
$pdo->exec('INSERT INTO final_defense_evaluator_assignments VALUES (102, 501, 2)');

if (!user_has_evaluator_workspace_access($pdo, ['id' => 1, 'role' => 'dean'])) {
    throw new RuntimeException('A Chairperson with a Proposal assignment must receive evaluator workspace access.');
}
if (!user_has_evaluator_workspace_access($pdo, ['id' => 2, 'role' => 'dean'])) {
    throw new RuntimeException('A Chairperson with a Final Hearing assignment must receive evaluator workspace access.');
}
if (user_has_evaluator_workspace_access($pdo, ['id' => 3, 'role' => 'dean'])
    || user_has_evaluator_workspace_access($pdo, ['id' => 5, 'role' => 'student'])) {
    throw new RuntimeException('Unassigned or ineligible accounts must not receive evaluator workspace access.');
}
if (!user_has_evaluator_workspace_access($pdo, ['id' => 4, 'role' => 'evaluator'])) {
    throw new RuntimeException('Regular Evaluator accounts must retain workspace access.');
}

$root = dirname(__DIR__);
foreach (['dashboard.php', 'projects.php', 'evaluate_selection.php', 'evaluate_project.php', 'evaluate_e3.php', 'evaluation_history.php', 'profile.php', 'review_proposal_revision.php'] as $page) {
    $source = (string) file_get_contents($root . '/evaluator/' . $page);
    if (!str_contains($source, 'require_evaluator_workspace_access($pdo)')) {
        throw new RuntimeException($page . ' must use the dual-role evaluator workspace guard.');
    }
}

$chairpersonDashboard = (string) file_get_contents($root . '/dean/dashboard.php');
if (!str_contains($chairpersonDashboard, '$hasEvaluatorWorkspace') || !str_contains($chairpersonDashboard, '../evaluator/projects.php')) {
    throw new RuntimeException('Assigned Chairpersons need a visible evaluator workspace switch link.');
}

$assignmentPage = (string) file_get_contents($root . '/dean/assign_evaluators.php');
if (!str_contains($assignmentPage, 'One or more selected accounts are not eligible evaluators.')) {
    throw new RuntimeException('Assignment requests must reject IDs outside the eligible evaluator roles.');
}

echo "chairperson_evaluator_workspace_access: ok\n";
