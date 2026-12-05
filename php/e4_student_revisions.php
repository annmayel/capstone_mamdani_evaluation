<?php
declare(strict_types=1);

/** Select only student-visible revision data; type is available after migration 027. */
function e4_student_revision_sql(bool $hasType): string {
 return 'SELECT item_code,description,due_date'.($hasType?',revision_type':'').' FROM e4_revisions WHERE e4_verdict_id=? AND student_visible=1 ORDER BY id';
}

function e4_revision_type_available(PDO $pdo): bool {
 try {
  if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='sqlite'){
   foreach($pdo->query('PRAGMA table_info(e4_revisions)')->fetchAll(PDO::FETCH_ASSOC) as $column)if(($column['name']??'')==='revision_type')return true;
   return false;
  }
  return (bool)$pdo->query("SHOW COLUMNS FROM `e4_revisions` LIKE 'revision_type'")->fetch(PDO::FETCH_ASSOC);
 } catch(Throwable $e) { error_log('[E4 revision schema] Column detection failed.');return false; }
}
