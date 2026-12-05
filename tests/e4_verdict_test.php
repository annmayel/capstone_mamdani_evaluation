<?php
$root = dirname(__DIR__);
require_once $root . '/php/e4.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,full_name TEXT,email TEXT)");
$pdo->exec("CREATE TABLE final_defense_evaluator_assignments(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER,final_submission_id INTEGER,evaluator_id INTEGER,assigned_by INTEGER,status TEXT)");
$pdo->exec("CREATE TABLE student_submissions(id INTEGER PRIMARY KEY,project_id INTEGER,stage TEXT)");
$pdo->exec("CREATE TABLE e3_criterion_comments(id INTEGER PRIMARY KEY AUTOINCREMENT,evaluation_id INTEGER,evaluator_id INTEGER,item_code TEXT,comment TEXT)");
$pdo->exec("CREATE TABLE e3_evaluations(
 id INTEGER PRIMARY KEY,project_id INTEGER,evaluator_id INTEGER,final_submission_id INTEGER,status TEXT,
 fr1_1 REAL,fr1_2 REAL,fr1_3 REAL,fr1_4 REAL,arc2_1 REAL,arc2_2 REAL,arc2_3 REAL,
 dp3_1 REAL,dp3_2 REAL,pmd4_1 REAL,pmd4_2 REAL,pmd4_3 REAL,total_score REAL,revisions TEXT,remarks TEXT
)");
$proposalColumns = [
    'id INTEGER PRIMARY KEY AUTOINCREMENT',
    'project_id INTEGER',
    'proposal_submission_id INTEGER',
    'evaluator_id INTEGER',
    'status TEXT',
];
foreach (proposal_criteria() as $criterion) {
    $proposalColumns[] = $criterion['key'] . ' REAL';
    $proposalColumns[] = $criterion['comment_key'] . ' TEXT';
}
$proposalColumns[] = 'total_score REAL';
$proposalColumns[] = 'overall_comments TEXT';
$proposalColumns[] = 'recommendations TEXT';
$proposalColumns[] = 'required_revisions TEXT';
$pdo->exec('CREATE TABLE proposal_evaluations (' . implode(',', $proposalColumns) . ')');

