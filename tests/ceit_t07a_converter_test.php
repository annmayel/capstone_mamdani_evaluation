<?php
declare(strict_types=1);
require_once __DIR__ . '/../php/ceit_t07a_converter.php';
$dir = sys_get_temp_dir() . '/ceit-converter-test-' . bin2hex(random_bytes(8));
if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create test directory.');
try {
    ceit_t07a_run_converter([PHP_BINARY, '-r', 'fwrite(STDERR, str_repeat("e", 200000)); fwrite(STDOUT, str_repeat("o", 200000));'], $dir, 10);
    if (filesize($dir . '/converter.stderr') !== 200000 || filesize($dir . '/converter.stdout') !== 200000) throw new RuntimeException('Converter output was not captured.');
    $start = microtime(true); $timeout = false;
    try { ceit_t07a_run_converter([PHP_BINARY, '-r', 'sleep(10);'], $dir, 0.3); }
    catch (RuntimeException $e) { $timeout = str_contains($e->getMessage(), 'timed out'); }
    if (!$timeout || microtime(true) - $start > 5) throw new RuntimeException('Converter timeout failed.');
    $failed = false;
    try { ceit_t07a_run_converter([PHP_BINARY, '-r', 'fwrite(STDERR, "synthetic failure"); exit(7);'], $dir, 10); }
    catch (RuntimeException $e) { $failed = str_contains($e->getMessage(), 'synthetic failure'); }
    if (!$failed) throw new RuntimeException('Converter failure not reported.');
    echo "ceit_t07a_converter: ok\n";
} finally {
    foreach (glob($dir . '/*') ?: [] as $file) unlink($file);
    rmdir($dir);
}
