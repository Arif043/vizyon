<?php

declare(strict_types=1);

require __DIR__ . '/Feature/Auth/helpers.php';
$command = [PHP_BINARY, dirname(__DIR__) . '/bin/vizyon', 'migrations', 'list-migrations', '--no-interaction'];
$pipes = [];
$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
    dirname(__DIR__), [...getenv(), 'DATABASE_WRITE_URL' => 'sqlite:///:memory:']);
authCheck(is_resource($process), 'Could not start package CLI.');
$output = stream_get_contents($pipes[1]);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
authCheck(proc_close($process) === 0, 'Package CLI must forward Doctrine arguments successfully.');
authCheck(str_contains($output, 'App\\Migrations\\Version20261008060000'), 'Package CLI must retain existing migration names.');
authCheck($errors === '', 'Package CLI should not emit errors.');
echo "Package CLI argument forwarding and migration identity checks passed.\n";
