<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../php/submissions.php';
require_once __DIR__ . '/../php/stage_submission_migration.php';
require_once __DIR__ . '/../php/proposal_scoring_migration.php';
require_once __DIR__ . '/../php/evaluation_feedback_migration.php';
require_once __DIR__ . '/../php/chairperson_evaluation_migration.php';

$migration = '018/019/020/021/024/025/026';

try {
    ensure_proposal_scoring_schema($pdo);
    ensure_stage_submission_schema($pdo);
    ensure_evaluation_feedback_schema($pdo);
    ensure_chairperson_evaluation_schema($pdo);
    foreach (['021_ceit_t07a_proposal_evaluations.sql', '024_final_defense_evaluator_assignments.sql', '025_e3_criterion_comments.sql', '026_ceit_ur_e4_verdict.sql'] as $migrationFile) {
        $migrationSql = file_get_contents(__DIR__ . '/../sql/migrations/' . $migrationFile);
        if ($migrationSql === false) {
            throw new RuntimeException('Workflow migration could not be read: ' . $migrationFile);
        }
        if (trim($migrationSql) !== '') {
            foreach (preg_split('/;\s*(?:\r?\n|$)/', $migrationSql) as $statement) {
                $statement = trim($statement);
                $statement = preg_replace('/^\s*--.*(?:\r?\n|$)/m', '', $statement);
                $statement = trim((string) $statement);
                if ($statement !== '') {
                    $pdo->exec($statement);
                }
            }
        }
    }
    fwrite(STDOUT, "Workflow schema migrations completed.\n");
} catch (Throwable $error) {
    $operation = (string) ($GLOBALS['stage_submission_migration_operation'] ?? 'unknown');
    log_workflow_database_error('workflow_schema_migration', $operation, $error, $migration);
    fwrite(STDERR, "Workflow schema migration failed; see the PHP error log for details.\n");
    exit(1);
}
