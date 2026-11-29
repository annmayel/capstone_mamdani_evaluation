<?php
declare(strict_types=1);

// Synthetic in-memory data uses the endpoint's own query and template helper.
require_once __DIR__ . '/../php/ceit_t07a_template.php';
$output = $argv[1] ?? '';
if (!is_dir($output) || !is_writable($output)) throw new RuntimeException('Supply an existing writable output directory.');
$source = file_get_contents(__DIR__ . '/../evaluator/download_proposal_score_sheet.php');
if (!preg_match('/\$pdo->prepare\("(SELECT p\.\*.*?LIMIT 1)"\)/s', $source, $match)) throw new RuntimeException('Endpoint query not found.');
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE users (id INTEGER, full_name TEXT, role TEXT)');
$db->exec('CREATE TABLE projects (id INTEGER, title TEXT, adviser_user_id INTEGER)');
$db->exec('CREATE TABLE evaluator_assignments (project_id INTEGER, evaluator_id INTEGER)');
$commentColumns = array_column(proposal_criteria(), 'comment_key');
$db->exec('CREATE TABLE proposal_evaluations (project_id INTEGER, proposal_submission_id INTEGER, evaluator_id INTEGER, status TEXT, ' . implode(' TEXT, ', $commentColumns) . ' TEXT)');
$db->exec("INSERT INTO users VALUES (10,'Synthetic Evaluator A','evaluator'),(11,'Synthetic Evaluator B','evaluator'),(20,'Synthetic Adviser','adviser')");
$db->exec("INSERT INTO projects VALUES (1,'Synthetic Project',20)");
$db->exec('INSERT INTO evaluator_assignments VALUES (1,10),(1,11)');
$insert = $db->prepare('INSERT INTO proposal_evaluations (project_id,proposal_submission_id,evaluator_id,status,pfo1_1_comment,pfo1_2_comment,pfo1_3_comment) VALUES (1,100,?,?, ?,?,?)');
$comments = ['Improve the introduction and provide updated references.', 'Make the objectives more measurable.', 'Clarify the project scope and limitations.'];
$insert->execute([10, 'submitted', ...$comments]);
$insert->execute([11, 'submitted', 'Evaluator B private comment.', null, null]);
$query = $db->prepare($match[1]);
$fetch = static function (int $id) use ($query): array { $query->execute([1,100,$id]); $row=$query->fetch(PDO::FETCH_ASSOC); if (!$row) throw new RuntimeException('Synthetic evaluator not found.'); return $row; };
$template = __DIR__ . '/../resources/templates/ceit-t07a.docx';
$a = $fetch(10); $b = $fetch(11);
if ($a['pfo1_1_comment'] !== $comments[0] || $b['pfo1_1_comment'] !== 'Evaluator B private comment.') throw new RuntimeException('Endpoint query mixed evaluator records.');
ceit_t07a_populate_docx($template, "$output/mapping-a.docx", $a);
ceit_t07a_populate_docx($template, "$output/mapping-b.docx", $b);
$empty = $a; foreach (proposal_criteria() as $criterion) $empty[$criterion['comment_key']] = '';
ceit_t07a_populate_docx($template, "$output/mapping-empty.docx", $empty);
foreach (proposal_criteria() as $code => $criterion) {
    $db->exec('UPDATE proposal_evaluations SET ' . implode(',', array_map(static fn($column) => $column . '=NULL', $commentColumns)) . ' WHERE evaluator_id=10');
    $update = $db->prepare('UPDATE proposal_evaluations SET ' . $criterion['comment_key'] . '=? WHERE evaluator_id=10');
    $update->execute(['Distinct feedback for ' . $code . '.']);
    ceit_t07a_populate_docx($template, "$output/mapping-single-$code.docx", $fetch(10));
}
$long = $a;
foreach (['pfo1_1_comment','pfo1_2_comment','pfo1_3_comment'] as $key) $long[$key] = strtoupper($key) . ' ' . str_repeat('Synthetic continuation words. ', 58) . ' END-' . strtoupper($key);
$lines = [];
for ($line = 1; $line <= 75; $line++) $lines[] = sprintf('Line %03d evidence.', $line);
$long['pfo1_1_comment'] = "PFO1_1_COMMENT\n" . implode("\n", $lines) . "\nEND-PFO1_1_COMMENT";
if (strlen($long['pfo1_1_comment']) > 2000) throw new RuntimeException('Long fixture exceeds evaluator comment limit.');
ceit_t07a_populate_docx($template, "$output/mapping-long.docx", $long);
echo "Synthetic endpoint-query mapping fixtures created.\n";
