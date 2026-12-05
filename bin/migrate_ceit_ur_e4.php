<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    require_once __DIR__ . '/../config.php';

    $migrationPath = __DIR__ . '/../sql/migrations/026_ceit_ur_e4_verdict.sql';
    $migrationSql = file_get_contents($migrationPath);
    if ($migrationSql === false) {
        throw new RuntimeException('CEIT-UR-E4 migration file could not be read.');
    }

    $migrationSql = preg_replace('/^\s*--.*(?:\r?\n|$)/m', '', $migrationSql);
    if (trim((string) $migrationSql) === '') {
        throw new RuntimeException('CEIT-UR-E4 migration file is empty.');
    }

    $pdo->exec($migrationSql);
    fwrite(STDOUT, "CEIT-UR-E4 migration completed.\n");
} catch (Throwable $error) {
    error_log('CEIT-UR-E4 migration failed: ' . $error->getMessage());
    fwrite(STDERR, "CEIT-UR-E4 migration failed; see the PHP error log.\n");
    exit(1);
}
