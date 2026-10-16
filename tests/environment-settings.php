<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-settings-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$directory = realpath($directory);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('DATABASE_READ_URL=sqlite:///reader.sqlite');
foreach (['MEDIA_DIRECTORY', 'AUTH_PEPPER_DIRECTORY', 'COMMENT_LIMITS_DIRECTORY'] as $key) putenv($key . '=/unused-external-path');
try {
    $settings = \Vizyon\Core\ApplicationFactory::container($directory)->get('settings');
    authCheck($settings['database_url'] === 'sqlite:///:memory:' && $settings['database_read_url'] === 'sqlite:///reader.sqlite', 'Read and write URLs must be independently configured.');
    foreach (['media_directory' => 'media', 'auth_pepper_directory' => 'secrets', 'comment_limits_directory' => 'comment-limits'] as $key => $path) {
        authCheck($settings[$key] === $directory . '/var/' . $path, 'Storage directories must ignore environment overrides.');
    }
} finally { rmdir($directory); }
echo "Write/read environment names and fixed installation storage paths passed.\n";
