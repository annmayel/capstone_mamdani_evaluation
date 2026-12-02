<?php
declare(strict_types=1);
require_once __DIR__ . '/../php/analytics_e3_verdicts.php';
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE student_submissions (id INTEGER PRIMARY KEY, project_id INTEGER, stage TEXT)');
$pdo->exec('CREATE TABLE e3_final_verdicts (id INTEGER PRIMARY KEY, project_id INTEGER, final_submission_id INTEGER, verdict_label TEXT, published_at TEXT)');
$pdo->exec('CREATE TABLE projects (id INTEGER PRIMARY KEY, code TEXT, title TEXT)');
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, full_name TEXT, role TEXT, can_evaluate INTEGER)');
$pdo->exec('CREATE TABLE proposal_evaluations (id INTEGER PRIMARY KEY, project_id INTEGER, proposal_submission_id INTEGER, evaluator_id INTEGER, total_score REAL, status TEXT, submitted_at TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE e3_evaluations (id INTEGER PRIMARY KEY, project_id INTEGER, final_submission_id INTEGER, evaluator_id INTEGER, total_score REAL, status TEXT, submitted_at TEXT, created_at TEXT)');
$pdo->exec('CREATE TABLE evaluator_assignments (project_id INTEGER, evaluator_id INTEGER)');
$pdo->exec('CREATE TABLE final_defense_evaluator_assignments (project_id INTEGER, final_submission_id INTEGER, evaluator_id INTEGER)');
$pdo->exec("INSERT INTO student_submissions VALUES (10,1,'proposal'),(11,1,'final'),(12,2,'final'),(13,3,'final'),(14,3,'final'),(15,4,'final'),(16,5,'final'),(17,6,'proposal'),(18,2,'proposal'),(19,1,'proposal')");
$pdo->exec("INSERT INTO e3_final_verdicts VALUES (1,1,11,'Passed','2026-11-03'),(2,2,12,'Unpublished',NULL),(3,3,13,'Superseded','2026-11-04'),(4,5,16,'Requires revisions','2026-11-05'),(5,6,17,'Wrong stage','2026-11-06'),(6,4,11,'Wrong project','2026-11-06')");
$pdo->exec("INSERT INTO projects VALUES (1,'A','Project A'),(2,'B','Project B'),(3,'C','Project C'),(4,'D','Project D'),(5,'E','Project E')");
$pdo->exec("INSERT INTO users VALUES (1,'Evaluator One','evaluator',0),(2,'Evaluator Two','evaluator',0),(3,'Unassigned','evaluator',0)");
$pdo->exec("INSERT INTO evaluator_assignments VALUES (1,1),(2,2)");
$pdo->exec("INSERT INTO final_defense_evaluator_assignments VALUES (1,11,1),(2,12,2)");
$pdo->exec("INSERT INTO proposal_evaluations VALUES (1,1,19,1,80,'submitted','2026-11-01','2026-10-01'),(2,2,18,2,90,'submitted',NULL,'2026-12-01'),(3,1,10,1,10,'submitted','2026-11-01','2026-10-01'),(4,1,19,3,10,'submitted','2026-11-01','2026-10-01'),(5,1,19,1,10,'draft','2026-11-01','2026-10-01')");
$pdo->exec("INSERT INTO e3_evaluations VALUES (1,1,11,1,60,'submitted','2026-11-02','2026-10-01'),(2,1,11,3,10,'submitted','2026-11-02','2026-10-01'),(3,2,12,2,10,'draft','2026-11-02','2026-10-01'),(4,3,13,1,10,'submitted','2026-11-02','2026-10-01')");
$verdicts = analytics_published_e3_verdicts($pdo); ksort($verdicts);
if ($verdicts !== [1=>'Passed',5=>'Requires revisions']) throw new RuntimeException('Published/latest verdict selection failed.');
$source=file_get_contents(__DIR__.'/../dean/analytics.php');
$start=strpos($source, '$filters = ['); $end=strpos($source, '?>', $start);
if ($start === false || $end === false) throw new RuntimeException('Analytics preparation missing.');
$logic=substr($source,$start,$end-$start);
$run=static function(array $query) use ($logic,$pdo): array { $_GET=$query; eval($logic); return compact('dist','totalRated','totalEvaluations','avgProposal','avgFinal','evals','ratingOptions'); };
$all=$run([]);
if ($all['totalRated']!==2 || $all['totalEvaluations']!==3 || $all['avgProposal']!==85.0 || $all['avgFinal']!==60.0 || $all['evals'][0]['proposal_evals']!==1 || $all['evals'][0]['final_evals']!==1) throw new RuntimeException('Unfiltered totals, evaluation scope, or datasets failed.');
$filtered=$run(['from'=>'2026-11-02','to'=>'2026-11-02','evaluator'=>1,'type'=>'final','rating'=>'Passed']);
if ($filtered['totalEvaluations']!==1 || $filtered['totalRated']!==1 || $filtered['dist']!==[['rating'=>'Passed','cnt'=>1]] || $filtered['avgProposal']!==null) throw new RuntimeException('Combined filters failed.');
if ($run(['type'=>'proposal','evaluator'=>2])['dist']!==[]) throw new RuntimeException('Unpublished verdict included with evaluation filters.');
if ($run(['from'=>'2026-12-01','type'=>'proposal'])['totalEvaluations']!==1) throw new RuntimeException('Created date fallback failed.');
if ($run(['rating'=>'Requires revisions'])['totalRated']!==1) throw new RuntimeException('Verdict-only filter missed project without evaluations.');
if ($run(['rating'=>'Missing'])['dist']!==[] || $run([])!==$all) throw new RuntimeException('Empty filter or reset failed.');
function esc($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
foreach (['Average Proposal Score'=>'avgProposal', 'Average Final Hearing Score'=>'avgFinal'] as $label => $variable) {
    if (!preg_match('~<span>'.preg_quote($label, '~').'</span>(<strong>.*?</strong>)~s', $source, $match)) throw new RuntimeException('Average card missing: '.$label);
    $render=static function($value) use ($match,$variable): string { $$variable=$value; ob_start(); eval('?>'.$match[1]); return (string) ob_get_clean(); };
    if (!str_contains($render(null), '&mdash;') || !str_contains($render(0), '>0<small>')) throw new RuntimeException('Missing and zero scores must display distinctly: '.$label);
}
echo "analytics_e3_verdicts: ok\n";
