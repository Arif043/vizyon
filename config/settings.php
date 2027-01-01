<?php

declare(strict_types=1);

$projectDirectory ??= dirname(__DIR__);
$storageDirectory = is_file($projectDirectory . '/config/storage.php')
    ? (require $projectDirectory . '/config/storage.php')($projectDirectory) : $projectDirectory . '/var';

return [
    'project_directory' => $projectDirectory,
    'website_config' => $projectDirectory . '/config/website.php',
    'website_security_config' => $projectDirectory . '/config/security.php',
    'content_config' =>$projectDirectory . '/config/cms.json',
    'website_templates' => $projectDirectory . '/templates',
    'website_origin' => rtrim(getenv('WEBSITE_ORIGIN') ?: '', '/'),
    'routing_directory' => $projectDirectory . '/var/website',
    'auth_limits_directory' => $projectDirectory . '/var/auth-limits',
    'auth_pepper_directory' => $storageDirectory . '/secrets',
    'comment_limits_directory' => $projectDirectory . '/var/comment-limits',
    'appointment_limits_directory' => $projectDirectory . '/var/appointment-limits',
    'appointment_key_directory' => $storageDirectory . '/secrets',
    'download_directory' => $storageDirectory . '/downloads',
    'download_limits_directory' => $projectDirectory . '/var/download-limits',
    'assets_path' => $projectDirectory === dirname(__DIR__) ? '/assets' : '/assets/vizyon',
    // Error details only on a developer's machine; any other or no APP_ENV counts as production.
    'debug' => getenv('APP_ENV') === 'development',
    'base_path' => rtrim(getenv('APP_BASE_PATH') ?: '', '/'),
    'trusted_proxies' => getenv('TRUSTED_PROXIES') ?: '',
    'database_url' => getenv('DATABASE_WRITE_URL') ?: '',
    'database_read_url' => getenv('DATABASE_READ_URL') ?: '',
    'table_prefix' => \Vizyon\Shared\Persistence\PrefixStore::configured($projectDirectory),
    'cookie_secure' => filter_var(getenv('AUTH_COOKIE_SECURE') ?: 'true', FILTER_VALIDATE_BOOLEAN),
    'session_name' => getenv('AUTH_SESSION_NAME') ?: 'vizyon_session',
    'media_directory' => $storageDirectory . '/media',
    'ffmpeg_binary' => getenv('FFMPEG_BINARY') ?: (is_executable('/opt/homebrew/bin/ffmpeg') ? '/opt/homebrew/bin/ffmpeg' : '/usr/bin/ffmpeg'),
    'ffprobe_binary' => getenv('FFPROBE_BINARY') ?: (is_executable('/opt/homebrew/bin/ffprobe') ? '/opt/homebrew/bin/ffprobe' : '/usr/bin/ffprobe'),
    'stripe' => ['secret' => getenv('STRIPE_SECRET_KEY') ?: '', 'webhook' => getenv('STRIPE_WEBHOOK_SECRET') ?: ''],
    'reach' => [
        'token' => getenv('REACH_API_TOKEN') ?: '',
        'profile' => getenv('REACH_PROFILE_UUID') ?: '',
        'tags' => array_values(array_filter(array_map('trim', explode(',', getenv('REACH_TAG_UUIDS') ?: '')))),
    ],
    'mail' => [
        'host' => getenv('MAIL_SMTP_HOST') ?: '',
        'port' => (int) (getenv('MAIL_SMTP_PORT') ?: 587),
        'username' => getenv('MAIL_SMTP_USER') ?: '',
        'password' => getenv('MAIL_SMTP_PASSWORD') ?: '',
        'encryption' => getenv('MAIL_SMTP_ENCRYPTION') ?: 'starttls',
        'from' => getenv('MAIL_FROM') ?: '',
        'from_name' => getenv('MAIL_FROM_NAME') ?: '',
        'hourly_limit' => (int) (getenv('MAIL_HOURLY_LIMIT') ?: 0),
        'feedback_provider' => getenv('MAIL_FEEDBACK_PROVIDER') ?: 'mailjet',
        'feedback_token' => getenv('MAIL_FEEDBACK_TOKEN') ?: '',
    ],
];
