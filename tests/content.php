<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\{SchemaTool, SchemaValidator};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-content-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$file = $directory . '/cms.json';
putenv('DATABASE_URL=sqlite:///:memory:');
$app = require dirname(__DIR__) . '/bootstrap.php';
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($file));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
authCheck((new SchemaValidator($manager))->validateMapping() === [], 'All content entity mappings must be valid.');
$title = ['type' => 'text', 'label' => 'Seitentitel', 'order' => 0, 'validation' => ['maxLength' => 200]];
$config = ['schemaVersion' => 1, 'revision' => 'test-1', 'general' => [], 'content' => [
    'services' => ['label' => 'Leistungen', 'order' => 1, 'path' => '/leistungen', 'title' => $title,
        'seo' => ['type' => 'container', 'label' => 'SEO', 'order' => 1, 'elements' => ['description' => [...$title, 'label' => 'Beschreibung']]],
        'sections' => ['offer' => ['label' => 'Angebot', 'order' => 0, 'elements' => []]], 'posts' => ['enabled' => true]],
    'home' => ['label' => 'Startseite', 'order' => 0, 'path' => '/', 'sections' => []],
]];
$write = static function (mixed $data) use ($file): void { file_put_contents($file, json_encode($data, JSON_THROW_ON_ERROR)); };
try {
    [$status] = authRequest($app, 'GET', '/api/v1/admin/content');
    authCheck($status === 401, 'Anonymous clients must not read page drafts.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['email' => 'content@example.com', 'password' => 'content-password-123', 'fullName' => 'Content Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [, $empty] = authRequest($app, 'GET', '/api/v1/admin/content');
    authCheck(!$empty['data']['configured'] && $empty['data']['pages'] === [], 'Missing config must produce an actionable empty state.');
    $write($config);
    [$status] = authRequest($app, 'GET', '/api/v1/admin/content/services');
    authCheck($status === 422, 'An editing language must be chosen before editing.');
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'],
        'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $overview] = authRequest($app, 'GET', '/api/v1/admin/content');
    authCheck(array_column($overview['data']['pages'], 'key') === ['home', 'services'], 'Page ordering must follow config order.');
    [, $detail] = authRequest($app, 'GET', '/api/v1/admin/content/services?locale=de-DE');
    authCheck($detail['data']['values']['version'] === 0 && count($detail['data']['sections']) === 1 && $detail['data']['postsEnabled'], 'Details must expose real config and honest draft state.');
    authCheck($manager->getRepository(PageDraft::class)->count([]) === 0, 'Reads must not create drafts.');
    $sectionConfig = $config;
    $sectionConfig['content']['services']['sections']['offer']['elements'] = [
        'cards' => ['type' => 'container', 'label' => 'Leistungen', 'order' => 1, 'repeatable' => true, 'elements' => ['title' => $title]],
        'intro' => ['type' => 'text', 'label' => 'Einleitung', 'order' => 0],
    ];
    $write($sectionConfig);
    [, $sectionPage] = authRequest($app, 'GET', '/api/v1/admin/content/services?locale=de-DE');
    $elements = $sectionPage['data']['sections'][0]['elements'];
    authCheck(array_column($elements, 'key') === ['intro', 'cards'] && $elements[1]['elementCount'] === 1 && $elements[1]['repeatable'], 'Section navigation must expose ordered, typed element summaries.');
    $sectionConfig['content']['services']['sections']['offer']['elements']['intro']['order'] = 1;
    $write($sectionConfig);
    [$status] = authRequest($app, 'GET', '/api/v1/admin/content/services');
    authCheck($status === 503, 'Ambiguous direct element order must fail explicitly.');
    $write($config);
    $payload = ['title' => 'Leistungen DE', 'seo' => ['description' => 'Beschreibung DE'], 'version' => 0, 'schemaHash' => $detail['data']['schemaHash']];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/services?locale=de-DE', $payload);
    authCheck($status === 403, 'Writes require CSRF.');
    [$status, $invalid] = authRequest($app, 'POST', '/api/v1/admin/content/services?locale=de-DE', [...$payload, 'title' => '<script>'], $csrf);
    authCheck($status === 422 && isset($invalid['error']['fields']['title']), 'Text rules must return field-specific errors.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/services', [...$payload, 'schemaHash' => 'old'], $csrf);
    authCheck($status === 409, 'Config changes must prevent writes.');
    [$status, $saved] = authRequest($app, 'POST', '/api/v1/admin/content/services?locale=de-DE', $payload, $csrf);
    authCheck($status === 200 && $saved['data']['values']['title'] === 'Leistungen DE' && $saved['data']['values']['version'] === 1, 'Save metadata through Doctrine.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/services?locale=en-GB', [...$payload, 'title' => 'Services EN'], $csrf);
    authCheck($status === 200 && $manager->getRepository(PageDraft::class)->count([]) === 2, 'Languages must have independent drafts.');
    $manager->clear();
    [, $detail] = authRequest($app, 'GET', '/api/v1/admin/content/services?locale=de-DE');
    authCheck($detail['data']['values']['title'] === 'Leistungen DE', 'Reloaded Doctrine values must remain language-specific.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/home', [...$payload, 'seo' => []], $csrf);
    authCheck($status === 422, 'Config-disabled titles cannot be edited.');
    [$status] = authRequest($app, 'GET', '/api/v1/admin/content/missing');
    authCheck($status === 404, 'Unknown page keys must not expose other records.');
    [$status] = authRequest($app, 'GET', '/api/v1/admin/content/services?locale=fr-FR');
    authCheck($status === 422, 'Inactive locales must be rejected.');
    $write([...$config, 'schemaVersion' => 99]);
    [$status] = authRequest($app, 'GET', '/api/v1/admin/content');
    authCheck($status === 503, 'Invalid config must be an explicit retryable failure.');
    $write($config);
    $editor = ['email' => 'editor-content@example.com', 'password' => 'content-password-123', 'fullName' => 'Content Editor', 'group' => 'editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    [$status, $edited] = authRequest($app, 'POST', '/api/v1/admin/content/services?locale=de-DE', [...$payload, 'title' => 'Redaktioneller Titel', 'version' => 1], $csrf);
    authCheck($status === 200 && $edited['data']['values']['version'] === 2, 'Editors must be able to save metadata with current versions.');
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    $moderator = ['email' => 'moderator-content@example.com', 'password' => 'content-password-123', 'fullName' => 'Content Moderator', 'group' => 'moderator'];
    authRequest($app, 'POST', '/api/v1/admin/users', $moderator, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $moderator, $csrf);
    [$status, $overview] = authRequest($app, 'GET', '/api/v1/admin/content');
    authCheck($status === 200 && !$overview['data']['canEdit'], 'Moderators may view the page catalog read-only.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/services', [...$payload, 'version' => 1], ['X-CSRF-Token' => $login['data']['csrfToken']]);
    authCheck($status === 403, 'Read-only groups cannot mutate metadata.');
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, ['X-CSRF-Token' => $login['data']['csrfToken']]);
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/services?locale=de-DE', $payload, ['X-CSRF-Token' => $login['data']['csrfToken']]);
    authCheck($status === 409, 'A stale draft version must never overwrite newer metadata.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $entry) unlink($entry);
    rmdir($directory);
}
echo "Content config, sorting, localized draft persistence, validation, access and stale-write checks passed.\n";
