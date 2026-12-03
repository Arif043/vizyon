<?php

declare(strict_types=1);

use App\Migrations\Version20261203090000;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Localization\Model\WebsitePath;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-llms-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('APP_BASE_PATH=/site');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$request = new ServerRequestFactory();
$public = fn (string $method = 'GET') => $app->handle($request->createServerRequest($method, '/site/llms.txt'));
$path = '/api/v1/admin/settings/llms';

try {
    authCheck(WebsitePath::reserved('/llms.txt'), 'The site-wide file must not collide with a configured page.');
    authCheck($public()->getStatusCode() === 404, 'Unconfigured websites do not publish a file.');
    authCheck($manager->getRepository(WebsiteSettings::class)->count([]) === 0, 'Public reads never create settings.');
    [$status] = authRequest($app, 'GET', $path);
    authCheck($status === 401, 'Editor settings require a login.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'llms-admin', 'password' => 'llms-password-long', 'fullName' => 'LLMS Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status, $editor] = authRequest($app, 'GET', $path);
    authCheck($status === 200 && $editor['data'] === ['content' => '', 'published' => false, 'url' => '/site/llms.txt'], 'The editor gets the empty state and the mounted URL.');
    [$status] = authRequest($app, 'POST', $path, ['content' => '# Public']);
    authCheck($status === 403, 'Cookie-authenticated settings writes need CSRF.');
    $input = "# Gärtnerei\r\n\r\n> Infos zur Website\r\n\r\n## Seiten\r\n\r\n- [Startseite](/site/)";
    [$status, $editor] = authRequest($app, 'POST', $path, ['content' => $input], $csrf);
    $saved = str_replace("\r\n", "\n", $input) . "\n";
    authCheck($status === 200 && $editor['data']['published'] && $editor['data']['content'] === $saved, 'Save publishes normalized UTF-8 Markdown.');
    $manager->clear();
    $response = $public();
    authCheck($response->getStatusCode() === 200 && (string) $response->getBody() === $saved, 'The saved document is available after ORM reload.');
    authCheck($response->getHeaderLine('Content-Type') === 'text/plain; charset=utf-8'
        && $response->getHeaderLine('X-Content-Type-Options') === 'nosniff'
        && !$response->hasHeader('Set-Cookie'), 'The public response is plain text and sessionless.');
    authCheck($public('HEAD')->getStatusCode() === 200, 'HEAD is supported.');
    foreach ([[], ['content' => 'No heading'], ['content' => ['# Wrong type']], ['content' => "# Title\n\0"], ['content' => '# ' . str_repeat('ä', 32768)]] as $invalid) {
        [$status, $body] = authRequest($app, 'POST', $path, $invalid, $csrf);
        authCheck($status === 422 && isset($body['error']['fields']['content']), 'Invalid text has an actionable field error.');
        authCheck((string) $public()->getBody() === $saved, 'A rejected edit preserves the public file.');
    }
    authRequest($app, 'POST', '/api/v1/admin/settings/robots', ['content' => 'User-agent: *'], $csrf);
    authCheck((string) $public()->getBody() === $saved, 'Other website settings preserve the file.');
    $editor = [...$admin, 'username' => 'llms-editor', 'group' => 'editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    foreach (['GET', 'POST'] as $method) {
        [$status] = authRequest($app, $method, $path, ['content' => ''], $csrf);
        authCheck($status === 403, 'Editorial roles cannot administer llms.txt.');
    }
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [, $editor] = authRequest($app, 'POST', $path, ['content' => " \n"], $csrf);
    authCheck(!$editor['data']['published'] && $public()->getStatusCode() === 404, 'Saving blank text withdraws the published document.');

    $migration = new Version20261203090000($manager->getConnection(), new NullLogger());
    $schema = new Schema();
    $table = $schema->createTable('cms_website_settings');
    $table->addColumn('robots_txt', 'text', ['notnull' => false]);
    $migration->up($schema);
    $migration->up($schema);
    authCheck($table->hasColumn('robots_txt') && !$table->getColumn('llms_txt')->getNotnull(), 'The migration is additive, repeatable and defaults to unpublished.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "llms.txt editor, public delivery, access, validation and migration passed.\n";
