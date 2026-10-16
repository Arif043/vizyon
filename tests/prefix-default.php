<?php

declare(strict_types=1);

use Vizyon\Shared\Persistence\{PrefixStore, TablePrefix};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-prefix-default-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
copy(dirname(__DIR__) . '/example2/.env.example', $directory . '/.env');
$environment = require dirname(__DIR__) . '/example2/config/environment.php';
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('DATABASE_TABLE_PREFIX');
putenv('DATABASE_TABLE_PREFIX_DEFAULT');

try {
    $environment($directory);
    authCheck(getenv('DATABASE_TABLE_PREFIX') === false, 'The example prefix must be a suggestion, not an explicit locked setting.');
    authCheck(getenv('AUTH_SESSION_NAME') === 'vizyon_example2_session', 'Installation values must be loaded from .env.');
    authCheck(PrefixStore::configured($directory) === 'example2_', 'A fresh example must still query its own namespace.');
    $store = new PrefixStore($directory . '/var/database');
    $store->write(new TablePrefix('chosen_'), 'ready');
    $environment($directory);
    authCheck(PrefixStore::configured($directory) === 'chosen_', 'A saved selection must override the suggestion after restart.');
    putenv('DATABASE_TABLE_PREFIX=forced_');
    $environment($directory);
    authCheck(getenv('DATABASE_TABLE_PREFIX') === 'forced_', 'Explicit deployment configuration must not be overwritten.');
    try {
        PrefixStore::configured($directory);
        throw new LogicException('A conflicting explicit prefix was accepted.');
    } catch (RuntimeException $error) {
        authCheck(str_contains($error->getMessage(), 'conflicts'), 'Explicit prefixes remain locked against saved configuration.');
    }
} finally {
    foreach (['prefix.json', 'setup.lock'] as $file) if (is_file($directory . '/var/database/' . $file)) unlink($directory . '/var/database/' . $file);
    if (is_dir($directory . '/var/database')) rmdir($directory . '/var/database');
    if (is_dir($directory . '/var')) rmdir($directory . '/var');
    unlink($directory . '/.env');
    rmdir($directory);
}
echo "Prefix suggestion, saved selection and explicit deployment locking passed.\n";
