<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-languages-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend('website.pages')->setConcrete(['services' => ['paths' => ['de-DE' => '/leistungen', 'en-GB' => '/services']]]);
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$path = '/api/v1/admin/general/presentation';
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'languages', 'password' => 'language-test-password', 'fullName' => 'Languages Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    $legacy = ['language' => 'de-DE', 'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h'];
    $settings = new WebsiteSettings();
    $settings->title('Existing website');
    $metadata = $manager->getClassMetadata(WebsiteSettings::class);
    $metadata->setFieldValue($settings, 'presentation', $legacy);
    $manager->persist($settings);
    $manager->flush();
    $manager->clear();
    [, $data] = authRequest($app, 'GET', '/api/v1/general');
    authCheck($data['data']['presentation']['languages'] === ['de-DE'] && !$data['data']['routing']['multilingual'], 'Legacy settings must normalize to one enabled language.');
    authCheck($metadata->getFieldValue($manager->find(WebsiteSettings::class, 1), 'presentation') === $legacy, 'Reading settings must not silently migrate stored JSON.');
    $multi = [...$legacy, 'languages' => ['de-DE', 'en-GB']];
    [$status, $data] = authRequest($app, 'POST', $path, $multi, $csrf);
    authCheck($status === 200 && $data['data']['routing']['multilingual'] && $data['data']['defaultTitle'] === 'Existing website', 'Multiple languages must persist without changing title.');
    $manager->clear();
    [, $data] = authRequest($app, 'GET', '/api/v1/general');
    authCheck($data['data']['presentation']['languages'] === ['de-DE', 'en-GB'], 'Locale lists must persist through ORM reloads.');
    $router = $container->get(WebsiteRouterFactory::class)->create(['services' => ['paths' => ['de-DE' => '/leistungen', 'en-GB' => '/services']]]);
    authCheck($router->url('services', 'en-GB') === '/en/services', 'DI router factory must use actual saved settings.');
    foreach ([['languages' => ['de-DE', 'de-DE']], ['language' => 'en-US'], ['languages' => []], ['languages' => null]] as $bad) {
        [$status] = authRequest($app, 'POST', $path, [...$multi, ...$bad], $csrf);
        authCheck($status === 422, 'Invalid language policies must fail validation.');
    }
    [$status, $data] = authRequest($app, 'POST', $path, [...$multi, 'language' => 'en-GB'], $csrf);
    authCheck($status === 200 && $data['data']['routing']['defaultLocale'] === 'en-GB', 'Default locale can be changed independently of prefixes.');
    [$status, $data] = authRequest($app, 'POST', $path, [...$legacy, 'languages' => ['de-DE']], $csrf);
    authCheck($status === 200 && !$data['data']['routing']['multilingual'], 'Removing a language must switch to prefix-free routing.');
    authRequest($app, 'POST', $path, $multi, $csrf);
    [$status, $data] = authRequest($app, 'POST', $path, $legacy, $csrf);
    authCheck($status === 422 && isset($data['error']['fields']['languages']), 'Legacy clients must not silently collapse multilingual websites.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "Website language API, legacy compatibility, ORM persistence and DI router checks passed.\n";
