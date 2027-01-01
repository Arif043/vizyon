<?php

declare(strict_types=1);

namespace Vizyon\Testing;

/** Settings that keep a test app away from the database, secrets, network access and storage of an installation. */
final class TestSettings
{
    /** Moves every writable path into the directory and drops credentials taken from the environment. */
    public static function isolate(array $settings, string $directory): array
    {
        $paths = ['project_directory' => '', 'content_config' => '/cms.json', 'routing_directory' => '/routing',
            'auth_limits_directory' => '/limits', 'auth_pepper_directory' => '/pepper', 'comment_limits_directory' => '/comment-limits',
            'appointment_limits_directory' => '/appointment-limits', 'appointment_key_directory' => '/secrets',
            'download_directory' => '/files', 'download_limits_directory' => '/download-limits', 'media_directory' => '/media'];
        foreach ($paths as $setting => $path) $settings[$setting] = $directory . $path;
        return [...$settings, 'website_origin' => 'https://example.test', 'database_url' => 'sqlite:///:memory:',
            'database_read_url' => '', 'table_prefix' => '', 'reach' => ['token' => '', 'profile' => '', 'tags' => []],
            'stripe' => ['secret' => '', 'webhook' => ''],
            'mail' => ['host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'starttls',
                'from' => '', 'from_name' => '']];
    }
}
