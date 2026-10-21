<?php

declare(strict_types=1);

use Vizyon\Shared\Persistence\{PrefixStore, TablePrefix};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-prefix-default-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_TABLE_PREFIX');
putenv('DATABASE_TABLE_PREFIX_DEFAULT');

try {
    authCheck(PrefixStore::configured($directory) === '', 'A fresh installation must not preselect a prefix.');
    putenv('DATABASE_TABLE_PREFIX=forced_'); putenv('DATABASE_TABLE_PREFIX_DEFAULT=suggested_');
    authCheck(PrefixStore::configured($directory) === '', 'Old environment variables must not preselect a prefix.');
    $store = new PrefixStore($directory . '/var/database');
    $store->write(new TablePrefix('chosen_'), 'ready');
    authCheck(PrefixStore::configured($directory) === 'chosen_', 'Only the saved UI selection determines the installation namespace.');
} finally {
    putenv('DATABASE_TABLE_PREFIX'); putenv('DATABASE_TABLE_PREFIX_DEFAULT');
    foreach (['prefix.json', 'setup.lock'] as $file) if (is_file($directory . '/var/database/' . $file)) unlink($directory . '/var/database/' . $file);
    if (is_dir($directory . '/var/database')) rmdir($directory . '/var/database');
    if (is_dir($directory . '/var')) rmdir($directory . '/var');
    rmdir($directory);
}
echo "UI-owned prefix selection, empty initial value and ignored legacy environment variables passed.\n";
