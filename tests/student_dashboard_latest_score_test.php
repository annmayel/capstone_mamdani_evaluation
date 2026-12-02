<?php
require_once __DIR__ . '/../php/student_dashboard_latest_score.php';
function final_defense_assignment_schema_available(PDO $pdo): bool { return true; }
function proposal_evaluation_schema_available(PDO $pdo): bool { return true; }
function panel_for_test(PDO $pdo, int $projectId, int $submissionId): array {
    $stmt = $pdo->prepare('SELECT score FROM test_completed_panels WHERE project_id=? AND submission_id=?');
    $stmt->execute([$projectId, $submissionId]); $score = $stmt->fetchColumn();
    return ['ready' => $score !== false, 'consolidated' => ['calculated_score' => $score === false ? null : (float) $score]];
}
function e3_final_defense_panel_completion(PDO $pdo, int $projectId, int $submissionId): array { return panel_for_test($pdo, $projectId, $submissionId); }
function proposal_panel_completion(PDO $pdo, int $projectId, int $submissionId): array { return panel_for_test($pdo, $projectId, $submissionId); }
function expect_score($condition, string $message): void { if (!$condition) throw new RuntimeException($message); }
$pdo = new PDO('sqlite::memory:'); $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE projects (id INTEGER, student_id INTEGER)');
$pdo->exec('CREATE TABLE student_submissions (id INTEGER, project_id INTEGER, student_id INTEGER, stage TEXT)');
$pdo->exec('CREATE TABLE test_completed_panels (project_id INTEGER, submission_id INTEGER, score REAL)');
$pdo->exec("INSERT INTO projects VALUES (8,88),(9,99)");
$pdo->exec("INSERT INTO student_submissions VALUES (1,8,88,'proposal'),(2,8,88,'final'),(3,8,88,'final'),(4,9,99,'final'),(5,8,99,'final')");
expect_score(student_dashboard_latest_score($pdo,88,8) === null, 'No completed evaluations must produce no score.');
$pdo->exec('INSERT INTO test_completed_panels VALUES (8,1,100),(9,4,99),(8,5,99)');
$p = student_dashboard_latest_score($pdo,88,8);
expect_score($p['stage']==='proposal' && $p['score']===100.0 && $p['submission_id']===1, 'Completed Proposal must remain visible during a pending final.');
$pdo->exec('INSERT INTO test_completed_panels VALUES (8,2,75)');
$f = student_dashboard_latest_score($pdo,88,8);
expect_score($f['stage']==='final' && $f['score']===75.0 && $f['submission_id']===2, 'Most recent completed Final Hearing must take precedence.');
$pdo->exec('INSERT INTO test_completed_panels VALUES (8,3,0)');
$f = student_dashboard_latest_score($pdo,88,8);
expect_score($f['submission_id']===3 && $f['score']===0.0, 'Latest completed score including zero must be preserved.');
expect_score(student_dashboard_latest_score($pdo,99,8) === null, 'Another student cannot read this project score.');
echo "student_dashboard_latest_score: ok\n";
