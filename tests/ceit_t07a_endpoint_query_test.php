<?php
declare(strict_types=1);

// Exercise the endpoint's actual SQL against disposable synthetic records.
$source = file_get_contents(__DIR__ . '/../evaluator/download_proposal_score_sheet.php');
if (!preg_match('/\$pdo->prepare\("(SELECT p\.\*.*?LIMIT 1)"\)/s', $source, $match)) {
    throw new RuntimeException('Could not locate endpoint query.');
}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER, full_name TEXT, role TEXT)');
$pdo->exec('CREATE TABLE projects (id INTEGER, title TEXT, adviser_user_id INTEGER)');
$pdo->exec('CREATE TABLE evaluator_assignments (project_id INTEGER, evaluator_id INTEGER)');
$pdo->exec('CREATE TABLE proposal_evaluations (id INTEGER, project_id INTEGER, proposal_submission_id INTEGER, evaluator_id INTEGER, status TEXT, pfo1_1 REAL, overall_comments TEXT)');
$pdo->exec("INSERT INTO users VALUES (10,'Evaluator A','evaluator'),(11,'Evaluator B','evaluator'),(12,'Evaluator C','evaluator'),(20,'Adviser A','adviser')");
$pdo->exec("INSERT INTO projects VALUES (1,'Synthetic project',20),(2,'Other project',20)");
$pdo->exec('INSERT INTO evaluator_assignments VALUES (1,10),(1,11),(2,12)');
$pdo->exec("INSERT INTO proposal_evaluations VALUES (1,1,100,10,'submitted',9,'A only'),(2,1,100,11,'submitted',3,'B only'),(3,2,200,12,'draft',5,'Draft only')");
$query = $pdo->prepare($match[1]);
$fetch = static function (int $project, int $submission, int $user) use ($query): array|false {
    $query->execute([$project, $submission, $user]);
    return $query->fetch(PDO::FETCH_ASSOC);
};
$a = $fetch(1, 100, 10);
if (!$a || $a['evaluator_name'] !== 'Evaluator A' || $a['title'] !== 'Synthetic project' || (float)$a['pfo1_1'] !== 9.0 || $a['overall_comments'] !== 'A only') throw new RuntimeException('Wrong evaluator data.');
$b = $fetch(1, 100, 11);
if (!$b || $b['evaluator_name'] !== 'Evaluator B' || (float)$b['pfo1_1'] !== 3.0 || $b['overall_comments'] !== 'B only') throw new RuntimeException('Wrong second evaluator data.');
foreach ([[1,100,12],[1,200,10],[2,200,12],[2,100,10],[1,999,10]] as $attempt) {
    if ($fetch(...$attempt) !== false) throw new RuntimeException('Unauthorized or draft evaluation returned.');
}
echo "ceit_t07a_endpoint_query: ok\n";
