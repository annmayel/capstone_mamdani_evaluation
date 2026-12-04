<?php
$root = dirname(__DIR__);
require_once $root . '/php/e4.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users(id INTEGER PRIMARY KEY,full_name TEXT,email TEXT)");
$pdo->exec("CREATE TABLE final_defense_evaluator_assignments(id INTEGER PRIMARY KEY AUTOINCREMENT,project_id INTEGER,final_submission_id INTEGER,evaluator_id INTEGER,assigned_by INTEGER,status TEXT)");
$pdo->exec("CREATE TABLE e3_evaluations(
 id INTEGER PRIMARY KEY,project_id INTEGER,evaluator_id INTEGER,final_submission_id INTEGER,status TEXT,
 fr1_1 REAL,fr1_2 REAL,fr1_3 REAL,fr1_4 REAL,arc2_1 REAL,arc2_2 REAL,arc2_3 REAL,
 dp3_1 REAL,dp3_2 REAL,pmd4_1 REAL,pmd4_2 REAL,pmd4_3 REAL,total_score REAL
)");

$pdo->exec("INSERT INTO users VALUES(40,'Chairperson','chair@example.test'),(41,'Member One','one@example.test'),(42,'Member Two','two@example.test')");
foreach ([40,41,42] as $evaluatorId) {
    $pdo->exec("INSERT INTO final_defense_evaluator_assignments(project_id,final_submission_id,evaluator_id,assigned_by,status) VALUES(8,21,$evaluatorId,40,'completed')");
}
foreach ([40,41,42] as $evaluatorId) {
    $pdo->exec("INSERT INTO e3_evaluations(project_id,evaluator_id,final_submission_id,status,fr1_1,fr1_2,fr1_3,fr1_4,arc2_1,arc2_2,arc2_3,dp3_1,dp3_2,pmd4_1,pmd4_2,pmd4_3,total_score)
              VALUES(8,$evaluatorId,21,'submitted',5,20,20,5,5,10,5,5,5,5,10,5,100)");
}

$panel = e4_panel_data($pdo, 8, 21);
if (!$panel['complete'] || count($panel['evaluations']) !== 3 || (float) $panel['calculated_score'] !== 100.0) {
    throw new RuntimeException('Three-submission panel consolidation failed.');
}
if (!e4_authorized_chairperson($pdo, 8, 21, 40) || e4_authorized_chairperson($pdo, 8, 21, 41)) {
    throw new RuntimeException('Chairperson authorization check failed.');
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
$hearing = array_fill_keys(['pack_version', 'private_start', 'private_end', 'adviser_withdrawal_return', 'recorder_minutes', 'essential_outcome', 'basis', 'selected_evidence', 'member_qa_record'], 'Recorded');
$signatures = array_fill_keys(['proponent_1', 'proponent_2', 'adviser', 'chairperson', 'member_1', 'member_2'], 'Recorded');
foreach (['proponent_1_date', 'proponent_2_date', 'adviser_date', 'chairperson_date', 'member_1_date', 'member_2_date'] as $dateKey) {
    $signatures[$dateKey] = '2026-06-05';
}
$releaseErrors = e4_release_validation($panel, $gate, $hearing, ['items' => '', 'routing' => ''], $signatures, 100, '', '');
if ($releaseErrors) {
    throw new RuntimeException('Complete CEIT-UR-E4 release data was rejected: ' . implode(' ', $releaseErrors));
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
foreach ([ $root . '/dean/e4_verdict.php', $root . '/students/e4_result.php', $root . '/dean/view_e4_pdf.php', $root . '/students/view_e4_pdf.php' ] as $file) {
    if (!is_file($file)) throw new RuntimeException('CEIT-UR-E4 file missing: ' . $file);
}
$chairpersonForm = file_get_contents($root . '/dean/e4_verdict.php');
$officialPdf = file_get_contents($root . '/dean/view_e4_pdf.php');
if (!str_contains($chairpersonForm, 'Proposal Evaluation Score (reference only)')
    || !str_contains($officialPdf, 'p.proposal_official_score')
    || !str_contains($officialPdf, 'does not affect the Final Hearing verdict')) {
    throw new RuntimeException('E4 must show the Proposal Evaluation score separately from the Final Hearing verdict score.');
}

echo "e4_verdict: ok\n";
