<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

/** Popups, downloads, appointments and statistics accept user-bound bearer tokens with the owner's exact group rights. */
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-feature-tokens-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$session = new MemorySession(); $container->extend(SessionStore::class)->setConcrete($session);
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'tokens', 'general' => [], 'appointments' => ['enabled' => true],
    'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]]]));
$status = static fn (array $response): int => $response[0];
// Tokens only authenticate over HTTPS, so every request goes to an HTTPS origin.
$send = static function (string $method, string $path, array $data = [], array $headers = []) use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest($method, 'https://cms.test' . $path, ['REMOTE_ADDR' => '127.0.0.1'])
        ->withHeader('Content-Type', 'application/json')->withParsedBody($data);
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    $response = $app->handle($request);
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
};

[, $initial] = $send('GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $initial['data']['csrfToken']];
$admin = ['username' => 'features', 'password' => 'feature-token-password', 'fullName' => 'Feature Admin'];
$send('POST', '/api/v1/auth/setup', $admin, $csrf);
[, $login] = $send('POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
$send('POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
$token = static function (int $userId) use ($send, $csrf): array {
    [, $issued] = $send('POST', "/api/v1/admin/users/$userId/tokens", ['name' => 'Feature integration'], $csrf);
    return ['Authorization' => 'Bearer ' . $issued['data']['plainToken']];
};
$bearer = $token($login['data']['user']['id']);
[, $editor] = $send('POST', '/api/v1/admin/users', [...$admin, 'username' => 'editor', 'group' => 'editor'], $csrf);
$editorBearer = $token($editor['data']['id']);
$session->clear(); // Every following request carries only the token, never the administrator's cookie session.

$reads = ['/api/v1/admin/popups', '/api/v1/admin/funnels/settings', '/api/v1/admin/funnels/contacts', '/api/v1/admin/appointments',
    '/api/v1/admin/appointments/bookings?from=2026-01-01&to=2026-01-31', '/api/v1/admin/appointments/bookings/metrics?from=2026-01-01&to=2026-01-31',
    '/api/v1/admin/statistics?from=2026-01-01&to=2026-01-31'];
foreach ($reads as $path) {
    authCheck($status($send('GET', $path)) === 401, "$path needs a session or token.");
    $response = $send('GET', $path, [], $bearer);
    authCheck($response[0] === 200, "An administrator token reads $path. Got " . json_encode($response[1]));
}

$type = ['version' => 0, 'texts' => ['de-DE' => ['name' => 'Erstgespräch', 'description' => '']],
    'duration' => 45, 'leadMinutes' => 240, 'windowDays' => 60, 'location' => '', 'active' => true, 'position' => 0];
$saved = $send('POST', '/api/v1/admin/appointments/types', $type, $bearer);
authCheck($saved[0] === 200 && $saved[1]['data']['types'][0]['duration'] === 45, 'Token writes need no CSRF token. Got ' . json_encode($saved[1]));
$missing = str_repeat('a', 32);
$code = static fn (array $response): string => $response[1]['error']['code'] ?? '';
authCheck($code($send('POST', "/api/v1/admin/popups/$missing/delete", ['version' => 1, 'schemaHash' => 'x'], $bearer)) === 'campaign_not_found', 'Popup writes reach the campaign service.');
authCheck($code($send('POST', "/api/v1/admin/funnels/settings/$missing/delete", ['version' => 1], $bearer)) === 'funnel_not_found', 'Download writes reach the download service.');
authCheck($status($send('POST', '/api/v1/admin/appointments/types', $type, ['Authorization' => 'Bearer vzy_' . str_repeat('0', 32) . '.' . str_repeat('0', 64)])) === 401, 'Unknown tokens are rejected.');

foreach (['/api/v1/admin/popups', '/api/v1/admin/funnels/settings', '/api/v1/admin/statistics?from=2026-01-01&to=2026-01-31'] as $path) {
    authCheck($status($send('GET', $path, [], $editorBearer)) === 403, "An editor token may not read $path.");
}
authCheck($status($send('GET', '/api/v1/admin/appointments', [], $editorBearer)) === 200, 'An editor token manages appointments like the editor.');
echo "Feature bearer access checks passed.\n";
