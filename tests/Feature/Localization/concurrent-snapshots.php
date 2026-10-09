<?php

declare(strict_types=1);

// Exercise real atomic replacements while two processes publish under the writer lock.
$processes = [];
$gate = $directory . '/routing.start';
for ($index = 0; $index < 2; $index++) {
    $pipes = [];
    $process = proc_open([PHP_BINARY, __DIR__ . '/snapshot-writer.php', $directory, $gate],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    authCheck(is_resource($process), 'Could not start concurrent routing writer.');
    $processes[] = [$process, $pipes];
    authCheck(fgets($pipes[1]) === "ready\n", 'Concurrent writer must reach the start gate.');
}
try {
    file_put_contents($gate, 'start');
    $seen = [];
    for ($index = 0; $index < 2500; $index++) {
        $generation = $store->read();
        $seen[count($generation->presentation['languages'])] = true;
        authCheck(in_array($generation->presentation['languages'], [['de-DE'], ['de-DE', 'en-GB']], true), 'Readers must see one complete generation.');
    }
} finally {
    foreach ($processes as [$process, $pipes]) {
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        authCheck(proc_close($process) === 0 && $errors === '', 'Concurrent publication must finish successfully.');
    }
}
authCheck(isset($seen[1], $seen[2]), 'Readers must observe both complete generations during publication.');
authCheck(glob($directory . '/.routing-*') === [], 'Concurrent writers must clean staged files.');
