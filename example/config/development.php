<?php

declare(strict_types=1);

/** Loads literal local settings for PHP's development server, never executes shell code. */
return static function (string $projectDirectory, int $port): void {
    $file = $projectDirectory . '/.env';
    $shared = !is_file($file) && !getenv('DATABASE_URL');
    if ($shared) $file = dirname($projectDirectory) . '/.env';
    if (is_file($file)) {
        $values = @parse_ini_file($file, false, INI_SCANNER_RAW);
        if ($values === false) throw new RuntimeException('Die lokale .env konnte nicht gelesen werden.');
        foreach (['DATABASE_URL', 'DATABASE_READ_URL', 'MEDIA_DIRECTORY', 'WEBSITE_ORIGIN', 'AUTH_COOKIE_SECURE',
            'APP_DEBUG', 'APP_BASE_PATH', 'FFMPEG_BINARY', 'FFPROBE_BINARY'] as $key) {
            if (getenv($key) !== false || !isset($values[$key])) continue;
            $value = $values[$key];
            if (str_starts_with($value, "'") && str_ends_with($value, "'")) $value = substr($value, 1, -1);
            putenv($key . '=' . $value);
        }
        if ($shared && !getenv('MEDIA_DIRECTORY')) putenv('MEDIA_DIRECTORY=' . dirname($projectDirectory) . '/var/media');
    }
    if (!getenv('WEBSITE_ORIGIN')) putenv('WEBSITE_ORIGIN=http://localhost:' . $port);
    putenv('AUTH_COOKIE_SECURE=false');
};
