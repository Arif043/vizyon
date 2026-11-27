<?php

declare(strict_types=1);

use App\Migrations\Version20261030090000;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\{RobotsInput, WebsiteSettings};
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-robots-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('APP_BASE_PATH=/site');
putenv('WEBSITE_ORIGIN=https://example.com');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$container->extend('website.pages')->setConcrete([]); // sitemap behaviour: tests/sitemap.php
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$factory = new ServerRequestFactory();
$public = fn (string $method = 'GET') => $app->handle($factory->createServerRequest($method, '/site/robots.txt'));
$path = '/api/v1/admin/settings/robots';

try {
    $response = $public();
    $default = (string) $response->getBody();
    authCheck($response->getStatusCode() === 200 && str_contains($default, 'Disallow: /site/admin'), 'Default policy respects deployment paths.');
    authCheck(!str_contains($default, 'Sitemap:'), 'Without website pages there is no sitemap to advertise.');
    authCheck($response->getHeaderLine('Content-Type') === 'text/plain; charset=utf-8', 'Return plain UTF-8 text, not HTML or JSON.');
    authCheck($response->getHeaderLine('Set-Cookie') === '' && $response->getHeaderLine('X-Content-Type-Options') === 'nosniff', 'Public text must be session-free and not executable.');
    authCheck($manager->getRepository(WebsiteSettings::class)->count([]) === 0, 'Public reads never create settings.');
    authCheck($public('HEAD')->getStatusCode() === 200, 'HEAD is supported.');
    [$status] = authRequest($app, 'GET', $path);
    authCheck($status === 401, 'Anonymous visitors cannot read editor settings.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', $path, ['content' => ''], $csrf);
    authCheck($status === 401, 'Anonymous writes are rejected.');
    $admin = ['username' => 'robots-admin', 'password' => 'robots-password-long', 'fullName' => 'Robots Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status, $body] = authRequest($app, 'GET', $path);
    authCheck($status === 200 && $body['data']['usingDefault'] && $body['data']['content'] === $default
        && $body['data']['sitemap'] === ['available' => false, 'reason' => 'empty', 'url' => null, 'count' => 0], 'Editor shows effective defaults and the sitemap status.');
    [$status] = authRequest($app, 'POST', $path, ['content' => '']);
    authCheck($status === 403, 'CSRF is required for mutations.');
    $content = "# Öffentlich\r\nUser-agent: *\r\nDisallow: /privat/";
    [$status, $body] = authRequest($app, 'POST', $path, ['content' => $content], $csrf);
    $saved = str_replace("\r\n", "\n", $content) . "\n";
    authCheck($status === 200 && $body['data']['content'] === $saved && !$body['data']['usingDefault'], 'Normalize and persist explicit crawler text.');
    $manager->clear();
    authCheck((string) $public()->getBody() === $saved, 'Saved text survives ORM reload and is immediately public.');
    foreach ([[], ['content' => []], ['content' => 42], ['content' => "a\0b"], ['content' => str_repeat('x', 65536)]] as $invalid) {
        [$status, $error] = authRequest($app, 'POST', $path, $invalid, $csrf);
        authCheck($status === 422 && isset($error['error']['fields']['content']), 'Invalid text has an actionable field error.');
        authCheck((string) $public()->getBody() === $saved, 'Failed validation preserves the current public file.');
    }
    try { RobotsInput::fromInput(['content' => "\xFF"]); throw new RuntimeException('Invalid UTF-8 accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 422, 'Binary input is rejected.'); }
    authCheck(strlen(RobotsInput::fromInput(['content' => str_repeat('x', 65534)])->content) === 65535, 'Stored content respects the byte limit including its newline.');
    try { RobotsInput::fromInput(['content' => str_repeat('x', 65535)]); throw new RuntimeException('Normalized overflow accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 422, 'Normalization cannot overflow a MariaDB TEXT column.'); }
    authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Unchanged title'], $csrf);
    authCheck((string) $public()->getBody() === $saved, 'Unrelated general updates preserve crawler text.');
    authRequest($app, 'POST', $path, ['content' => ''], $csrf);
    authCheck((string) $public()->getBody() === '', 'An explicitly empty policy does not silently restore defaults.');
    authRequest($app, 'POST', $path, ['content' => null], $csrf);
    authCheck((string) $public()->getBody() === $default, 'Null restores generated defaults.');
    foreach (['editor', 'moderator'] as $group) {
        $credentials = ['username' => 'robots-' . $group, 'password' => 'robots-password-long', 'fullName' => 'Robots User', 'group' => $group];
        authRequest($app, 'POST', '/api/v1/admin/users', $credentials, $csrf);
        [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $credentials, $csrf);
        $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
        foreach (['GET', 'POST'] as $method) {
            [$status] = authRequest($app, $method, $path, ['content' => ''], $csrf);
            authCheck($status === 403, 'Only administrators may access crawler settings.');
        }
        [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
        $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    }
    $schema = new Schema();
    $table = $schema->createTable('cms_website_settings');
    $table->addColumn('id', 'integer');
    $migration = new Version20261030090000($manager->getConnection(), new NullLogger());
    $migration->up($schema);
    authCheck($table->hasColumn('robots_txt') && !$table->getColumn('robots_txt')->getNotnull(), 'Migration preserves default policies with nullable text.');
    $migration->up($schema);
    $migration->down($schema);
    authCheck(!$table->hasColumn('robots_txt') && $table->hasColumn('id'), 'Migration is restartable and rollback is isolated.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "Robots defaults, HTTP/HEAD, persistence, validation, access, CSRF and migration checks passed.\n";
