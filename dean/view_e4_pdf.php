<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/e3.php';
require_once __DIR__ . '/../php/e4.php';
require_once __DIR__ . '/../php/submissions.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
$role = (string)($_SESSION['user']['role'] ?? '');
if (!in_array($role, ['dean','student'], true)) { http_response_code(403); exit('Forbidden'); }
$projectId = max(0, (int)($_GET['project_id'] ?? 0));
if ($projectId < 1) { http_response_code(404); exit('CEIT-UR-E4 not found.'); }
$isStudent = $role === 'student';
if ($isStudent) {
    require_once __DIR__ . '/../php/student_auth.php';
    $student = require_approved_student($pdo);
    $owned = $pdo->prepare('SELECT id FROM projects WHERE id=? AND student_id=? LIMIT 1');
    $owned->execute([$projectId,(int)$student['id']]);
    if (!$owned->fetchColumn()) { http_response_code(403); exit('Forbidden'); }
}
$finalSubmission = latest_stage_submission($pdo, $projectId, 'final');
if (!$finalSubmission) { http_response_code(404); exit('Final Hearing submission not found.'); }
if (!$isStudent && !e4_authorized_chairperson($pdo,$projectId,(int)$finalSubmission['id'],(int)$_SESSION['user']['id'])) {
    http_response_code(403); exit('Only the assigned Final Hearing Chairperson may preview this CEIT-UR-E4.');
}
$sql = 'SELECT v.*, p.title,p.code,p.group_name,p.members,p.adviser,p.academic_year,p.defense_date,p.defense_time,p.proposal_official_score,p.proposal_verdict_submission_id,s.department AS programme
        FROM ceit_ur_e4_verdicts v INNER JOIN projects p ON p.id=v.project_id
        LEFT JOIN users s ON s.id=p.student_id AND s.role=\'student\'
        WHERE v.project_id=? AND v.final_submission_id=? AND ' . ($isStudent ? 'v.status=? AND v.published_at IS NOT NULL' : '(v.status=? OR (v.status=? AND v.published_at IS NULL))') . ' ORDER BY v.id DESC LIMIT 1';
