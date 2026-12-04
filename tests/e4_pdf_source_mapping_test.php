<?php
declare(strict_types=1);
// Source checks only; they do not prove rendered page count or official fidelity.
$generator=file_get_contents(__DIR__.'/../php/ceit_ur_e4_pdf.php');
$download=file_get_contents(__DIR__.'/../php/e4_student_dependencies.php');
if(substr_count($generator,'$pdf->AddPage()')!==5)throw new RuntimeException('Expected five explicit page starts.');
foreach(['calculated_score','final_score','verdict_label','due_date'] as $key)if(!str_contains($generator,"['$key']"))throw new RuntimeException('PDF mapping missing: '.$key);
foreach(['REQUIRED CORRECTION','OPTIONAL RECOMMENDATION','CLASSIFICATION NOT PROVIDED'] as $label)if(!str_contains($generator,$label))throw new RuntimeException('Revision classification label missing: '.$label);
foreach(['Hearing Evidence and Deliberation Record','Criterion / claim','Individual Examination and Revision Routing','Member / Q&A record','Part 4 item IDs / routing','Part 5 - Signatures','Proponents names / signatures','Panel Chairperson / date','Panel Member / date','Typed name is not a verified signature.'] as $label)if(!str_contains($generator,$label))throw new RuntimeException('PDF source section missing: '.$label);
foreach(['private_deliberation_record','individual_examination_record','examination_questions','revision_routing_record','acknowledgement_record'] as $private)if(str_contains($download,$private)||str_contains($generator,$private))throw new RuntimeException('Private field referenced in student PDF path.');
$projection=file_get_contents(__DIR__.'/../php/e4_student_revisions.php');
if(!str_contains($download,'p.student_id=?')||!str_contains($download,"e4.status='released'")||!str_contains($projection,'student_visible=1')||!str_contains($download,'e4_student_revision_sql(e4_revision_type_available($pdo))'))throw new RuntimeException('Student PDF access restriction missing.');
echo "e4_pdf_source_mapping: ok\n";
