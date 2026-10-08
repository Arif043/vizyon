<?php

declare(strict_types=1);

// Development router for PHP's built-in server, which does not read .htaccess.
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$file = realpath(__DIR__ . $path);
$isPublicFile = $file !== false && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR);

if ($isPublicFile && is_file($file) && !preg_match('~(?:^|/)\.~', $path)
    && pathinfo($file, PATHINFO_EXTENSION) !== 'php') {
    return false;
}

require __DIR__ . '/index.php';