$pdo->exec("INSERT INTO users VALUES(40,'Chairperson','chair@example.test'),(41,'Member One','one@example.test'),(42,'Member Two','two@example.test')");
$pdo->exec("INSERT INTO student_submissions VALUES(21,8,'final')");
foreach ([40,41,42] as $evaluatorId) {
    $pdo->exec("INSERT INTO final_defense_evaluator_assignments(project_id,final_submission_id,evaluator_id,assigned_by,status) VALUES(8,21,$evaluatorId,40,'completed')");
}
foreach ([40,41,42] as $evaluatorId) {
    $pdo->exec("INSERT INTO e3_evaluations(project_id,evaluator_id,final_submission_id,status,fr1_1,fr1_2,fr1_3,fr1_4,arc2_1,arc2_2,arc2_3,dp3_1,dp3_2,pmd4_1,pmd4_2,pmd4_3,total_score)
              VALUES(8,$evaluatorId,21,'submitted',5,20,20,5,5,10,5,5,5,5,10,5,100)");
}
$pdo->exec("INSERT INTO e3_criterion_comments(evaluation_id,evaluator_id,item_code,comment)
            SELECT id,evaluator_id,'FR1.1','Final Hearing criterion feedback' FROM e3_evaluations WHERE evaluator_id=40");

$panel = e4_panel_data($pdo, 8, 21);
if (!$panel['complete'] || count($panel['evaluations']) !== 3 || (float) $panel['calculated_score'] !== 100.0) {
    throw new RuntimeException('Three-submission panel consolidation failed.');
}
if ($panel['evaluations'][0]['criterion_details']['FR1.1']['comment'] !== 'Final Hearing criterion feedback') {
    throw new RuntimeException('Final Hearing evaluator criterion comments were not loaded.');
}
if (!e4_authorized_chairperson($pdo, 8, 21, 40) || e4_authorized_chairperson($pdo, 8, 21, 41)) {
    throw new RuntimeException('Chairperson authorization check failed.');
}
$proposalCriteria = proposal_criteria();
$proposalFields = ['project_id','proposal_submission_id','evaluator_id','status'];
foreach ($proposalCriteria as $criterion) {
    $proposalFields[] = $criterion['key'];
    $proposalFields[] = $criterion['comment_key'];
}
$proposalFields = array_merge($proposalFields, ['total_score','overall_comments','recommendations','required_revisions']);
$proposalInsert = $pdo->prepare(
    'INSERT INTO proposal_evaluations (' . implode(',', $proposalFields) . ') VALUES (' . implode(',', array_fill(0, count($proposalFields), '?')) . ')'
);
foreach ([40,41,42] as $evaluatorId) {
    $proposalSubmissionId = $evaluatorId === 42 ? 99 : 12;
    $values = [8,$proposalSubmissionId,$evaluatorId,'submitted'];
    foreach ($proposalCriteria as $criterion) {
        $values[] = $criterion['maximum'];
        $values[] = $criterion['key'] === 'pfo1_1' && $evaluatorId === 40 ? 'Proposal criterion feedback' : '';
    }
    $values = array_merge($values, [100,'Overall proposal feedback','Proposal recommendation','Proposal revision']);
    $proposalInsert->execute($values);
}
$proposalDetails = e4_proposal_data($pdo, ['id'=>8,'proposal_verdict_submission_id'=>12,'proposal_official_score'=>84.5]);
if (count($proposalDetails['evaluations']) !== 2
    || $proposalDetails['official_score'] !== 84.5
    || (float) $proposalDetails['calculated_score'] !== 100.0
    || $proposalDetails['evaluations'][0]['criterion_details']['PFO1.1']['comment'] !== 'Proposal criterion feedback') {
    throw new RuntimeException('Official Proposal evaluator scores and comments were not loaded by exact submission.');
}
if (e4_official_verdict(95)['label'] !== 'PASSED / APPROVED (No Revision)'
    || e4_official_verdict(80)['label'] !== 'PASSED / APPROVED (Minor Revision)'
    || e4_official_verdict(60)['label'] !== 'PASSED / APPROVED (Major Revision)'
    || e4_official_verdict(50)['label'] !== 'REDEFENSE'
    || e4_official_verdict(49)['label'] !== 'FAILED') {
    throw new RuntimeException('Official CEIT-UR-E4 score band failed.');
}
$gate = array_fill_keys(array_keys(e4_gate_requirements()), true);
$gate += ['venue' => 'Room 1', 'actual_start' => '09:00', 'actual_end' => '11:00'];
$hearing = array_fill_keys(['pack_version', 'private_start', 'private_end', 'adviser_withdrawal_return', 'recorder_minutes', 'essential_outcome', 'basis', 'selected_evidence', 'member_qa_record', 'public_summary'], 'Recorded');
$signatures = array_fill_keys(['proponent_1', 'proponent_2', 'adviser', 'chairperson', 'member_1', 'member_2'], 'Recorded');
foreach (['proponent_1_date', 'proponent_2_date', 'adviser_date', 'chairperson_date', 'member_1_date', 'member_2_date'] as $dateKey) {
    $signatures[$dateKey] = '2026-06-05';
}
$releaseErrors = e4_release_validation($panel, $gate, $hearing, ['items' => '', 'routing' => ''], $signatures, 100, '', '');
if ($releaseErrors) {
    throw new RuntimeException('Complete CEIT-UR-E4 release data was rejected: ' . implode(' ', $releaseErrors));
}
$invalidTimeGate = $gate;
$invalidTimeGate['actual_end'] = '08:00';
$releaseErrors = e4_release_validation($panel, $invalidTimeGate, $hearing, ['items' => '', 'routing' => ''], $signatures, 100, '', '');
if (!in_array('Enter a valid actual start and end time; the end must be later than the start.', $releaseErrors, true)) {
    throw new RuntimeException('CEIT-UR-E4 release accepted an end time before the hearing start.');
}
$signatures['chairperson_date'] = '';
$releaseErrors = e4_release_validation($panel, $gate, $hearing, ['items' => '', 'routing' => ''], $signatures, 100, '', '');
if (!in_array('Enter the date for each Part 5 signatory.', $releaseErrors, true)) {
    throw new RuntimeException('CEIT-UR-E4 release accepted a missing signatory date.');
}

$migration = file_get_contents($root . '/sql/migrations/026_ceit_ur_e4_verdict.sql');
foreach (['ceit_ur_e4_verdicts','final_submission_id','published_at','uniq_ceit_ur_e4_submission'] as $marker) {
    if (!str_contains($migration, $marker)) {
        throw new RuntimeException('CEIT-UR-E4 migration marker missing: ' . $marker);
    }
}
$startupMigration = file_get_contents($root . '/bin/migrate_ceit_ur_e4.php');
$dockerfile = file_get_contents($root . '/Dockerfile');
if (!str_contains($startupMigration, "PHP_SAPI !== 'cli'")
    || !str_contains($startupMigration, '026_ceit_ur_e4_verdict.sql')
    || !str_contains($dockerfile, 'php /var/www/html/bin/migrate_ceit_ur_e4.php')) {
    throw new RuntimeException('Railway startup must apply the CLI-only, additive CEIT-UR-E4 migration.');
}
foreach ([ $root . '/dean/e4_verdict.php', $root . '/students/e4_result.php', $root . '/dean/view_e4_pdf.php', $root . '/students/view_e4_pdf.php' ] as $file) {
    if (!is_file($file)) throw new RuntimeException('CEIT-UR-E4 file missing: ' . $file);
}
$studentResult = file_get_contents($root . '/students/e4_result.php');
$studentPdfRoute = file_get_contents($root . '/students/view_e4_pdf.php');
$studentPdfRenderer = file_get_contents($root . '/dean/view_e4_pdf.php');
if (str_contains($studentResult, 'BSIT')
    || !str_contains($studentResult, 'v.status=? AND v.published_at IS NOT NULL')
    || !str_contains($studentResult, 'view_e4_pdf.php?project_id=')
    || !str_contains($studentPdfRoute, 'SELECT id FROM projects WHERE student_id=? LIMIT 1')
    || !str_contains($studentPdfRoute, 'status=? AND published_at IS NOT NULL')
    || !str_contains($studentPdfRenderer, "\$isStudent ? 'Assigned evaluator'")) {
    throw new RuntimeException('Student E4 must use database programme data, project-scoped released records, and a redacted PDF view.');
}
$chairpersonForm = file_get_contents($root . '/dean/e4_verdict.php');
$pdfDetailPages = e4_pdf_evaluator_detail_pages($proposalDetails, $panel);
if (!str_contains($chairpersonForm, 'Proposal Evaluation — Individual Evaluator Scores and Comments')
    || !str_contains($chairpersonForm, 'Final Hearing E3 — Individual Evaluator Scores and Comments')
    || !str_contains($pdfDetailPages, 'SUPPLEMENT — PROPOSAL EVALUATOR SCORE AND COMMENTS')
    || !str_contains($pdfDetailPages, 'SUPPLEMENT — FINAL HEARING E3 EVALUATOR SCORE AND COMMENTS')
    || !str_contains($pdfDetailPages, 'Proposal criterion feedback')
    || !str_contains($pdfDetailPages, 'Final Hearing criterion feedback')) {
    throw new RuntimeException('E4 form and PDF must include per-evaluator Proposal and Final Hearing criterion details.');
}
$escapedProposalDetails = $proposalDetails;
$escapedProposalDetails['evaluations'][0]['criterion_details']['PFO1.1']['comment'] = '<script>alert(1)</script>';
$escapedPdfPages = e4_pdf_evaluator_detail_pages($escapedProposalDetails, $panel);
if (str_contains($escapedPdfPages, '<script>') || !str_contains($escapedPdfPages, '&lt;script&gt;')) {
    throw new RuntimeException('E4 PDF evaluator comments must be HTML-escaped.');
}
require_once $root . '/php/vendor/autoload.php';
$longProposalDetails = $proposalDetails;
$longProposalDetails['evaluations'][0]['criterion_details']['PFO1.1']['comment'] = str_repeat('Long evaluator feedback paragraph. ', 180);
$longPdfPages = e4_pdf_evaluator_detail_pages($longProposalDetails, $panel);
$dompdf = new Dompdf\Dompdf();
$dompdf->loadHtml('<!doctype html><html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px}.page{page-break-after:always;min-height:250mm}.page:last-child{page-break-after:auto}</style></head><body>' . $longPdfPages . '</body></html>');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
if (!str_starts_with($dompdf->output(), '%PDF-') || $dompdf->getCanvas()->get_page_count() < 5) {
    throw new RuntimeException('E4 evaluator detail pages did not render as a PDF.');
}
$migrationRunner = file_get_contents($root . '/bin/migrate_workflow_schema.php');
foreach (['021_ceit_t07a_proposal_evaluations.sql','024_final_defense_evaluator_assignments.sql','025_e3_criterion_comments.sql','026_ceit_ur_e4_verdict.sql'] as $migrationFile) {
    if (!str_contains($migrationRunner, $migrationFile)) {
        throw new RuntimeException('Workflow migration runner is missing ' . $migrationFile);
    }
}

echo "e4_verdict: ok\n";
