<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Statistics\Model\PageView;
use Vizyon\Feature\Statistics\Service\{StatisticsService, TrackingTokens};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-statistics-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$tokens = new TrackingTokens($directory . '/keys');
$container->extend(TrackingTokens::class)->setConcrete($tokens);
$container->extend('statistics.limiter')->setConcrete(new \Vizyon\Feature\Auth\Service\LoginRateLimiter($directory . '/limits', 120));
$manager = $container->get(EntityManagerInterface::class); (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$statistics = $container->get(StatisticsService::class);
$send = static function (string $method, string $url, mixed $body = null, array $headers = []) use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest($method, 'https://website.test' . $url, ['REMOTE_ADDR' => '203.0.113.44']);
    if ($body !== null) $request = $request->withParsedBody($body)->withHeader('Content-Type', 'application/json');
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true), $response];
};
try {
    [$status] = $send('GET', '/api/v1/admin/statistics'); authCheck($status === 401, 'Statistics reports require a CMS identity.');
    $empty = $statistics->report(null, null); authCheck($empty['summary']['pageViews'] === 0 && $empty['summary']['pagesPerVisit'] === 0, 'Empty statistics must not divide by zero.');
    $today = new DateTimeImmutable('today', new DateTimeZone('UTC')); $yesterday = $today->modify('-1 day');
    foreach ([[$yesterday, 'a', '/de/', 60000, 40], [$today, 'a', '/de/blog', 120000, 80], [$today, 'b', '/de/', 30000, 100]] as $index => [$date, $visit, $path, $active, $depth]) {
        $view = new PageView(sprintf('%032x', $index + 1), str_repeat($visit, 64), $path, $date);
        $view->measure($active, $depth, $date->modify('+10 minutes')); $view->measure(1, 1, $date->modify('+10 minutes'));
        $manager->persist($view);
    }
    $manager->flush();
    $report = $statistics->report($yesterday->format('Y-m-d'), $today->format('Y-m-d'));
    authCheck($report['summary'] === ['pageViews' => 3, 'visits' => 2, 'pagesPerVisit' => 1.5, 'averageVisitSeconds' => 105.0, 'averagePageSeconds' => 70.0, 'scrollDepth' => 73.3], 'All six metrics must use weighted totals, distinct range-wide visits and monotonic measurements.');
    authCheck(count($report['pages']) === 2 && count($report['daily']) === 2, 'Reports need per-path and daily aggregates.');
    authCheck(array_sum(array_column($report['daily'], 'visits')) === 3, 'Cross-midnight visits must not be counted twice in the summary.');
    $single = $statistics->report($today->format('Y-m-d'), $today->format('Y-m-d'));
    authCheck($single['summary']['pageViews'] === 2 && $single['summary']['visits'] === 2, 'Report ranges must include only selected UTC cohorts.');
    foreach ([['2026-02-30', '2026-03-01'], [$today->format('Y-m-d'), $yesterday->format('Y-m-d')], ['2020-01-01', '2022-01-01']] as [$from, $to]) {
        try { $statistics->report($from, $to); throw new RuntimeException('Invalid range was accepted.'); }
        catch (\Vizyon\Shared\Http\ApiException $error) { authCheck($error->status === 422, 'Invalid dates/ranges require actionable validation errors.'); }
    }
    $token = $tokens->issue('/de/leistungen');
    authCheck($tokens->path($token) === '/de/leistungen', 'Collection paths must come from a signed website response.');
    $expiredPayload = rtrim(strtr(base64_encode(json_encode(['path' => '/de/', 'expires' => time() - 1])), '+/', '-_'), '=');
    $expired = $expiredPayload . '.' . hash_hmac('sha256', $expiredPayload, file_get_contents($directory . '/keys/key'));
    try { $tokens->path($expired); throw new RuntimeException('Expired token accepted.'); }
    catch (\Vizyon\Shared\Http\ApiException $error) { authCheck($error->status === 403, 'Expired page contexts must not accept measurements.'); }
    $body = ['token' => $token, 'viewId' => str_repeat('c', 32), 'visitId' => str_repeat('d', 32), 'activeMs' => 0, 'scrollDepth' => 30];
    [$status, , $response] = $send('POST', '/api/v1/statistics/collect', $body, ['Origin' => 'https://website.test']);
    authCheck($status === 204 && !$response->hasHeader('Set-Cookie'), 'Collection must not create cookies or require a login.');
    $send('POST', '/api/v1/statistics/collect', [...$body, 'scrollDepth' => 70]);
    $send('POST', '/api/v1/statistics/collect', [...$body, 'scrollDepth' => 10]);
    authCheck($manager->getRepository(PageView::class)->count([]) === 4, 'Retrying a page view must never create extra page views.');
    [$status] = $send('POST', '/api/v1/statistics/collect', [...$body, 'visitId' => str_repeat('e', 32)]); authCheck($status === 409, 'A page identity cannot be reassigned to another visit.');
    foreach (['https://attacker.test', 'null'] as $origin) {
        [$status] = $send('POST', '/api/v1/statistics/collect', $body, ['Origin' => $origin]); authCheck($status === 403, 'Cross-origin pollution must be rejected.');
    }
    [$status] = $send('POST', '/api/v1/statistics/collect', [...$body, 'token' => $token . 'x']); authCheck($status === 403, 'Tampered tokens must be rejected.');
    foreach ([['scrollDepth' => 101], ['activeMs' => -1], ['username' => 'private']] as $change) {
        [$status] = $send('POST', '/api/v1/statistics/collect', [...$body, ...$change]); authCheck($status === 422, 'Invalid metrics or personal metadata must be rejected.');
    }
    $send('POST', '/api/v1/statistics/collect', [...$body, 'viewId' => str_repeat('f', 32)], ['DNT' => '1']);
    authCheck($manager->getRepository(PageView::class)->count([]) === 4, 'Privacy signals must suppress persistence.');
    foreach (['/admin', '/api/v1/dashboard', '/path?private=1', '//attacker.test'] as $path) {
        try { $tokens->issue($path); throw new RuntimeException('Unsafe path accepted.'); }
        catch (\Vizyon\Shared\Http\ApiException) {}
    }
    $user = new \Vizyon\Feature\Auth\Model\User('statistics', 'unused', \Vizyon\Feature\Auth\Model\UserGroup::Administrator); $manager->persist($user); $manager->flush();
    $container->get(SessionStore::class)->set('user_id', $user->getId()); $container->get(SessionStore::class)->set('last_activity', time());
    [$status, $json] = $send('GET', '/api/v1/admin/statistics');
    authCheck($status === 200 && $json['data']['summary']['pageViews'] === 4 && !str_contains(json_encode($json), 'visitKey'), 'Administrators see aggregates, never visitor keys.');
    [$status] = $send('GET', '/api/v1/admin/statistics?from[]=2026-01-01'); authCheck($status === 422, 'Array query parameters cannot bypass date validation.');
    $limited = false;
    for ($attempt = 0; $attempt < 125; $attempt++) {
        [$status] = $send('POST', '/api/v1/statistics/collect', $body);
        if ($status === 429) { $limited = true; break; }
    }
    authCheck($limited && $manager->getRepository(PageView::class)->count([]) === 4, 'Collection needs an isolated bounded abuse budget without duplicate page views.');
    echo "Statistics: six metrics, UTC ranges, cross-day visits, monotonic retries, auth, privacy, signatures and validation passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
