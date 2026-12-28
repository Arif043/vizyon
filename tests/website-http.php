<?php

declare(strict_types=1);

use Vizyon\Feature\General\Model\{PresentationSettings, WebsiteSettings};
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Feature\Localization\Service\{RoutingSnapshotStore, RoutingPublicationService};
use Vizyon\Shared\View\PhpRenderer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Slim\Psr7\Factory\ServerRequestFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$pages = ['home' => ['paths' => ['de-DE' => '/', 'en-GB' => '/'], 'template' => 'website/page'],
    'services' => ['paths' => ['de-DE' => '/leistungen', 'en-GB' => '/services'], 'template' => 'website/page']];
$factory = new ServerRequestFactory();
$originalBasePath = getenv('APP_BASE_PATH');
$directory = sys_get_temp_dir() . '/vizyon-website-http-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
foreach (['', '/site'] as $basePath) {
    putenv('APP_BASE_PATH=' . $basePath);
    $app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
    $container = $app->getContainer();
    $container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
    $container->extend('website.pages')->setConcrete($pages);
    $container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(__DIR__ . '/fixtures'));
    $manager = $container->get(EntityManagerInterface::class);
    (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
    $settings = new WebsiteSettings();
    $settings->title('Integration website');
    $response = $app->handle($factory->createServerRequest('POST', $basePath . '/unknown'));
    authCheck($response->getStatusCode() === 405 && str_contains($response->getHeaderLine('Allow'), 'GET')
        && str_contains((string) $response->getBody(), 'Anfrage nicht erlaubt'), 'Public method errors must keep their Allow header.');
    foreach ([false, true] as $multiple) {
        $settings->setPresentation(PresentationSettings::fromInput(['language' => 'de-DE',
            'languages' => $multiple ? ['de-DE', 'en-GB'] : ['de-DE'],
            'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h']));
        $manager->persist($settings);
        $manager->flush();
        $container->get(RoutingPublicationService::class)->rebuild(fn () => $settings->presentation());
        // Recreate the request-scoped resolver after changing the test policy.
        $failRendering = true;
        $container->extend(WebsiteService::class)->setConcrete(function () use ($container, $basePath, $pages, &$failRendering): WebsiteService {
            return new WebsiteService($pages,
                fn (array $definitions) => $container->get(Vizyon\Feature\Localization\Service\WebsiteRouterFactory::class)->create($definitions),
                function () use ($container, $basePath, &$failRendering): array {
                    if ($failRendering) throw new RuntimeException('Private server error details');
                    return $container->get(Vizyon\Feature\General\Service\GeneralService::class)->get()->toArray($basePath);
                }, $basePath);
        });
        $container->extend(Vizyon\Feature\Website\Controller\WebsiteController::class)->setConcrete(
            new Vizyon\Feature\Website\Controller\WebsiteController($container->get(WebsiteService::class),
                new Vizyon\Feature\Website\Service\WebsitePageView($container->get(WebsiteService::class), $container->get(PhpRenderer::class),
                    $container->get('settings')), $container->get('settings')));
        $canonical = $multiple ? '/de/leistungen' : '/leistungen';
        $response = $app->handle($factory->createServerRequest('GET', $basePath . $canonical));
        authCheck($response->getStatusCode() === 500 && $response->getHeaderLine('Content-Type') === 'text/html; charset=utf-8'
            && str_contains((string) $response->getBody(), 'Die Seite konnte nicht geladen werden')
            && !str_contains((string) $response->getBody(), 'Private server error details'), 'Public server errors must render safe HTML.');
        $failRendering = false;
        $response = $app->handle($factory->createServerRequest('GET', $basePath . $canonical));
        authCheck($response->getStatusCode() === 200, 'Canonical website pages must render.');
        $html = (string) $response->getBody();
        authCheck(str_contains($html, 'data-page="services"') && str_contains($html, 'lang="de-DE"'), 'Render page identity and selected locale.');
        authCheck(str_contains($html, 'Integration website'), 'Read persisted website defaults through Doctrine.');
        authCheck(str_contains($html, 'href="' . $basePath . ($multiple ? '/de/' : '/') . '"'), 'Website links must preserve deployment prefixes.');
        $alias = $multiple ? '/leistungen' : '/de/leistungen';
        $response = $app->handle($factory->createServerRequest('GET', $basePath . $alias . '?campaign=test'));
        authCheck($response->getStatusCode() === 301 && $response->getHeaderLine('Location') === $basePath . $canonical . '?campaign=test', 'Redirect aliases server-side and preserve query parameters.');
        $response = $app->handle($factory->createServerRequest('GET', $basePath . ($multiple ? '/' : '/de/')));
        authCheck($response->getStatusCode() === 301 && $response->getHeaderLine('Location') === $basePath . ($multiple ? '/de/' : '/'), 'Homepage redirects must follow the active language policy.');
        foreach (['/unknown', '/admin/unknown', '/api/unknown', '/assets/unknown', '/media/unknown', '/en/leistungen', '/de/admin', '/%2e%2e/foo'] as $path) {
            $response = $app->handle($factory->createServerRequest('GET', $basePath . $path));
            authCheck($response->getStatusCode() === 404, 'Unknown or infrastructure paths must remain 404: ' . $path);
        }
        $response = $app->handle($factory->createServerRequest('GET', $basePath . '/unknown'));
        $html = (string) $response->getBody();
        authCheck($response->getHeaderLine('Content-Type') === 'text/html; charset=utf-8'
            && str_contains($html, 'Seite nicht gefunden') && str_contains($html, 'href="' . $basePath . '/"')
            && str_contains($html, 'href="' . $basePath . '/assets/css/website-error.css"'), 'Public 404 HTML must use deployment paths.');
        $response = $app->handle($factory->createServerRequest('GET', $basePath . '/api/unknown', ['HTTP_ACCEPT' => 'text/html']));
        authCheck(str_contains($response->getHeaderLine('Content-Type'), 'application/json'), 'Unknown API endpoints must still return JSON.');
        $response = $app->handle($factory->createServerRequest('GET', $basePath . '/health'));
        authCheck($response->getStatusCode() === 200 && str_contains($response->getHeaderLine('Content-Type'), 'application/json'), 'Concrete API routes must win over website fallback.');
        $response = $app->handle($factory->createServerRequest('GET', $basePath . '/api/v1/general'));
        authCheck($response->getStatusCode() === 200 && str_contains($response->getHeaderLine('Content-Type'), 'application/json'), 'General API must remain public and prefix-free.');
    }
    $manager->getConnection()->close();
}
putenv($originalBasePath === false ? 'APP_BASE_PATH' : 'APP_BASE_PATH=' . $originalBasePath);
foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
rmdir($directory);
foreach (['auth/access', '../auth/access', 'website/../../auth/access'] as $template) {
    try { new WebsiteService(['home' => ['template' => $template]], fn () => null, fn () => [], ''); throw new RuntimeException('Unsafe frontend template accepted.'); }
    catch (InvalidArgumentException) {}
}
echo "Website HTTP rendering, Doctrine policy, redirects, base paths and namespace checks passed.\n";