$stmt = $pdo->prepare($sql);
$stmt->execute($isStudent ? [$projectId,(int)$finalSubmission['id'],'published'] : [$projectId,(int)$finalSubmission['id'],'published','draft']);
$record = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$record) { http_response_code(404); exit('CEIT-UR-E4 not found.'); }
try { $panel = e4_panel_data($pdo,$projectId,(int)$record['final_submission_id']); }
catch (Throwable $error) { log_workflow_database_error('ceit_ur_e4','load_pdf_panel_scores',$error,'024/026'); http_response_code(503); exit('E4 panel score data is unavailable.'); }
$proposalDetails = ['official_score'=>null,'evaluations'=>[]];
if (!$isStudent) {
    try { $proposalDetails = e4_proposal_data($pdo, $record); }
    catch (Throwable $error) { log_workflow_database_error('ceit_ur_e4','load_pdf_proposal_details',$error,'021/024/025/026'); http_response_code(503); exit('E4 evaluator score data is unavailable.'); }
}
$gate = json_decode((string)$record['gate_check_json'],true) ?: [];
$hearing = json_decode((string)$record['hearing_json'],true) ?: [];
$revisions = json_decode((string)$record['revisions_json'],true) ?: [];
$signatures = json_decode((string)$record['signatures_json'],true) ?: [];
$official = $record['final_score'] !== null ? e4_official_verdict((float)$record['final_score']) : null;
$esc = static fn($value): string => htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');
$revisionRows = [];
foreach (preg_split('/\R/u',(string)($revisions['items'] ?? '')) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || preg_match('/\[Source:/i',$line)) continue;
    if (preg_match('/^(.+?)\s+[—–-]\s+(.*)$/u',$line,$matches)) $revisionRows[] = [trim($matches[1]),trim($matches[2])];
    else $revisionRows[] = ['Revision',$line];
}
$roleCount = 0;
$panelRows = 0;$html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><style>
@page{size:A4 portrait;margin:8mm 9mm}*{box-sizing:border-box}body{font-family:DejaVu Sans,sans-serif;font-size:8.5px;line-height:1.24;color:#17221e;margin:0}h1{font-size:16px;margin:2px 0 3px}h2{font-size:11px;margin:8px 0 4px}h3{font-size:9px;margin:6px 0 3px}p{margin:4px 0}.page{height:279mm;position:relative;overflow:hidden;page-break-after:always;padding-bottom:8mm}.page:last-child{page-break-after:auto}.masthead{text-align:center;border-bottom:1px solid #47715e;padding:0 0 5px;margin-bottom:7px}.masthead strong{font-size:9px}.masthead img{height:36px;display:block;margin:0 auto 2px}.subhead{font-size:8px;color:#42564d}.note{font-size:7.7px;color:#36453e;margin:4px 0}.section-title{font-size:10px;font-weight:bold;margin:7px 0 3px}.context{font-size:7.6px;color:#36453e;margin:3px 0 5px}.table{width:100%;border-collapse:collapse;margin:3px 0 6px}.table th,.table td{border:.6px solid #89958e;padding:3px 4px;text-align:left;vertical-align:top}.table th{background:#edf3ef;font-weight:bold}.project td:first-child{width:30%;font-weight:bold;background:#f4f6f4}.checks td:last-child{width:19%;text-align:center}.checks td:first-child{width:81%}.score th,.score td{text-align:center;padding:3px}.score td:nth-child(2){text-align:left}.score th:first-child,.score td:first-child{width:15%}.score td:nth-child(2){width:37%}.score td:nth-child(3){width:30%}.score td:nth-child(4){width:18%}.section-note{font-size:7.5px;margin:4px 0}.page-number{position:absolute;bottom:0;left:0;right:0;border-top:.5px solid #b6c1ba;padding-top:3px;text-align:center;color:#46564d;font-size:7px}.small{font-size:7px}.band td:first-child{width:28%;font-weight:bold}.revision-table td:first-child{width:18%;font-weight:bold}.continuation-line{height:13px}.no-break{page-break-inside:avoid}.private{color:#4b5c53;font-style:italic}.signature td:first-child{width:38%;font-weight:bold}.page-blank{height:279mm}.public-box{border:.8px solid #8e9f94;padding:6px;min-height:34px}.status{font-weight:bold}.logo-title{margin:0 0 3px}
</style></head><body>';
$logoPath = __DIR__ . '/../images_bgnd/CSUCC LOGO.png';
$logoTag = is_file($logoPath) ? '<img src="data:image/png;base64,' . base64_encode((string)file_get_contents($logoPath)) . '" alt="Caraga State University">' : '';
$programme = trim((string)($record['programme'] ?? '')) ?: 'Not recorded';
$hearingDate = trim((string)($record['defense_date'] ?? ''));
$hearingTime = trim((string)($record['defense_time'] ?? ''));
$proponents = $record['members'] ?: ($record['group_name'] ?? 'Not listed');
$html .= '<div class="page"><header class="masthead">'.$logoTag.'<strong>CARAGA STATE UNIVERSITY · COLLEGE OF ENGINEERING AND INFORMATION TECHNOLOGY</strong><h1>CEIT-UR-E4</h1><strong>Panel\'s consolidated verdict</strong><div class="subhead">CEIT-UR-E4 | Final hearing | First page of the consolidated record</div></header>';
$html .= '<table class="table project"><tr><th>Programme / date / time</th><td>'.$esc($programme.' / '.$hearingDate.' / '.$hearingTime).'</td></tr><tr><th>Project title</th><td>'.$esc($record['title']).'</td></tr><tr><th>Title as approved, if changed</th><td>N/A</td></tr><tr><th>Proponents / adviser</th><td>'.$esc($proponents).' / '.$esc($record['adviser']).'</td></tr></table>';
$html .= '<p class="note">The Panel Chairperson signs and releases this gate record after receiving every signed CEIT-UR-E3, checking attendance and completing the hearing evidence/deliberation continuation. Adviser withdrawal during the private panel session is required by p. 47 and is not an attendance deficiency.</p><div class="section-title">PART 1: GATE CHECK</div>';
$html .= '<table class="table checks"><thead><tr><th>Requirement</th><th>Confirmed</th></tr></thead><tbody>';
foreach (e4_gate_requirements() as $key=>$label) $html .= '<tr><td>'.$esc($label).'</td><td>'.(!empty($gate[$key]) ? '✓ Confirmed' : 'Not confirmed').'</td></tr>';
$html .= '</tbody></table><table class="table"><tr><th>Venue / actual start / actual end</th><td>'.$esc(trim((string)($gate['venue'] ?? '')).' / '.trim((string)($gate['actual_start'] ?? '')).' / '.trim((string)($gate['actual_end'] ?? ''))).'</td></tr></table>';
$html .= '<div class="section-title">PART 2: PANEL OF EVALUATORS - SCORING</div><p class="context">Transcribe true scores from the signed sheets. Preserve each individual sheet as a controlled record; access and review follow p. 36. Adviser/co-adviser is non-scoring under the approved CEIT arrangement.</p>';
$html .= '<table class="table score"><thead><tr><th>Role</th><th>Evaluator</th><th>Verdict</th><th>Score / 100</th></tr></thead><tbody>';
foreach ($panel['evaluations'] as $evaluation) {
    $panelRows++;
    $isChair = (int)$evaluation['evaluator_id'] === (int)$panel['chairperson_id'];
    $role = $isChair ? 'Chairperson' : 'Member ' . (++$roleCount);
    $html .= '<tr><td>'.$esc($role).'</td><td>'.$esc($isStudent ? 'Assigned evaluator' : $evaluation['full_name']).'</td><td>'.$esc(e3_verdict((float)$evaluation['total_score'])['label']).'</td><td>'.number_format((float)$evaluation['total_score'],2).'</td></tr>';
}
for ($i=$panelRows+1; $i<=3; $i++) $html .= '<tr><td></td><td></td><td></td><td></td></tr>';
$html .= '<tr><th colspan="3">AVERAGE</th><td>'.(is_numeric($record['calculated_score'])?number_format((float)$record['calculated_score'],2):'Pending').'</td></tr></tbody></table>';
$html .= '<p class="section-note">Complete Part 3 (score/verdict), Part 4 (required/optional revisions) and the hearing-record continuation. Obtain all Part 5 signatures.</p><p class="section-note">Hearing-rubric points and the approved course-grade component are separate.</p><div class="section-title">PART 3: FINAL SCORE AND VERDICT</div>';
$html .= '<table class="table"><tr><th>Final Calculated Average Score</th><td>'.($record['final_score'] !== null ? number_format((float)$record['final_score'],2).' / 100' : '__________ / 100').'</td></tr></table><p class="section-note">Apply the score bands and essential-outcome condition on p. 48. Record the adopted authority and reasons for any permitted departure; preserve the true score. Review and second-defense rules: pp. 33-36.</p><div class="page-number">Page 1 of 5</div></div>';$html .= '<div class="page"><div class="section-title">Verdict · Score · What it means and what it triggers</div><table class="table band"><thead><tr><th>Verdict</th><th>Score</th><th>What it means and what it triggers</th></tr></thead><tbody>';
$bands = [
 ['PASSED / APPROVED (No Revision)','95 - 100','No required correction. File E5 marked NIL; complete the remaining documentary and clearance requirements before submission.'],
 ['PASSED / APPROVED (Minor Revision)','80 - &lt;95','Successful research or project. Comply with the cited minor revisions - typographical, formatting or minimal documentation adjustments - before the documents are routed.'],
 ['PASSED / APPROVED (Major Revision)','60 - &lt;80','Core technical adjustment. Comply with the cited major revisions: significant correction to the objectives, the testing, the data analysis, or major fixes to the prototype, before the documents are routed. Certified on CEIT-UR-E5.'],
 ['REDEFENSE','50 - &lt;60','Renewed oral or technical assessment required. Correct verified project or evidence defects, obtain a fresh CEIT-UR-E2 and repeat the hearing. Record external disruptions separately.'],
 ['FAILED','Below 50','Required academic criteria not met. Apply review, second-defense and course rules before re-enrolment/new topic. Misconduct is determined separately.'],
];
foreach ($bands as [$label,$range,$meaning]) $html .= '<tr><td>'.$esc($label).'</td><td>'.$range.'</td><td>'.$meaning.'</td></tr>';
$html .= '</tbody></table><div class="section-title">PART 4: REVISIONS, COMMENTS AND RECOMMENDATIONS</div><p class="context">Consolidated from the panel\'s sheets, with duplicates merged and each entry kept against the item code it answers. CEITUR-E5 is verified against this list line by line.</p><table class="table revision-table"><thead><tr><th>Item Code</th><th>Revisions, comments, suggestions and recommendations</th><th>Due</th></tr></thead><tbody>';
$pageOneRevisions = array_slice($revisionRows,0,7);
if ($pageOneRevisions) {
    foreach ($pageOneRevisions as [$code,$text]) $html .= '<tr><td>'.$esc($code).'</td><td>'.$esc($text).'</td><td>'.$esc($revisions['routing'] ?? '').'</td></tr>';
} else {
    for ($i=0;$i<7;$i++) $html .= '<tr><td class="continuation-line"></td><td></td><td></td></tr>';
}
$html .= '</tbody></table><div class="page-number">Page 2 of 5</div></div>';
$html .= '<div class="page">';
$remainingRevisions = array_slice($revisionRows,7);
{
    $html .= '<div class="section-title">PART 4: REVISIONS, COMMENTS AND RECOMMENDATIONS · CONTINUATION</div><table class="table revision-table"><thead><tr><th>Item Code</th><th>Revisions, comments, suggestions and recommendations</th><th>Due</th></tr></thead><tbody>';
    foreach ($remainingRevisions as [$code,$text]) $html .= '<tr><td>'.$esc($code).'</td><td>'.$esc($text).'</td><td>'.$esc($revisions['routing'] ?? '').'</td></tr>';
    if (!$remainingRevisions) {
        for ($i=0; $i<12; $i++) $html .= '<tr><td class="continuation-line"></td><td></td><td></td></tr>';
    }
    $html .= '</tbody></table>';
}
$html .= '<div class="page-number">Page 3 of 5</div></div>';
$html .= '<div class="page"><header class="masthead"><h1>CEIT-UR-E4</h1><strong>Hearing evidence and deliberation record</strong><div class="subhead">CEIT-UR-E4 continuation | Complete with Parts 1 and 4 before Part 5 signatures</div></header>';
$html .= '<table class="table project"><tr><th>Project / hearing / pack version</th><td>'.$esc(($record['title'] ?? 'Project not recorded').' / Final Hearing / '.($hearing['pack_version'] ?? '')).'</td></tr><tr><th>Private session start / end</th><td class="private">'.($isStudent ? 'Recorded in the restricted institutional hearing file.' : $esc(($hearing['private_start'] ?? '').' / '.($hearing['private_end'] ?? ''))).'</td></tr><tr><th>Adviser withdrawal / return</th><td class="private">'.($isStudent ? 'Recorded in the restricted institutional hearing file.' : $esc($hearing['adviser_withdrawal_return'] ?? '')).'</td></tr><tr><th>Recorder / minutes reference</th><td class="private">'.($isStudent ? 'Restricted institutional record.' : $esc($hearing['recorder_minutes'] ?? '')).'</td></tr><tr><th>Essential outcome / disposition</th><td>'.$esc($hearing['essential_outcome'] ?? 'Not recorded').($isStudent ? ' · Basis retained in restricted hearing record.' : ' · '.$esc($hearing['basis'] ?? '')).'</td></tr></table>';
$html .= '<h3>Selected claims, tests, calculations or evidence examined</h3><table class="table"><thead><tr><th>Criterion / claim</th><th>Evidence / version / check</th><th>Finding / action</th></tr></thead><tbody>';
if ($isStudent) {
    $html .= '<tr><td>Released evidence summary</td><td colspan="2">'.nl2br($esc($hearing['public_summary'] ?? 'Not recorded')).'</td></tr>';
} else {
    $html .= '<tr><td>Selected claims / evidence</td><td colspan="2">'.nl2br($esc($hearing['selected_evidence'] ?? 'Not recorded')).'</td></tr><tr><td>Released evidence summary</td><td colspan="2">'.nl2br($esc($hearing['public_summary'] ?? 'Not recorded')).'</td></tr>';
}
$html .= '</tbody></table><p class="note">Detailed private deliberations, individual evaluator comments and member-specific examination records are not included in this released copy.</p><div class="page-number">Page 4 of 5</div></div>';
$html .= '<div class="page"><header class="masthead"><h1>CEIT-UR-E4</h1><strong>Individual examination and revision routing</strong></header>';
$html .= '<table class="table"><tr><th>Member / Q&amp;A; record</th><td class="private">'.($isStudent ? 'Confidential examination record retained in restricted institutional custody.' : nl2br($esc($hearing['member_qa_record'] ?? ''))).'</td></tr><tr><th>Part 4 item IDs / routing</th><td>'.nl2br($esc($revisions['routing'] ?? 'Identify REQUIRED or OPTIONAL, evidence, verifier and deadline.')).'</td></tr></table>';
$html .= '<p class="note">Any essential-outcome verdict departure must name the criterion, evidence, adopted authority and reasons; retain the actual numerical score. Required corrections and optional improvements must be distinguished. Preserve unresolved factual clarifications and any authorised continuation/review decision.</p>';
if (!empty($record['has_departure'])) $html .= '<table class="table"><tr><th>Adopted authority</th><td>'.$esc($record['departure_authority'] ?? '').'</td></tr><tr><th>Departure reasons</th><td>'.$esc($record['departure_reason'] ?? '').'</td></tr></table>';
$html .= '<div class="section-title">PART 5: SIGNATURES</div><p class="context">Conforme: acknowledge receipt of the verdict and instructions; this does not waive a review right.</p>';
$html .= '<table class="table signature"><tr><th>Proponents - names / signatures</th><td>'.$esc($signatures['proponent_1'] ?? '').' / '.$esc($signatures['proponent_1_date'] ?? '').'<br>'.$esc($signatures['proponent_2'] ?? '').' / '.$esc($signatures['proponent_2_date'] ?? '').'</td></tr><tr><th>Adviser / date</th><td>'.$esc($signatures['adviser'] ?? '').' / '.$esc($signatures['adviser_date'] ?? '').'</td></tr><tr><th>Panel Chairperson / date</th><td>'.$esc($signatures['chairperson'] ?? '').' / '.$esc($signatures['chairperson_date'] ?? '').'</td></tr><tr><th>Panel Member / date</th><td>'.$esc($signatures['member_1'] ?? '').' / '.$esc($signatures['member_1_date'] ?? '').'</td></tr><tr><th>Panel Member / date</th><td>'.$esc($signatures['member_2'] ?? '').' / '.$esc($signatures['member_2_date'] ?? '').'</td></tr></table>';
$html .= '<div class="page-number">Page 5 of 5</div></div></body></html>';
$html = str_replace('</body></html>', (!$isStudent ? e4_pdf_evaluator_detail_pages($proposalDetails, $panel) : '') . '</body></html>', $html);
require_once __DIR__ . '/../php/vendor/autoload.php';
$dompdf = new Dompdf\Dompdf();
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4','portrait');
$dompdf->render();
$filename = 'CEIT-UR-E4-' . preg_replace('/[^A-Za-z0-9_-]+/','-',(string)($record['code'] ?? 'project-'.$projectId)) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: '.(($_GET['download'] ?? '') === '1' ? 'attachment' : 'inline').'; filename="'.$filename.'"');
echo $dompdf->output();