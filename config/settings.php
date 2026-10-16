<?php

declare(strict_types=1);

$projectDirectory ??= dirname(__DIR__);

return [
    'project_directory' => $projectDirectory,
    'website_config' => $projectDirectory . '/config/website.php',
    'content_config' => $projectDirectory . '/config/cms.json',
    'website_templates' => $projectDirectory . '/templates',
    'website_origin' => rtrim(getenv('WEBSITE_ORIGIN') ?: '', '/'),
    'routing_directory' => $projectDirectory . '/var/website',
    'auth_limits_directory' => $projectDirectory . '/var/auth-limits',
    'auth_pepper_directory' => getenv('AUTH_PEPPER_DIRECTORY') ?: $projectDirectory . '/var/secrets',
    'comment_limits_directory' => getenv('COMMENT_LIMITS_DIRECTORY') ?: $projectDirectory . '/var/comment-limits',
    'assets_path' => $projectDirectory === dirname(__DIR__) ? '/assets' : '/assets/vizyon',
    'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN),
    'base_path' => rtrim(getenv('APP_BASE_PATH') ?: '', '/'),
    'database_url' => getenv('DATABASE_URL') ?: '',
    'database_read_url' => getenv('DATABASE_READ_URL') ?: '',
    'table_prefix' => \Vizyon\Shared\Persistence\PrefixStore::configured($projectDirectory),
    'cookie_secure' => filter_var(getenv('AUTH_COOKIE_SECURE') ?: 'true', FILTER_VALIDATE_BOOLEAN),
    'session_name' => getenv('AUTH_SESSION_NAME') ?: 'vizyon_session',
    'media_directory' => getenv('MEDIA_DIRECTORY') ?: $projectDirectory . '/var/media',
    'ffmpeg_binary' => getenv('FFMPEG_BINARY') ?: (is_executable('/opt/homebrew/bin/ffmpeg') ? '/opt/homebrew/bin/ffmpeg' : '/usr/bin/ffmpeg'),
    'ffprobe_binary' => getenv('FFPROBE_BINARY') ?: (is_executable('/opt/homebrew/bin/ffprobe') ? '/opt/homebrew/bin/ffprobe' : '/usr/bin/ffprobe'),
];
