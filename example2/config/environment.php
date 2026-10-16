<?php

declare(strict_types=1);

/** Reuses DB credentials only; namespaces, files and secrets belong to this installation. */
return static function (string $project): void {
    $local = is_file($project . '/.env');
    $file = $local ? $project . '/.env' : dirname($project) . '/.env';
    $values = is_file($file) ? @parse_ini_file($file, false, INI_SCANNER_RAW) : [];
    if ($values === false) throw new RuntimeException('Die lokale Datenbank-Konfiguration konnte nicht gelesen werden.');
    $normalize = static fn (string $value): string => str_starts_with($value, "'") && str_ends_with($value, "'") ? substr($value, 1, -1) : $value;
    foreach (['DATABASE_URL', 'DATABASE_READ_URL'] as $key) {
        if (getenv($key) === false && isset($values[$key])) putenv($key . '=' . $normalize($values[$key]));
    }
    if (!getenv('DATABASE_URL')) throw new RuntimeException('Bitte DATABASE_URL in example2/.env oder ../.env konfigurieren.');
    $own = $local ? $values : [];
    foreach (['DATABASE_TABLE_PREFIX' => 'example2_', 'AUTH_PEPPER_DIRECTORY' => $project . '/var/secrets',
        'MEDIA_DIRECTORY' => $project . '/var/media', 'APP_BASE_PATH' => '', 'APP_DEBUG' => 'false',
        'AUTH_COOKIE_SECURE' => 'false', 'AUTH_SESSION_NAME' => 'vizyon_example2_session',
        'WEBSITE_ORIGIN' => 'http://localhost:' . ($_SERVER['SERVER_PORT'] ?? 8890)] as $key => $default) {
        putenv($key . '=' . (isset($own[$key]) ? $normalize($own[$key]) : $default));
    }
};
