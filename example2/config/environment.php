<?php

declare(strict_types=1);

/** Loads literal installation settings without embedding deployment values in PHP. */
return static function (string $project): void {
    $file = $project . '/.env';
    if (!is_file($file)) throw new RuntimeException('Bitte eine .env anhand von .env.example anlegen.');
    $text = @file_get_contents($file);
    $values = $text === false ? false : @parse_ini_string(preg_replace('/^\h*#.*$/m', '', $text), false, INI_SCANNER_RAW);
    if ($values === false) throw new RuntimeException('Die lokale Datenbank-Konfiguration konnte nicht gelesen werden.');
    foreach ($values as $key => $value) {
        if (!preg_match('/^[A-Z][A-Z0-9_]*$/D', (string) $key) || !is_string($value)) throw new RuntimeException('Ungültiger .env-Eintrag.');
        if (getenv($key) !== false) continue;
        if (str_starts_with($value, "'") && str_ends_with($value, "'")) $value = substr($value, 1, -1);
        if (in_array($key, ['AUTH_PEPPER_DIRECTORY', 'MEDIA_DIRECTORY'], true) && $value !== '' && !str_starts_with($value, '/')) {
            $value = $project . '/' . $value;
        }
        putenv($key . '=' . $value);
    }
    if (!getenv('DATABASE_URL')) throw new RuntimeException('Bitte DATABASE_URL in der .env konfigurieren.');
};
