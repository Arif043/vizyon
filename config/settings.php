<?php

declare(strict_types=1);

return [
    'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'base_path' => rtrim(getenv('APP_BASE_PATH') ?: '', '/'),
    'database_url' => getenv('DATABASE_URL') ?: '',
    'cookie_secure' => filter_var(getenv('AUTH_COOKIE_SECURE') ?: 'true', FILTER_VALIDATE_BOOLEAN),
    'media_directory' => getenv('MEDIA_DIRECTORY') ?: dirname(__DIR__) . '/var/media',
    'ffmpeg_binary' => getenv('FFMPEG_BINARY') ?: (is_executable('/opt/homebrew/bin/ffmpeg') ? '/opt/homebrew/bin/ffmpeg' : '/usr/bin/ffmpeg'),
];
