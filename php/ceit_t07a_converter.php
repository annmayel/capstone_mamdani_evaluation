<?php
declare(strict_types=1);

/** Run the converter without pipe deadlocks and bound its execution time. */
function ceit_t07a_run_converter(array $command, string $directory, float $timeoutSeconds = 60.0): void
{
    $stdout = $directory . '/converter.stdout';
    $stderr = $directory . '/converter.stderr';
    $process = proc_open($command, [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', $stdout, 'w'], 2 => ['file', $stderr, 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Unable to start converter.');
    $deadline = microtime(true) + $timeoutSeconds;
    $timedOut = false;
    try {
        do {
            $status = proc_get_status($process);
            if (!$status['running']) break;
            if (microtime(true) >= $deadline) {
                $timedOut = true;
                proc_terminate($process);
                $grace = microtime(true) + 2;
                do { usleep(100000); $status = proc_get_status($process); } while ($status['running'] && microtime(true) < $grace);
                if ($status['running'] && PHP_OS_FAMILY !== 'Windows') proc_terminate($process, 9);
                break;
            }
            usleep(100000);
        } while (true);
    } finally {
        $closeStatus = proc_close($process);
    }
    if ($timedOut) throw new RuntimeException('PDF conversion timed out.');
    $exitCode = $status['exitcode'] >= 0 ? $status['exitcode'] : $closeStatus;
    if ($exitCode !== 0) {
        $details = is_file($stderr) ? file_get_contents($stderr, false, null, 0, 4096) : '';
        throw new RuntimeException('PDF conversion failed: ' . ($details ?: 'converter exited unsuccessfully'));
    }
}
