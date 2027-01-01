<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\Localization\Model\RoutingSnapshot;
use Vizyon\Feature\Localization\Service\{RoutingPublicationService, RoutingSnapshotStore, WebsiteRouterFactory};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\Http\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-routing-snapshot-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$pages = ['home' => ['path' => '/', 'template' => 'website/home'],
    'services' => ['paths' => ['de-DE' => '/leistungen', 'en-GB' => '/services'], 'template' => 'website/services', 'content' => 'must stay in database']];
$single = ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin'];
$multiple = [...$single, 'languages' => ['de-DE', 'en-GB']];
$store = new RoutingSnapshotStore($directory);
$publisher = new RoutingPublicationService($store, fn () => $pages);
$requestFactory = new ServerRequestFactory();
try {
    try { $store->read(); throw new RuntimeException('Missing routing file accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 503 && $error->errorCode === 'routing_unavailable', 'Missing files must fail explicitly without database fallback.'); }
    $publisher->rebuild(fn () => $single);
    $initial = file_get_contents($store->file());
    $payload = $store->read()->data();
    authCheck(!str_contains($initial, 'must stay in database') && !str_contains($initial, 'template') && !str_contains($initial, 'timezone'), 'Publish routing only, never content or display settings.');
    authCheck(!$payload['routing']['multilingual'] && $payload['routing']['languages'][0]['prefix'] === 'de', 'Publish prefix policy explicitly.');
    $commits = 0;
    $publisher->save($multiple, function () use ($store, $initial, &$commits): string {
        authCheck(file_get_contents($store->file()) === $initial, 'Previous generation must remain active until commit.');
        $commits++;
        return 'committed';
    });
    authCheck($commits === 1 && $store->read()->routing['multilingual'], 'Activate the complete generation after commit.');
    $factory = new WebsiteRouterFactory($store);
    authCheck($factory->create($pages)->url('services', 'en-GB') === '/en/services', 'Factory must use the published paths and locales.');
    $frontend = $factory->create($pages)->configuration();
    authCheck($frontend['routing']['multilingual'] && !str_contains(json_encode($frontend), 'template'), 'Frontend JavaScript must receive routing-only published settings without a database fetch.');
    $published = file_get_contents($store->file());
    try { $publisher->save($single, static fn () => throw new ApiException(409, 'test_rollback', 'Rollback test')); }
    catch (ApiException $error) { authCheck($error->status === 409, 'Preserve transaction failures.'); }
    authCheck(file_get_contents($store->file()) === $published && glob($directory . '/.routing-*') === [], 'Rollback must retain the old publication and remove staged files.');
    clearstatcache();
    $inode = fileinode($store->file());
    $publisher->save([...$multiple, 'timezone' => 'America/New_York', 'dateFormat' => 'iso'], static fn () => null);
    clearstatcache();
    authCheck(fileinode($store->file()) === $inode, 'Non-routing changes must not rewrite the snapshot.');
    $invalid = new RoutingPublicationService($store, fn () => ['invalid' => ['path' => '/admin']]);
    try { $invalid->save($multiple, static fn () => throw new RuntimeException('Commit must never run.')); throw new RuntimeException('Reserved path accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 503 && $error->errorCode === 'routing_publication_failed', 'Invalid routing must fail before a settings commit.'); }
    authCheck(file_get_contents($store->file()) === $published, 'Failed preparation must preserve routing.');

    // The real DI/request stack must route even when ORM initialization is forbidden.
    $app = authIsolateRuntime(ApplicationFactory::create(dirname(__DIR__)));
    $container = $app->getContainer();
    $container->extend('settings')->setConcrete([...$container->get('settings'), 'website_origin' => 'https://example.com']);
    $container->extend('website.pages')->setConcrete($pages);
    $container->extend(RoutingSnapshotStore::class)->setConcrete($store);
    $databaseCalls = 0;
    $container->extend(EntityManagerInterface::class)->setConcrete(function () use (&$databaseCalls) {
        $databaseCalls++;
        throw new RuntimeException('Routing must not initialize Doctrine.');
    });
    $prefix = $app->getBasePath();
    $resolved = $container->get(WebsiteService::class)->resolve('/de/leistungen');
    authCheck($resolved['pageKey'] === 'services' && $resolved['locale'] === 'de-DE' && $databaseCalls === 0,
        'Canonical route resolution must make zero ORM calls before content rendering.');
    foreach (['/leistungen' => '/de/leistungen', '/' => '/de/', '/en' => '/en/'] as $path => $target) {
        $response = $app->handle($requestFactory->createServerRequest('GET', $prefix . $path));
        authCheck($response->getStatusCode() === 301 && $response->getHeaderLine('Location') === $prefix . $target, 'HTTP redirects must not need the database.');
    }
    foreach (['/missing', '/en/leistungen', '/de/admin', '/%2e%2e/foo'] as $path) {
        $response = $app->handle($requestFactory->createServerRequest('GET', $prefix . $path));
        authCheck($response->getStatusCode() === 404, 'Unknown and invalid paths stay 404, even without a database.');
    }
    authCheck($databaseCalls > 0, 'Only unknown paths look for a funnel page; without a database they stay 404.');
    $databaseCalls = 0;
    $routes = $container->get(WebsiteService::class)->routes();
    authCheck(in_array(['pageKey' => 'services', 'locale' => 'en-GB', 'path' => '/en/services'], $routes, true) && $databaseCalls === 0,
        'Canonical language routes for the sitemap come from the snapshot without Doctrine (sitemap content: tests/sitemap.php).');
    unlink($store->file());
    $path = $prefix . '/leistungen?source=test&view=details';
    $response = $app->handle($requestFactory->createServerRequest('GET', $path));
    $html = (string) $response->getBody();
    authCheck($response->getStatusCode() === 503 && $response->getHeaderLine('Content-Type') === 'text/html; charset=utf-8'
        && $response->getHeaderLine('Cache-Control') === 'no-store' && $response->getHeaderLine('X-Robots-Tag') === 'noindex'
        && str_contains($html, 'Website vorübergehend nicht verfügbar') && str_contains($html, 'href="?source=test&amp;view=details"')
        && !str_contains($html, 'routing_unavailable'), 'A missing routing file must show a safe, retryable HTML 503.');
    $response = $app->handle($requestFactory->createServerRequest('HEAD', $path));
    authCheck($response->getStatusCode() === 503 && $response->getHeaderLine('Content-Type') === 'text/html; charset=utf-8'
        && (string) $response->getBody() === '', 'HEAD errors must keep the status and headers without a body.');
    foreach (['{broken', json_encode([...$payload, 'version' => 2]), json_encode([...$payload, 'content' => 'forbidden'])] as $broken) {
        file_put_contents($store->file(), $broken);
        try { $store->read(); throw new RuntimeException('Corrupt routing accepted.'); }
        catch (ApiException $error) { authCheck($error->errorCode === 'routing_unavailable', 'Reject corrupt, unsupported and non-routing files.'); }
        $response = $app->handle($requestFactory->createServerRequest('GET', $prefix . '/leistungen'));
        authCheck($response->getStatusCode() === 503 && str_contains((string) $response->getBody(), 'Erneut versuchen'),
            'Invalid snapshots must also return an HTML 503 without a database fallback.');
    }
    $publisher->rebuild(fn () => $multiple);
    try { $factory->create(['home' => ['path' => '/changed']]); throw new RuntimeException('Stale definitions accepted.'); }
    catch (ApiException $error) { authCheck($error->errorCode === 'routing_outdated', 'Config changes require explicit republishing.'); }
    (new RoutingPublicationService($store, fn () => ['home' => ['path' => '/changed']]))->rebuild(fn () => $multiple);
    $response = $app->handle($requestFactory->createServerRequest('GET', $prefix . '/leistungen'));
    authCheck($response->getStatusCode() === 503 && str_contains((string) $response->getBody(), 'Website vorübergehend nicht verfügbar'),
        'Stale snapshots must also return an HTML 503.');
    authCheck($databaseCalls === 0, 'Error handling must not fall back to Doctrine.');
    require __DIR__ . '/Feature/Localization/concurrent-snapshots.php';
} finally {
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    foreach (glob($directory . '/.routing-*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "Routing-only snapshots, atomic publication, rollback, zero-database HTTP routing and concurrent readers passed.\n";
