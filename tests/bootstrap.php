<?php

declare(strict_types=1);

use Vizyon\Feature\System\Controller\StatusController;
use Vizyon\Shared\Http\JsonResponder;
use Psr\Container\ContainerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;

/** Fails a smoke check independently of PHP's assertion configuration. */
function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$app = require dirname(__DIR__) . '/bootstrap.php';
$container = $app->getContainer();
$container->extend('website.pages')->setConcrete([]); // independent of the project's config/website.php
check($container instanceof ContainerInterface, 'The application must have a PSR-11 container.');
check($container->get(StatusController::class) instanceof StatusController, 'Controller resolution failed.');
check($container->get(JsonResponder::class) === $container->get(JsonResponder::class), 'Shared DI failed.');

$factory = new ServerRequestFactory();
$prefix = $app->getBasePath();
foreach (['/admin/login', '/admin/register'] as $path) {
    $response = $app->handle($factory->createServerRequest('GET', $prefix . $path));
    check($response->getStatusCode() === 200, 'Auth page must render without a configured database.');
    check(str_contains($response->getHeaderLine('Content-Type'), 'text/html'), 'Auth pages must return HTML.');
    $html = (string) $response->getBody();
    check(str_contains($html, 'data-auth-page'), 'Auth page must include its feature entrypoint.');
    check(str_contains($html, '<img src="' . $prefix . '/assets/images/vizyon-logo.svg"'), 'Login and registration must use the full SVG logo.');
    check(str_contains($html, 'type="image/svg+xml" sizes="any" href="' . $prefix . '/assets/images/vizyon-mark.svg"'), 'Auth pages must use the Vizyon SVG favicon.');
    check(str_contains($html, $prefix . '/assets/js/auth/bootstrap.js'), 'Assets must respect the base path.');
    check(!str_contains($html, 'style="'), 'Templates must not contain inline styles.');
    check(!str_contains($html, 'id="setup-field"'), 'Auth pages must not render a deployment-secret field.');
}
$home = $app->handle($factory->createServerRequest('GET', $prefix . '/admin'));
check($home->getStatusCode() === 200, 'CMS shell must render independently of database availability.');
$html = (string) $home->getBody();
check(str_contains($html, 'data-dashboard'), '/admin must serve the CMS homepage.');
check(str_contains($html, '<span class="cms-brand-caption">CMS</span>'), 'The dashboard logo must include its CMS caption.');
$version = trim(file_get_contents(dirname(__DIR__) . '/VERSION'));
check(str_contains($html, '<span class="cms-version">Version ' . $version . '</span>'), 'Dashboard must show the installed core version before any API request.');
check(str_contains($html, 'href="' . $prefix . '/admin/login"'), 'CMS links must point to admin routes.');
check(str_contains($html, 'aria-controls="create-user-dialog"'), 'User creation must remain inside the dashboard dialog.');
check(str_contains($html, $prefix . '/assets/js/dashboard/bootstrap.js'), 'CMS assets must respect the base path.');
check(!str_contains($html, 'style="'), 'CMS must use centralized styles.');
check(str_contains($html, 'class="cms-appbar"'), 'CMS navigation must use the app bar.');
foreach (['cms-sidebar', 'welcome-banner', 'foundation-card', 'cms-footer'] as $decoration) {
    check(!str_contains($html, $decoration), 'CMS must not render decoration: ' . $decoration);
}
    foreach (['general', 'content', 'popups', 'statistics', 'users'] as $area) {
    check(str_contains($html, 'data-panel="' . $area . '"'), 'Missing CMS area: ' . $area);
}
foreach (['/health'] as $path) {
    $response = $app->handle($factory->createServerRequest('GET', $prefix . $path));
    check($response->getStatusCode() === 200, 'Status route failed: ' . $path);
    check(str_starts_with($response->getHeaderLine('Content-Type'), 'application/json'), 'Missing JSON header.');
    $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    check($payload['data']['status'] === 'ok', 'Unexpected status payload.');
}

$missing = $app->handle($factory->createServerRequest('GET', $prefix . '/missing'));
check($missing->getStatusCode() === 404, 'Unknown routes must return 404.');
check(str_contains($missing->getHeaderLine('Content-Type'), 'text/html'), 'Public website errors must use HTML.');
check(str_contains((string) $missing->getBody(), 'Seite nicht gefunden'), 'Show the public 404 page.');

foreach (['/', '/admin/missing', '/api/missing', '/assets/missing', '/media/missing'] as $path) {
    $response = $app->handle($factory->createServerRequest('GET', $prefix . $path));
    check($response->getStatusCode() === 404, 'Unconfigured website and infrastructure paths must return 404.');
    check(!str_contains((string) $response->getBody(), 'data-dashboard'), 'Website paths must never render the CMS.');
    if ($path !== '/') {
        check(str_contains($response->getHeaderLine('Content-Type'), 'application/json'), 'Infrastructure errors must use JSON.');
        json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
foreach (['/login' => '/admin/login', '/register' => '/admin/register', '/admin/' => '/admin'] as $from => $to) {
    $response = $app->handle($factory->createServerRequest('GET', $prefix . $from));
    check($response->getStatusCode() === 301 && $response->getHeaderLine('Location') === $prefix . $to,
        'Legacy and slash aliases must redirect to canonical CMS paths.');
}

$wrongMethod = $app->handle($factory->createServerRequest('POST', $prefix . '/health'));
check($wrongMethod->getStatusCode() === 405, 'Unsupported methods must return 405.');

echo "Bootstrap smoke checks passed.\n";
