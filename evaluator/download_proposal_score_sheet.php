<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/ceit_t07a_score_sheet.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'evaluator') { http_response_code(403); exit('Evaluator authentication is required.'); }
$projectId = (int) ($_GET['project_id'] ?? 0); $submissionId = (int) ($_GET['proposal_submission_id'] ?? 0); $evaluatorId = (int) $_SESSION['user']['id'];
if ($projectId < 1 || $submissionId < 1) { http_response_code(400); exit('A project and proposal submission are required.'); }
$statement = $pdo->prepare("SELECT p.*, adviser_account.full_name AS adviser_name, pe.*, evaluator.full_name AS evaluator_name FROM proposal_evaluations pe INNER JOIN evaluator_assignments ea ON ea.project_id=pe.project_id AND ea.evaluator_id=pe.evaluator_id INNER JOIN projects p ON p.id=pe.project_id LEFT JOIN users adviser_account ON adviser_account.id=p.adviser_user_id AND adviser_account.role='adviser' INNER JOIN users evaluator ON evaluator.id=pe.evaluator_id AND evaluator.role='evaluator' WHERE pe.project_id=? AND pe.proposal_submission_id=? AND pe.evaluator_id=? AND pe.status='submitted' LIMIT 1");
$statement->execute([$projectId, $submissionId, $evaluatorId]); $record = $statement->fetch(PDO::FETCH_ASSOC);
if (!$record) { http_response_code(404); exit('The requested submitted score sheet is not available to this evaluator.'); }
$autoload = __DIR__ . '/../php/vendor/autoload.php';
if (!is_file($autoload)) { http_response_code(503); exit('PDF generation is unavailable. Install the project Composer dependencies.'); }
require_once $autoload;
$options = new Dompdf\Options(['isRemoteEnabled'=>false, 'isHtml5ParserEnabled'=>true, 'chroot'=>realpath(__DIR__ . '/..')]);
$dompdf = new Dompdf\Dompdf($options); $dompdf->loadHtml(ceit_t07a_score_sheet_html($record, $record, (string) $record['evaluator_name'])); $dompdf->setPaper('A4', 'portrait'); $dompdf->render();
$filename = 'CEIT-T07A-Individual-Score-Sheet-' . $projectId . '-' . $submissionId . '.pdf';
header('Content-Type: application/pdf'); header('Content-Disposition: ' . (($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline') . '; filename="' . $filename . '"'); header('X-Content-Type-Options: nosniff'); echo $dompdf->output();
