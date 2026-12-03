<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/student_auth.php';
$user = require_approved_student($pdo);
$projectStmt = $pdo->prepare('SELECT id FROM projects WHERE student_id=? LIMIT 1');
$projectStmt->execute([(int) $user['id']]);
$project = $projectStmt->fetch(PDO::FETCH_ASSOC);
$projectId = $project ? (int) $project['id'] : 0;

$stmt = $pdo->prepare('SELECT id FROM ceit_ur_e4_verdicts WHERE project_id=? AND status=? AND published_at IS NOT NULL LIMIT 1');
$stmt->execute([$projectId, 'published']);
if (!$stmt->fetchColumn()) {
    http_response_code(404);
    exit('Published CEIT-UR-E4 not found');
}
$_GET['project_id'] = $projectId;
require __DIR__ . '/../dean/view_e4_pdf.php';
