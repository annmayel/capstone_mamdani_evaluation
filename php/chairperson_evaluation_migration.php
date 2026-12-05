<?php
declare(strict_types=1);

function ensure_chairperson_evaluation_schema(PDO $pdo): void
{
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') return;
    $database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    $lockName = 'chairperson-evaluation-' . substr(hash('sha256', $database), 0, 40);
    $lock = $pdo->prepare('SELECT GET_LOCK(?,15)');
    $lock->execute([$lockName]);
    if ((int) $lock->fetchColumn() !== 1) throw new RuntimeException('Could not acquire migration 029 lock.');
    try {
        $required = [
            'final_hearing_chairperson_appointments',
            'chairperson_evaluations',
            'chairperson_evaluation_comments',
            'chairperson_assignment_audit',
        ];
        $missing = [];
        foreach ($required as $table) {
            $stmt = $pdo->prepare('SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $stmt->execute([$table]);
            if (!$stmt->fetchColumn()) $missing[] = $table;
        }
        $tableMissing = count($missing) > 0;
        $sql = file_get_contents(dirname(__DIR__) . '/sql/migrations/029_chairperson_evaluator_workspace.sql');
        if (!is_string($sql) || trim($sql) === '') throw new RuntimeException('Migration 029 could not be read.');
        $pdo->exec($sql);
    } finally {
        $release = $pdo->prepare('SELECT RELEASE_LOCK(?)');
        $release->execute([$lockName]);
    }
}
