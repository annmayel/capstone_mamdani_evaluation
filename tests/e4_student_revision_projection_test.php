<?php
declare(strict_types=1);
require_once __DIR__.'/../php/e4_student_revisions.php';
$with=e4_student_revision_sql(true);$without=e4_student_revision_sql(false);
if(!str_contains($with,',revision_type')||str_contains($without,'revision_type'))throw new RuntimeException('Optional classification projection incorrect.');
foreach([$with,$without] as $sql)if(!str_contains($sql,'e4_verdict_id=? AND student_visible=1'))throw new RuntimeException('Student visibility filter missing.');
$source=file_get_contents(__DIR__.'/../php/e4_student_dependencies.php');
if(!str_contains($source,'e4_student_revision_sql(e4_revision_type_available($pdo))')||!str_contains($source,'ceit_ur_e4_pdf($record,$gates,$revisions)'))throw new RuntimeException('Download route does not use projection and pass its rows to the generator.');
echo "e4_student_revision_projection: ok\n";
