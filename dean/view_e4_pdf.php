<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/e3.php';
require_once __DIR__ . '/../php/e4.php';
require_once __DIR__ . '/../php/submissions.php';

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['user']) || !in_array($_SESSION['user']['role'], ['dean','student'], true)) {
    http_response_code(403);
    exit('Forbidden');
}
$projectId = (int) ($_GET['project_id'] ?? 0);
$ifStudent = $_SESSION['user']['role'] === 'student';
if (!$ifStudent) {
    $finalSubmission = latest_stage_submission($pdo, $projectId, 'final');
    if (!$finalSubmission || !e4_authorized_chairperson($pdo, $projectId, (int) $finalSubmission['id'], (int) $_SESSION['user']['id'])) {
        http_response_code(403);
        exit('Only the assigned Final Hearing Chairperson may preview this CEIT-UR-E4.');
    }
}
if ($ifStudent) {
    require_once __DIR__ . '/../php/student_auth.php';
    $student = require_approved_student($pdo);
    $owned = $pdo->prepare('SELECT id FROM projects WHERE id=? AND student_id=? LIMIT 1');
    $owned->execute([$projectId,(int)$student['id']]);
    if (!$owned->fetchColumn()) {
        http_response_code(403);
        exit('Forbidden');
    }
    $finalSubmission = latest_stage_submission($pdo, $projectId, 'final');
    if (!$finalSubmission) {
        http_response_code(404);
        exit('Final Hearing submission not found');
    }
}
$stmt = $pdo->prepare('SELECT v.*, p.title, p.code, p.group_name, p.members, p.adviser, p.academic_year, p.defense_date, p.defense_time, p.proposal_official_score, p.proposal_verdict_submission_id
                       FROM ceit_ur_e4_verdicts v
                       INNER JOIN projects p ON p.id=v.project_id
                       WHERE v.project_id=? AND v.final_submission_id=? AND ' . ($ifStudent ? 'v.status=? AND v.published_at IS NOT NULL' : '(v.status=? OR (v.status=? AND v.published_at IS NULL))') . '
                       ORDER BY v.id DESC LIMIT 1');
if ($ifStudent) {
    $stmt->execute([$projectId, (int) $finalSubmission['id'], 'published']);
} else {
    $stmt->execute([$projectId, (int) $finalSubmission['id'], 'published', 'draft']);
}
$record = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$record) {
    http_response_code(404);
    exit('CEIT-UR-E4 not found');
}

$gate = json_decode((string) $record['gate_check_json'], true) ?: [];
$hearing = json_decode((string) $record['hearing_json'], true) ?: [];
$revisions = json_decode((string) $record['revisions_json'], true) ?: [];
$signatures = json_decode((string) $record['signatures_json'], true) ?: [];
try {
    $panel = e4_panel_data($pdo, $projectId, (int) $record['final_submission_id']);
    $proposalDetails = e4_proposal_data($pdo, $record);
} catch (Throwable $error) {
    log_workflow_database_error('ceit_ur_e4','load_pdf_source_evaluator_details',$error,'021/024/025/026');
    http_response_code(503);
    exit('E4 evaluator score/comment data is unavailable. Apply workflow migrations 021, 024, 025, and 026, then retry.');
}
$official = $record['final_score'] !== null ? e4_official_verdict((float) $record['final_score']) : null;

