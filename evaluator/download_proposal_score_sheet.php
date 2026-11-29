<?php
declare(strict_types=1);
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/ceit_t07a_template.php';
require_once __DIR__ . '/../php/ceit_t07a_converter.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || ($_SESSION['user']['role'] ?? '') !== 'evaluator') { http_response_code(403); exit('Evaluator authentication is required.'); }
$projectId = (int) ($_GET['project_id'] ?? 0); $submissionId = (int) ($_GET['proposal_submission_id'] ?? 0); $evaluatorId = (int) $_SESSION['user']['id'];
if ($projectId < 1 || $submissionId < 1) { http_response_code(400); exit('A project and proposal submission are required.'); }
$statement = $pdo->prepare("SELECT p.*, adviser_account.full_name AS adviser_name, pe.*, evaluator.full_name AS evaluator_name FROM proposal_evaluations pe INNER JOIN evaluator_assignments ea ON ea.project_id=pe.project_id AND ea.evaluator_id=pe.evaluator_id INNER JOIN projects p ON p.id=pe.project_id LEFT JOIN users adviser_account ON adviser_account.id=p.adviser_user_id AND adviser_account.role='adviser' INNER JOIN users evaluator ON evaluator.id=pe.evaluator_id AND evaluator.role='evaluator' WHERE pe.project_id=? AND pe.proposal_submission_id=? AND pe.evaluator_id=? AND pe.status='submitted' LIMIT 1");
$statement->execute([$projectId, $submissionId, $evaluatorId]); $record = $statement->fetch(PDO::FETCH_ASSOC);
if (!$record) { http_response_code(404); exit('The requested submitted score sheet is not available to this evaluator.'); }
$dir = sys_get_temp_dir() . '/ceit-t07a-' . bin2hex(random_bytes(16));
if (!mkdir($dir, 0700)) { http_response_code(503); exit('PDF generation is unavailable.'); }
try {
    ceit_t07a_populate_docx(__DIR__ . '/../resources/templates/ceit-t07a.docx', $dir . '/score-sheet.docx', $record);
    // Local Windows testing can point at the installed executable. Linux
    // production continues to resolve the container's soffice from PATH.
    $converter = 'soffice';
    if (PHP_OS_FAMILY === 'Windows' && getenv('CEIT_SOFFICE_PATH')) {
        $converter = (string) getenv('CEIT_SOFFICE_PATH');
        if (!is_file($converter)) throw new RuntimeException('Configured LibreOffice executable is unavailable.');
    }
    $profilePath = str_replace('\\', '/', $dir . '/profile');
    if (PHP_OS_FAMILY === 'Windows') $profilePath = '/' . $profilePath;
    $profileUri = 'file://' . str_replace(['%2F', '%3A'], ['/', ':'], rawurlencode($profilePath));
    $command = [$converter, '-env:UserInstallation=' . $profileUri, '--headless', '--convert-to', 'pdf', '--outdir', $dir, $dir . '/score-sheet.docx'];
    ceit_t07a_run_converter($command, $dir);
    if (!is_file($dir . '/score-sheet.pdf')) throw new RuntimeException('Converter did not produce a PDF.');
    $pdf = file_get_contents($dir . '/score-sheet.pdf');
    if ($pdf === false || !str_starts_with($pdf, '%PDF-')) throw new RuntimeException('Invalid PDF output.');
} catch (Throwable $exception) {
    error_log('[CEIT-T07A PDF] ' . $exception->getMessage());
    http_response_code(503);
    $pdf = null;
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) { if ($item->isDir() && !$item->isLink()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($dir);
}
if ($pdf === null) exit('Unable to generate the score sheet.');
$filename = 'CEIT-T07A-Individual-Score-Sheet-' . $projectId . '-' . $submissionId . '.pdf';
header('Content-Type: application/pdf'); header('Content-Disposition: ' . (($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline') . '; filename="' . $filename . '"'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); echo $pdf;
