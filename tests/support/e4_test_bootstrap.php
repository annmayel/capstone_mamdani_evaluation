<?php
declare(strict_types=1);

/** Preparation-only consistency check. It never connects, executes SQL, or proves isolation. */
function e4_test_bootstrap_validate(array $c): void
{
    $keys = ['configuration_source','host','port','database','username','credential_reference',
        'expected_pid','observed_pid','expected_process_start','observed_process_start',
        'expected_executable','observed_executable','expected_endpoint','observed_endpoint',
        'expected_datadir','observed_datadir','expected_database','observed_database',
        'expected_version','observed_version'];
    if (array_diff(array_keys($c), $keys) || array_diff($keys, array_keys($c))) throw new InvalidArgumentException('Incomplete or unexpected test configuration.');
    foreach ($keys as $key) if (!is_string($c[$key]) || trim($c[$key]) === '') throw new InvalidArgumentException('Incomplete test configuration.');
    if ($c['configuration_source'] !== 'explicit-test-only' || $c['host'] !== '127.0.0.1' || !ctype_digit($c['port']) || (int)$c['port'] < 1024 || (int)$c['port'] > 65535 || (int)$c['port'] === 3306) throw new InvalidArgumentException('Rejected target.');
    if (!preg_match('/\Ae4_test_[a-z0-9_]+\z/', $c['database']) || preg_match('/prod|railway|capstone/', $c['database']) || !preg_match('/\Ae4_test_[a-z0-9_]+\z/', $c['username'])) throw new InvalidArgumentException('Rejected target.');
    if (!preg_match('/\A[1-9][0-9]*\z/', $c['expected_pid'])) throw new InvalidArgumentException('Invalid identity.');
    foreach (['pid','process_start','executable','endpoint','datadir','database','version'] as $field) {
        if ($c['expected_'.$field] !== $c['observed_'.$field]) throw new InvalidArgumentException('Identity mismatch.');
    }
    if ($c['expected_endpoint'] !== $c['host'].':'.$c['port'] || $c['expected_database'] !== $c['database']) throw new InvalidArgumentException('Target mismatch.');
    $path = str_replace('/', '\\', $c['expected_datadir']);
    $root = str_replace('/', '\\', dirname(__DIR__, 2)).'\\tmp\\';
    if (stripos($path, $root) !== 0 || str_contains($path, '..') || strpos($path, ':', 2) !== false || stripos($path, 'xampp') !== false) throw new InvalidArgumentException('Rejected data directory.');
}
