<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Preview\Model\PreviewDocument;
use Vizyon\Feature\Preview\Service\PreviewStore;
use Vizyon\Shared\View\PhpRenderer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Slim\Psr7\Factory\ServerRequestFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// Unsaved editor state is rendered as the real website page, privately, without touching saved content.
$directory = sys_get_temp_dir() . '/vizyon-preview-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$text = static fn (string $label, int $order) => ['type' => 'text', 'label' => $label, 'order' => $order];
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'preview', 'general' => [
    'contact' => ['type' => 'container', 'label' => 'Kontakt', 'order' => 0, 'elements' => ['phone' => $text('Telefon', 0)]],
], 'popups' => ['notice' => ['label' => 'Hinweis', 'order' => 0, 'elements' => ['headline' => $text('Überschrift', 0)]]], 'content' => [
    'home' => ['label' => 'Start', 'order' => 0, 'path' => '/', 'title' => $text('Titel', 0),
        'sections' => ['hero' => ['label' => 'Kopf', 'order' => 0, 'elements' => ['headline' => $text('Überschrift', 0),
            'image' => ['type' => 'image', 'label' => 'Bild', 'order' => 1]]]]],
    'journal' => ['label' => 'Journal', 'order' => 1, 'path' => '/journal', 'sections' => [], 'blog' => ['topic' => 'journal']],
]], JSON_THROW_ON_ERROR));
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/preview'],
    'journal' => ['path' => '/journal', 'template' => 'website/preview', 'postTemplate' => 'website/preview']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', __DIR__ . '/fixtures'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$html = static function (string $path) use ($app): array {
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
    return [$response->getStatusCode(), (string) $response->getBody(), $response];
};
$blob = 'blob:http://localhost/123e4567-e89b-42d3-a456-426614174000';
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'preview', 'password' => 'preview-password-123', 'fullName' => 'Preview Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'],
        'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $page] = authRequest($app, 'GET', '/api/v1/admin/content/home?locale=de-DE');
    $hash = $page['data']['schemaHash'];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/home/sections/hero?locale=de-DE', ['version' => 0, 'schemaHash' => $hash,
        'elements' => ['headline' => 'Live', 'image' => null]], $csrf);
    authCheck($status === 200, 'Fixture section must save.');
    [, $live] = $html('/');
    authCheck(str_contains($live, '<h1>Live</h1>') && str_contains($live, 'data-analytics') && !str_contains($live, 'vizyon-preview'), 'The public page shows saved content, tracking and no banner.');

    $section = ['kind' => 'section', 'key' => 'home', 'locale' => 'de-DE', 'section' => 'hero'];
    $draft = ['version' => 1, 'schemaHash' => $hash, 'elements' => ['headline' => 'Entwurf & mehr', 'image' => ['upload' => 'f0', 'alt' => 'Garten']]];
    [$status, $created] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => $section, 'payload' => $draft, 'uploads' => ['f0' => $blob]], $csrf);
    authCheck($status === 201 && preg_match('~\A/admin/preview/[a-f0-9]{32}\z~', $created['data']['url']), 'Creating a preview returns its private URL.');
    [$status, $body, $response] = $html($created['data']['url']);
    authCheck($status === 200 && str_contains($body, '<h1>Entwurf &amp; mehr</h1>') && str_contains($body, 'src="' . $blob . '" alt="Garten"'), 'Previews render unsaved text and pending files as website output.');
    authCheck(preg_match('~<body class="site">\s*<link rel="stylesheet" href="/assets/css/preview.css">\s*<aside class="vizyon-preview"~', $body) === 1, 'The banner follows the opening body tag.');
    authCheck(!str_contains($body, 'data-analytics') && $response->getHeaderLine('X-Robots-Tag') === 'noindex, nofollow' && $response->getHeaderLine('Cache-Control') === 'no-store', 'Previews are neither tracked, indexed nor cached.');
    authCheck(str_contains($html('/')[1], '<h1>Live</h1>'), 'Previewing never changes the public page.');
    [, $saved] = authRequest($app, 'GET', '/api/v1/admin/content/home?locale=de-DE');
    authCheck($saved['data']['sections'][0]['values']['headline'] === 'Live' && $saved['data']['values']['version'] === 1, 'Previewing never writes the draft.');

    foreach ([['uploads' => ['f0' => 'javascript:alert(1)']], ['uploads' => []], ['payload' => [...$draft, 'elements' => ['headline' => 'x', 'image' => ['mediaId' => str_repeat('a', 32), 'alt' => 'x']]]],
        ['target' => [...$section, 'kind' => 'unknown']], ['payload' => [...$draft, 'elements' => ['unknown' => 'x']]]] as $override) {
        [$status] = authRequest($app, 'POST', '/api/v1/admin/preview', [...['target' => $section, 'payload' => $draft, 'uploads' => ['f0' => $blob]], ...$override], $csrf);
        authCheck($status === 422, 'Unsafe URLs, foreign media, unknown kinds and fields are rejected like a save: ' . json_encode($override));
    }
    [$status] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => $section, 'payload' => [...$draft, 'schemaHash' => 'old']], $csrf);
    authCheck($status === 409, 'Stale configuration is reported before previewing.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => $section, 'payload' => $draft]);
    authCheck($status === 403, 'Creating previews requires the CSRF token.');

    [, $created] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => ['kind' => 'page', 'key' => 'home', 'locale' => 'de-DE'],
        'payload' => ['title' => 'Neuer Seitentitel', 'seo' => [], 'version' => 1, 'schemaHash' => $hash]], $csrf);
    $body = $html($created['data']['url'])[1];
    authCheck(str_contains($body, '<title>Neuer Seitentitel') && str_contains($body, '<h1>Live</h1>'), 'Metadata previews keep the saved sections.');

    [, $general] = authRequest($app, 'GET', '/api/v1/admin/general/content?locale=de-DE');
    $contact = $general['data']['elements']['contact'];
    [, $created] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => ['kind' => 'general', 'locale' => 'de-DE'],
        'payload' => ['version' => 0, 'schemaHash' => $hash, 'elements' => ['contact' => [...$contact, 'elements' => ['phone' => '030 1234']]]]], $csrf);
    authCheck(str_contains($html($created['data']['url'])[1], '<p data-phone>030 1234</p>'), 'General content previews render on the homepage.');

    [, $created] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => ['kind' => 'popup', 'locale' => 'de-DE'], 'payload' => ['version' => 0,
        'schemaHash' => $hash, 'template' => 'notice', 'name' => 'Sommer', 'pageKeys' => [], 'startsAt' => null, 'endsAt' => null,
        'priority' => 0, 'delay' => 30, 'elements' => ['headline' => 'Sommerpause']]], $csrf);
    $body = html_entity_decode($html($created['data']['url'])[1]);
    authCheck(str_contains($body, '"label":"Hinweis"') && str_contains($body, '"headline":"Sommerpause"') && str_contains($body, '"delay":0'), 'Popup previews open immediately on their target page.');

    [, $created] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => ['kind' => 'post', 'key' => 'journal', 'locale' => 'de-DE'],
        'payload' => ['version' => 0, 'schemaHash' => $hash, 'elements' => [], 'body' => 'Erster Gartentag']], $csrf);
    $body = $html($created['data']['url'])[1];
    authCheck(str_contains($body, 'data-post="erster-gartentag"') && str_contains($body, 'Erster Gartentag'), 'New posts are previewed on their future URL.');
    [, $posts] = authRequest($app, 'GET', '/api/v1/admin/content/journal/blog?locale=de-DE');
    authCheck(($posts['data']['total'] ?? count($posts['data']['posts'] ?? [])) === 0, 'Post previews never create posts.');

    authRequest($app, 'POST', '/api/v1/auth/logout', [], $csrf);
    [$status, $body] = $html($created['data']['url']);
    authCheck($status === 401 && str_contains($body, 'Vorschau nicht verfügbar') && !str_contains($body, 'Erster Gartentag'), 'Previews are only visible within the signed-in session.');
    [$status] = $html('/admin/preview/' . str_repeat('0', 32));
    authCheck($status === 401, 'Unknown tokens reveal nothing.');

    $now = 1000; $store = new PreviewStore(new MemorySession(), function () use (&$now): int { return $now; });
    $tokens = []; foreach (range(1, 11) as $number) $tokens[] = $store->put(7, new PreviewDocument('home', 'de-DE', content: ['title' => (string) $number]));
    authCheck($store->get(7, $tokens[0]) === null && $store->get(7, $tokens[10])?->content['title'] === '11', 'Only the ten newest previews are kept.');
    authCheck($store->get(8, $tokens[10]) === null, 'Previews belong to the user who created them.');
    $now += 3601;
    authCheck($store->get(7, $tokens[10]) === null, 'Previews expire after an hour.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    @rmdir($directory);
}
echo "Previews: unsaved sections, metadata, general content, popups and posts render privately without saving, tracking or indexing.\n";
