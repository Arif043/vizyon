<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$load = require dirname(__DIR__) . '/example/config/development.php';
$storage = require dirname(__DIR__) . '/example/config/storage.php';
$keys = ['DATABASE_WRITE_URL', 'DATABASE_READ_URL', 'MEDIA_DIRECTORY', 'AUTH_PEPPER_DIRECTORY', 'WEBSITE_ORIGIN', 'AUTH_COOKIE_SECURE', 'APP_DEBUG', 'APP_BASE_PATH'];
$previous = [];
foreach ($keys as $key) { $previous[$key] = getenv($key); putenv($key); }
$directory = sys_get_temp_dir() . '/vizyon-example-env-' . bin2hex(random_bytes(8));
mkdir($directory . '/example', 0700, true);
try {
    file_put_contents($directory . '/.env', "DATABASE_WRITE_URL='sqlite:///:memory:'\nDATABASE_READ_URL='sqlite:///reader.sqlite'\nAUTH_COOKIE_SECURE=true\nAPP_DEBUG=false\n");
    $load($directory . '/example', 8891);
    authCheck(getenv('DATABASE_WRITE_URL') === 'sqlite:///:memory:', 'Direct PHP startup must load the checkout connection.');
    authCheck(getenv('DATABASE_READ_URL') === 'sqlite:///reader.sqlite', 'Development startup must load the CMS read connection.');
    authCheck($storage($directory . '/example') === $directory . '/var', 'Shared database uses fixed checkout media and pepper storage.');
    authCheck(!getenv('MEDIA_DIRECTORY') && !getenv('AUTH_PEPPER_DIRECTORY'), 'Directory environment variables are not generated.');
    authCheck(getenv('WEBSITE_ORIGIN') === 'http://localhost:8891', 'Origin uses the actual development port.');
    authCheck(getenv('AUTH_COOKIE_SECURE') === 'false', 'Local HTTP login must work without secure-only cookies.');
    foreach ($keys as $key) putenv($key);
    putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
    $load($directory . '/example', 8894);
    authCheck($storage($directory . '/example') === $directory . '/var', 'An already-started server sharing the checkout DB must share its pepper too.');
    foreach ($keys as $key) putenv($key);
    file_put_contents($directory . '/example/.env', "DATABASE_WRITE_URL='sqlite:///own.sqlite'\nAPP_DEBUG=true\n");
    putenv('APP_DEBUG=false');
    $load($directory . '/example', 8892);
    authCheck(getenv('DATABASE_WRITE_URL') === 'sqlite:///own.sqlite', 'Project-local configuration takes priority over checkout defaults.');
    authCheck(getenv('APP_DEBUG') === 'false', 'Explicit environment settings must not be overwritten.');
    authCheck(!getenv('MEDIA_DIRECTORY'), 'Independent project must retain its own default media storage.');
    authCheck(!getenv('AUTH_PEPPER_DIRECTORY'), 'An independent installation uses its own pepper.');
    foreach ($keys as $key) putenv($key);
    unlink($directory . '/example/.env');
    putenv('DATABASE_WRITE_URL=sqlite:///explicit.sqlite');
    $load($directory . '/example', 8893);
    authCheck(getenv('DATABASE_WRITE_URL') === 'sqlite:///explicit.sqlite' && getenv('APP_DEBUG') === false,
        'An explicit database must not silently import checkout settings.');
} finally {
    foreach ($previous as $key => $value) putenv($value === false ? $key : $key . '=' . $value);
    foreach ([$directory . '/example/.env', $directory . '/.env'] as $file) if (is_file($file)) unlink($file);
    rmdir($directory . '/example');
    rmdir($directory);
}
echo "Example development environment loading, precedence, media paths and HTTP defaults passed.\n";
