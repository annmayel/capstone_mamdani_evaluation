<?php
declare(strict_types=1);
foreach (['e4_result.php','download_e4_record.php'] as $file) {
 $source=file_get_contents(__DIR__.'/../students/'.$file).file_get_contents(__DIR__.'/../php/e4_student_dependencies.php');
 if(str_contains($source,'e4.*') || str_contains($source,'private_deliberation_record') || str_contains($source,'individual_examination_record') || str_contains($source,'examination_questions') || str_contains($source,'revision_routing_record') || str_contains($source,'acknowledgement_record'))throw new RuntimeException($file.' references private E4 fields');
 if(!str_contains($source,'p.student_id=?') || !str_contains($source,"e4.status='released'") && !str_contains($source,"e4.status=\\'released\\'"))throw new RuntimeException($file.' lacks ownership or release filter');
}
echo "e4_student_private_projection: ok\n";