$esc = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$html = '<!doctype html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#111}h1{font-size:18px;margin:4px 0}.center{text-align:center}.logo{font-size:12px;font-weight:bold}.header{border-bottom:2px solid #1f5a55;padding-bottom:8px;margin-bottom:12px}
table{width:100%;border-collapse:collapse;margin:8px 0}th,td{border:1px solid #777;padding:5px;vertical-align:top}th{background:#e8efee}.section{margin-top:12px}.small{font-size:9px}.page{page-break-after:always;min-height:250mm}.page:last-child{page-break-after:auto}
</style></head><body>';
$logoPath = __DIR__ . '/../images_bgnd/CSUCC LOGO.png';
$logoTag = is_file($logoPath) ? '<img src="data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath)) . '" style="height:46px" alt="Caraga State University">' : '';
$html .= '<div class="page"><div class="header center">'.$logoTag.'<div class="logo">CARAGA STATE UNIVERSITY · COLLEGE OF ENGINEERING AND INFORMATION TECHNOLOGY</div><h1>CEIT-UR-E4</h1><strong>Panel\'s consolidated verdict</strong><br>CEIT-UR-E4 | Final hearing | Consolidated record</div>';
$html .= '<table><tr><th>Programme / date / time</th><td>BSIT / '.$esc(($record['academic_year'] ?? '').' / '.($record['defense_date'] ?? '').' / '.($record['defense_time'] ?? '')).'</td></tr><tr><th>Project title</th><td>'.$esc($record['title']).'</td></tr><tr><th>Title as approved, if changed</th><td>N/A</td></tr><tr><th>Proponents / adviser</th><td>'.$esc($record['members'] ?: $record['group_name']).' / '.$esc($record['adviser']).'</td></tr></table>';
$html .= '<h2>PART 1: GATE CHECK</h2><table><thead><tr><th>Requirement</th><th>Confirmed</th></tr></thead><tbody>';
foreach (e4_gate_requirements() as $key => $label) {
    $html .= '<tr><td>'.$esc($label).'</td><td>'.(!empty($gate[$key])?'Confirmed':'Not confirmed').'</td></tr>';
}
$html .= '</tbody></table><table><tr><th>Venue / actual start / actual end</th><td>'.$esc(($gate['venue'] ?? '').' / '.($gate['actual_start'] ?? '').' / '.($gate['actual_end'] ?? '')).'</td></tr></table></div>';

$html .= '<div class="page"><h2>PART 2: PANEL OF EVALUATORS – SCORING</h2><table><thead><tr><th>Role</th><th>Evaluator</th><th>Verdict</th><th>Score / 100</th></tr></thead><tbody>';
$memberNo = 0;
foreach ($panel['evaluations'] as $i => $evaluation) {
    $isChairperson = (int) $evaluation['evaluator_id'] === (int) $panel['chairperson_id'];
    $role = $isChairperson ? 'Chairperson' : 'Member ' . (++$memberNo);
    $verdict = e3_verdict((float) $evaluation['total_score'])['label'];
    $html .= '<tr><td>'.$esc($role).'</td><td>'.$esc($evaluation['full_name']).'<br><small>'.$esc($evaluation['submitted_at'] ?? '').'</small></td><td>'.$esc($verdict).'</td><td>'.number_format((float) $evaluation['total_score'], 2).'</td></tr>';
}
$html .= '<tr><th colspan="3">AVERAGE</th><td>'.(is_numeric($record['calculated_score'])?number_format((float) $record['calculated_score'], 2):'Pending').'</td></tr></tbody></table>';
$proposalScore = is_numeric($record['proposal_official_score'] ?? null) ? number_format((float) $record['proposal_official_score'], 2) . ' / 100' : 'Not available';
$html .= '<h2>PART 3: FINAL SCORE AND VERDICT</h2><table><tr><th>Proposal Evaluation Score (reference only)</th><td>'.$esc($proposalScore).' — does not affect the Final Hearing verdict</td></tr><tr><th>Final Hearing Calculated Average Score</th><td>'.(is_numeric($record['calculated_score'])?number_format((float) $record['calculated_score'], 2).' / 100':'Pending').'</td></tr><tr><th>Chairperson-confirmed Final Score</th><td>'.($record['final_score']!==null?number_format((float) $record['final_score'], 2).' / 100':'Pending').'</td></tr><tr><th>Official verdict</th><td>'.$esc($record['verdict_label']??'Pending').'</td></tr><tr><th>What it means</th><td>'.$esc($official['description']??'Pending publication.').'</td></tr>';
if (!empty($record['has_departure'])) {
    $html .= '<tr><th>Authorized band departure</th><td>'.$esc($record['departure_authority'].' — '.$record['departure_reason']).'</td></tr>';
}
$html .= '</table><h3>Official score bands</h3><table><tr><th>95–100</th><td>PASSED / APPROVED (No Revision)</td></tr><tr><th>80–below 95</th><td>PASSED / APPROVED (Minor Revision)</td></tr><tr><th>60–below 80</th><td>PASSED / APPROVED (Major Revision)</td></tr><tr><th>50–below 60</th><td>REDEFENSE</td></tr><tr><th>Below 50</th><td>FAILED</td></tr></table></div>';

$html .= '<div class="page"><h2>PART 4: REVISIONS, COMMENTS AND RECOMMENDATIONS</h2><p>Consolidated from the panel sheets; item codes and evaluator sources are retained.</p><table><thead><tr><th>Item Code</th><th>Revision / comment / recommendation</th><th>Due</th></tr></thead><tbody><tr><td></td><td>'.nl2br($esc($revisions['items'] ?? 'None')).'<br><br><strong>Chairperson comments:</strong><br>'.nl2br($esc($record['chairperson_comments'] ?? '')).'</td><td>'.nl2br($esc($revisions['routing'] ?? '')).'</td></tr></tbody></table></div>';

$html .= '<div class="page"><h2>Hearing evidence and deliberation record</h2><table><tr><th>Project / hearing / pack version</th><td>Final Hearing / '.$esc($hearing['pack_version'] ?? '').'</td></tr><tr><th>Private session start / end</th><td>'.$esc(($hearing['private_start'] ?? '').' / '.($hearing['private_end'] ?? '')).'</td></tr><tr><th>Adviser withdrawal / return</th><td>'.$esc($hearing['adviser_withdrawal_return'] ?? '').'</td></tr><tr><th>Recorder / minutes reference</th><td>'.$esc($hearing['recorder_minutes'] ?? '').'</td></tr><tr><th>Essential outcome / disposition</th><td>'.$esc($hearing['essential_outcome'] ?? '').' — '.$esc($hearing['basis'] ?? '').'</td></tr></table><h3>Selected claims, tests, calculations or evidence examined</h3><table><thead><tr><th>Criterion / claim</th><th>Evidence / version / check</th><th>Finding / action</th></tr></thead><tbody><tr><td></td><td>'.nl2br($esc($hearing['selected_evidence'] ?? '')).'</td><td>'.$esc($hearing['essential_outcome'] ?? '').'</td></tr></tbody></table></div>';

$html .= '<div class="page"><h2>Individual examination and revision routing</h2><table><tr><th>Member / Q&amp;A record</th><td>'.nl2br($esc($hearing['member_qa_record'] ?? '')).'</td></tr><tr><th>Part 4 item IDs / routing</th><td>'.nl2br($esc($revisions['routing'] ?? '')).'</td></tr></table><h2>PART 5: SIGNATURES</h2><p>Typed name and date are recorded as acknowledgement; they do not represent a cryptographic signature.</p><table><tr><th>Proponents - names / signatures</th><td>'.$esc($signatures['proponent_1'] ?? '').' / '.$esc($signatures['proponent_1_date'] ?? '').'<br>'.$esc($signatures['proponent_2'] ?? '').' / '.$esc($signatures['proponent_2_date'] ?? '').'</td></tr><tr><th>Adviser / date</th><td>'.$esc($signatures['adviser'] ?? '').' / '.$esc($signatures['adviser_date'] ?? '').'</td></tr><tr><th>Panel Chairperson / date</th><td>'.$esc($signatures['chairperson'] ?? '').' / '.$esc($signatures['chairperson_date'] ?? '').'</td></tr><tr><th>Panel Member / date</th><td>'.$esc($signatures['member_1'] ?? '').' / '.$esc($signatures['member_1_date'] ?? '').'</td></tr><tr><th>Panel Member / date</th><td>'.$esc($signatures['member_2'] ?? '').' / '.$esc($signatures['member_2_date'] ?? '').'</td></tr></table><p class="small">Conforme: acknowledge receipt of the verdict and instructions; this does not waive a review right.</p></div>';

$html .= e4_pdf_evaluator_detail_pages($proposalDetails, $panel) . '</body></html>';

require_once __DIR__ . '/../php/vendor/autoload.php';
$dompdf = new Dompdf\Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$filename = 'CEIT-UR-E4-' . preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $record['code']) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: ' . (($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline') . '; filename="' . $filename . '"');
echo $dompdf->output();
