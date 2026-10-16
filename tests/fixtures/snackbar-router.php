<?php

declare(strict_types=1);

// Isolated manual fixture: php -S 127.0.0.1:8897 tests/fixtures/snackbar-router.php
// Only these assets are served; never expose the repository as a document root.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$root = dirname(__DIR__, 2);
$files = ['/theme.css' => '/public/assets/css/theme.css', '/snackbar.css' => '/public/assets/css/snackbar.css',
    '/snackbar.js' => '/public/assets/js/dashboard/snackbar.js', '/fixture.js' => '/tests/fixtures/snackbar.js'];
if (isset($files[$path])) {
    header('Content-Type: ' . (str_ends_with($path, '.css') ? 'text/css' : 'text/javascript'));
    readfile($root . $files[$path]);
    return;
}
if ($path !== '/') { http_response_code(404); return; }
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="de">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Snackbar-Test</title><link rel="stylesheet" href="/theme.css"><link rel="stylesheet" href="/snackbar.css">
    <script type="module" src="/fixture.js"></script>
</head>
<body>
<main><h1 id="area-title" tabindex="-1">Snackbar-Test</h1>
    <p>Isolierte Testaktionen ohne Datenbankzugriff.</p>
    <button type="button" class="button button-primary" data-message="Beitrag veröffentlicht.">Veröffentlichen testen</button>
    <button type="button" class="button button-secondary" data-message="Beitrag zurückgezogen.">Zurückziehen testen</button>
    <button type="button" class="button button-secondary" id="open-dialog">Dialog öffnen</button>
    <button type="button" class="button button-secondary" id="logout-test">Abmeldung testen</button>
    <dialog id="test-dialog" aria-labelledby="test-dialog-title">
        <h2 id="test-dialog-title">Einstellungen</h2>
        <button type="button" class="button button-primary" data-message="SEO-Einstellungen gespeichert.">Speichern testen</button>
        <button type="button" class="button button-secondary" id="close-dialog">Dialog schließen</button>
    </dialog>
</main>
<?php require $root . '/templates/dashboard/snackbar.php'; ?>
</body>
</html>
