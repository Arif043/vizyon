<?php

declare(strict_types=1);

/** The local checkout preview shares the original installation's fixed storage paths. */
return static function (string $project): string {
    if (is_file($project . '/.env')) return $project . '/var';
    $file = dirname($project) . '/.env';
    $settings = is_file($file) ? @parse_ini_file($file, false, INI_SCANNER_RAW) : [];
    $database = trim($settings['DATABASE_WRITE_URL'] ?? '', "'");
    return $database !== '' && $database === getenv('DATABASE_WRITE_URL') ? dirname($project) . '/var' : $project . '/var';
};
