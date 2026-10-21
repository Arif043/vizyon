<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\{NativeSession, SessionStore};
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\General\Model\PresentationSettings;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('DATABASE_READ_URL=');
$directory = sys_get_temp_dir() . '/vizyon-example2-test-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('MEDIA_DIRECTORY=' . $directory . '/media');
$project = $directory . '/project';
foreach (['', '/config', '/templates', '/templates/website'] as $path) mkdir($project . $path, 0700);
foreach (['bootstrap.php', 'config/environment.php', 'config/cms.json', 'config/website.php', 'templates/website/page.php'] as $file) {
    copy(dirname(__DIR__) . '/example2/' . $file, $project . '/' . $file);
}
copy(dirname(__DIR__) . '/example2/.env.example', $project . '/.env');
symlink(dirname(__DIR__) . '/vendor', $project . '/vendor');
$app = authIsolateRuntime(require $project . '/bootstrap.php');
$container = $app->getContainer();
$settings = $container->get('settings');
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend(\Vizyon\Feature\Statistics\Service\TrackingTokens::class)->setConcrete(new \Vizyon\Feature\Statistics\Service\TrackingTokens($directory));
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
try {
    authCheck($settings['table_prefix'] === '', 'A prepared example must let the first administrator choose the prefix.');
    authCheck($settings['session_name'] === 'vizyon_example2_session', 'Ports must not share their session cookie.');
    authCheck($settings['auth_pepper_directory'] === getenv('AUTH_PEPPER_DIRECTORY')
        && $settings['media_directory'] === $directory . '/media', 'Explicit isolated runtime paths must override .env.');
    $general = new WebsiteSettings(); $general->title('Example2 test title');
    $general->setPresentation(PresentationSettings::fromInput(['language' => 'de-DE', 'languages' => ['de-DE'],
        'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h']));
    $manager->persist($general); $manager->flush();
    $container->get(GeneralService::class)->synchronizeRouting();
    $request = (new ServerRequestFactory())->createServerRequest('GET', '/', ['REMOTE_ADDR' => '127.0.0.1']);
    $response = $app->handle($request);
    authCheck($response->getStatusCode() === 200 && str_contains((string) $response->getBody(), 'Example2 test title'), 'The website must render CMS settings through the public integration.');
    authCheck($response->getHeaderLine('X-Robots-Tag') === '', 'The CMS must not add noindex to the operator website.');
    authCheck($response->getHeaderLine('Cache-Control') === 'public, max-age=300', 'The public website uses regular caching, not CMS no-store.');
    $response = $app->handle($request->withUri($request->getUri()->withPath('/api/v1/auth/session')));
    $registration = json_decode((string) $response->getBody(), true)['data']['registration'];
    authCheck($registration['setupAvailable'] && $registration['tablePrefix'] === '' && !$registration['tablePrefixLocked'], 'First-admin setup must offer an empty editable prefix.');
    $response = $app->handle($request->withUri($request->getUri()->withPath('/admin/register')));
    authCheck($response->getStatusCode() === 200 && str_contains((string) $response->getBody(), 'table-prefix-field'), 'Registration must render normally.');
    authCheck(str_contains((string) $response->getBody(), '<meta name="robots" content="noindex, nofollow">')
        && !$response->hasHeader('X-Robots-Tag'), 'CMS indexing restrictions belong to the HTML template, not a middleware header.');
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/', ['REMOTE_ADDR' => '203.0.113.10']));
    authCheck($response->getStatusCode() === 403, 'The local demo must not accidentally become a public deployment.');
    try { new NativeSession(['session_name' => 'invalid-cookie-name']); throw new LogicException('Invalid cookie name accepted.'); }
    catch (RuntimeException $error) { authCheck($error->getMessage() === 'Invalid session cookie name.', 'Validate session cookie configuration.'); }
} finally {
    $manager->getConnection()->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) {
        if ($item->isLink() || $item->isFile()) unlink($item->getPathname()); else rmdir($item->getPathname());
    }
    rmdir($directory);
}
echo "Example2 namespace, private paths, session isolation, CMS rendering, registration and local-only access passed.\n";
