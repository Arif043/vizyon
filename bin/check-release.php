<?php

declare(strict_types=1);

/** Runs isolated checks without reading or modifying an installation's database. */
$root = dirname(__DIR__); chdir($root);
$logs = $root . '/var/release-checks';
if (!is_dir($logs) && !mkdir($logs, 0700, true)) throw new RuntimeException('Cannot create release check logs.');
$commands = [['composer', 'validate', '--strict', '--no-check-publish'], ['npm', 'run', 'check:css'], ['composer', 'analyse'], ['npm', 'test']];
foreach (glob($root . '/tests/*.php') as $test) {
    if (!in_array(basename($test), ['table-prefix-mariadb.php', 'auth-race.php', 'appointment-booking-race.php', 'mail-integration.php'], true)) $commands[] = [PHP_BINARY, $test];
}
$commands[] = ['composer', 'audit', '--locked']; $commands[] = ['npm', 'audit'];
$failed = [];
foreach ($commands as $index => $command) {
    $name = basename($command[1]); $log = $logs . '/' . $index . '-' . $name . '.log';
    $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes, $root,
        [...getenv(), 'DATABASE_WRITE_URL' => 'sqlite:///:memory:', 'DATABASE_READ_URL' => '', 'APP_BASE_PATH' => '', 'AUTH_COOKIE_SECURE' => 'false']);
    $ok = is_resource($process) && proc_close($process) === 0; chmod($log, 0600);
    fwrite(STDOUT, ($ok ? 'PASS ' : 'FAIL ') . implode(' ', array_map('basename', $command)) . "\n");
    if (!$ok) { $failed[] = $log; fwrite(STDERR, implode("\n", array_slice(explode("\n", file_get_contents($log)), -30)) . "\n"); }
}
if ($failed) { fwrite(STDERR, count($failed) . " release checks failed. See var/release-checks.\n"); exit(1); }
fwrite(STDOUT, count($commands) . " release checks passed. MariaDB and mail checks run separately in CI.\n");
