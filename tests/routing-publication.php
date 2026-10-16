<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Localization\Model\RoutingSnapshot;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-routing-publication-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$store = new class($directory) extends RoutingSnapshotStore {
    public bool $failPreparation = false;
    public bool $failActivation = false;
    public function prepare(RoutingSnapshot $snapshot): ?string
    {
        if ($this->failPreparation) throw new RuntimeException('Simulated unwritable staging directory.');
        return parent::prepare($snapshot);
    }
    public function activate(?string $temporary): void
    {
        if ($this->failActivation && $temporary !== null) throw new RuntimeException('Simulated rename failure.');
        parent::activate($temporary);
    }
};
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(RoutingSnapshotStore::class)->setConcrete($store);
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/']]);
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$path = '/api/v1/admin/general/presentation';
try {
    [$status] = authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($status === 401 && !file_exists($store->file()), 'Anonymous dashboard requests must not initialize routing.');
    authRequest($app, 'GET', '/api/v1/general');
    authCheck(!file_exists($store->file()), 'Public settings reads must not initialize routing.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'routing', 'password' => 'routing-publication-password', 'fullName' => 'Routing Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    $single = ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h'];
    $multiple = [...$single, 'languages' => ['de-DE', 'en-GB']];
    $settings = new WebsiteSettings();
    $settings->setPresentation(Vizyon\Feature\General\Model\PresentationSettings::fromInput($single));
    $manager->persist($settings);
    $manager->flush();
    [$status] = authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($status === 200 && $store->read()->presentation['languages'] === ['de-DE'], 'CMS entry must initialize existing settings without a save or CLI command.');
    $inode = fileinode($store->file());
    [$status] = authRequest($app, 'GET', '/api/v1/dashboard');
    clearstatcache(true, $store->file());
    authCheck($status === 200 && fileinode($store->file()) === $inode, 'Unchanged CMS visits must not replace the routing file.');
    $container->extend('website.pages')->setConcrete(['home' => ['path' => '/'], 'services' => ['path' => '/services']]);
    [$status] = authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($status === 200 && $store->read()->pages['services']['path'] === '/services', 'CMS entry must detect newly configured page paths.');
    $container->extend('website.pages')->setConcrete(['home' => ['path' => '/']]);
    authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck(!isset($store->read()->pages['services']), 'Removed config paths must disappear automatically.');
    file_put_contents($store->file(), '{corrupt');
    authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($store->read()->presentation['languages'] === ['de-DE'], 'CMS entry must repair corrupt snapshots.');
    unlink($store->file());
    authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($store->read()->presentation['languages'] === ['de-DE'], 'CMS entry must recreate a missing snapshot.');
    $valid = file_get_contents($store->file());
    $container->extend('website.pages')->setConcrete(['home' => ['path' => '/admin']]);
    [$status] = authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($status === 503 && file_get_contents($store->file()) === $valid, 'Invalid config must preserve last valid routing and expose a retryable error.');
    $container->extend('website.pages')->setConcrete(['home' => ['path' => '/']]);
    [$status] = authRequest($app, 'POST', $path, $single, $csrf);
    authCheck($status === 200 && $store->read()->presentation['languages'] === ['de-DE'], 'CMS save must initialize routing automatically.');
    $original = file_get_contents($store->file());
    $store->failPreparation = true;
    [$status, $error] = authRequest($app, 'POST', $path, $multiple, $csrf);
    authCheck($status === 503 && $error['error']['code'] === 'routing_publication_failed', 'Filesystem preparation errors must be visible and retryable.');
    authCheck($manager->find(WebsiteSettings::class, 1)->presentation()['languages'] === ['de-DE']
        && file_get_contents($store->file()) === $original, 'Staging failure must change neither database nor live routes.');
    $store->failPreparation = false;
    $store->failActivation = true;
    [$status, $error] = authRequest($app, 'POST', $path, $multiple, $csrf);
    authCheck($status === 503 && str_contains($error['error']['message'], 'wurden gespeichert'), 'After-commit errors must explain the saved database state.');
    authCheck($manager->find(WebsiteSettings::class, 1)->presentation()['languages'] === ['de-DE', 'en-GB']
        && file_get_contents($store->file()) === $original, 'Failed activation must retain last complete routing while acknowledging the database commit.');
    authCheck(glob($directory . '/.routing-*') === [], 'Activation failures must remove staging files.');
    $store->failActivation = false;
    [$status] = authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($status === 200 && $store->read()->routing['multilingual'], 'CMS entry must repair a committed but unpublished language change.');
    [$status] = authRequest($app, 'POST', $path, $multiple, $csrf);
    authCheck($status === 200 && $store->read()->routing['multilingual'], 'Retry must publish already saved settings without losing them.');
    $published = file_get_contents($store->file());
    authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Database content'], $csrf);
    authRequest($app, 'POST', '/api/v1/admin/general/seo', ['description' => 'Stored only in database'], $csrf);
    authRequest($app, 'POST', '/api/v1/admin/general/social-profiles', ['profiles' => [['label' => 'Example', 'url' => 'https://example.com']]], $csrf);
    authCheck(file_get_contents($store->file()) === $published, 'Title, SEO and social content must neither enter nor rewrite routing.');
    [$status] = authRequest($app, 'POST', $path, [...$multiple, 'languages' => ['de-DE', 'de-DE']], $csrf);
    authCheck($status === 422 && file_get_contents($store->file()) === $published, 'Validation failures must preserve routing.');
    $store->failPreparation = true;
    [$status, $error] = authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($status === 503 && $error['error']['code'] === 'routing_publication_failed', 'CMS synchronization errors must reach the dashboard retry state.');
    [$status] = authRequest($app, 'POST', $path, $single);
    authCheck($status === 403, 'CSRF must reject requests before filesystem work.');
    $editor = ['username' => 'routing-editor', 'password' => 'routing-publication-password', 'fullName' => 'Routing Editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    [$status] = authRequest($app, 'POST', $path, $single, ['X-CSRF-Token' => $login['data']['csrfToken']]);
    authCheck($status === 403 && file_get_contents($store->file()) === $published, 'Non-admins cannot publish routing.');
    $store->failPreparation = false;
    [$status] = authRequest($app, 'GET', '/api/v1/dashboard');
    authCheck($status === 200 && file_get_contents($store->file()) === $published, 'Editors may synchronize derived routing without changing settings.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    foreach (glob($directory . '/.routing-*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "CMS snapshot publication, filesystem failures, commit ordering, retry, content separation and access checks passed.\n";
