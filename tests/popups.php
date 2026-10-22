<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Popup\Model\CampaignWindow;
use Vizyon\Feature\Popup\Service\PublishedPopups;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-popups-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'popups', 'general' => [], 'content' => [
    'home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []],
    'other' => ['label' => 'Other', 'order' => 1, 'path' => '/other', 'sections' => []],
], 'popups' => ['notice' => ['label' => 'Notice', 'order' => 0, 'elements' => [
    'headline' => ['type' => 'text', 'label' => 'Headline', 'order' => 0, 'required' => true],
    'box' => ['type' => 'container', 'label' => 'Box', 'order' => 1, 'elements' => []],
]]]];
file_put_contents($directory . '/cms.json', json_encode($config));
$url = '/api/v1/admin/popups'; $feed = $container->get(PublishedPopups::class);
try {
    [$status] = authRequest($app, 'GET', $url); authCheck($status === 401, 'Campaign management is authenticated.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'popup', 'password' => 'popup-test-password', 'fullName' => 'Popup Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $data] = authRequest($app, 'GET', $url); $context = $data['data']; $hash = $context['schemaHash'];
    $values = $context['templates']['notice']['defaults']; $values['headline'] = 'Public heading';
    $input = ['version' => 0, 'schemaHash' => $hash, 'template' => 'notice', 'name' => 'Internal campaign name', 'pageKeys' => ['home'],
        'startsAt' => null, 'endsAt' => null, 'priority' => 10, 'delay' => 0, 'elements' => $values];
    [$status] = authRequest($app, 'POST', $url, $input); authCheck($status === 403, 'CSRF is mandatory.');
    [$status, $data] = authRequest($app, 'POST', $url, [...$input, 'elements' => [...$values, 'headline' => null]], $csrf); authCheck($status === 422 && isset($data['error']['fields']['elements.headline']), 'Saving enforces required content.');
    [$status, $data] = authRequest($app, 'POST', $url, $input, $csrf); authCheck($status === 200, json_encode($data)); $campaign = $data['data']['campaign']; $id = $campaign['id'];
    $token = static function () use (&$campaign, $hash): array { return ['version' => $campaign['version'], 'schemaHash' => $hash]; };
    authCheck($campaign['status'] === 'active' && $feed->forPage('home', 'de-DE') !== null, 'Saving immediately activates the configured campaign.');
    [, $data] = authRequest($app, 'POST', "$url/$id", [...$input, ...$token()], $csrf); $campaign = $data['data']['campaign'];
    [, $data] = authRequest($app, 'POST', "$url/$id/publish", $token(), $csrf); $campaign = $data['data']['campaign'];
    $live = $feed->forPage('home', 'de-DE');
    authCheck($live !== null && (array) $live['elements'] === $values && !isset($live['name']) && !isset($live['version']), 'Only the approved snapshot is public.');
    authCheck($feed->forPage('home', 'en-GB') === null && $feed->forPage('other', 'de-DE') === null && $feed->forPage('unknown', 'de-DE') === null, 'Language and page targeting are isolated.');
    [, $data] = authRequest($app, 'POST', "$url/$id", [...$input, ...$token(), 'pageKeys' => ['other'], 'startsAt' => '2090-01-01T00:00:00Z', 'elements' => [...$values, 'headline' => 'Private edit']], $csrf); $campaign = $data['data']['campaign'];
    authCheck(!$campaign['hasUnpublishedChanges'] && $feed->forPage('home', 'de-DE') === null, 'Saving immediately applies the changed targeting and time window.');
    authCheck($feed->forPage('other', 'de-DE') === null && $campaign['status'] === 'scheduled', 'Future campaigns remain invisible until their scheduled start.');
    foreach (['publish', 'unpublish', 'delete'] as $action) {
        [$status] = authRequest($app, 'POST', "$url/$id/$action", $token()); authCheck($status === 403, 'Every lifecycle action requires CSRF.');
    }
    [$status] = authRequest($app, 'POST', "$url/$id/publish", ['version' => 1, 'schemaHash' => $hash], $csrf); authCheck($status === 409, 'Version conflicts do not publish.');
    foreach (['2026-02-30T10:00:00Z', '2026-01-01T10:00:00', '2026-01-01T99:00:00Z', '2026-01-01T10:00:00+25:00', '2026-01-01T10:00:00+02:99'] as $bad) {
        [$status] = authRequest($app, 'POST', "$url/$id", [...$input, ...$token(), 'startsAt' => $bad], $csrf); authCheck($status === 422, 'Invalid or timezone-free timestamps fail.');
    }
    [$status] = authRequest($app, 'POST', "$url/$id", [...$input, ...$token(), 'startsAt' => '2090-06-02T00:00:00Z', 'endsAt' => '2090-06-01T00:00:00Z'], $csrf); authCheck($status === 422, 'Reversed windows fail.');
    [, $data] = authRequest($app, 'POST', "$url/$id", [...$input, ...$token(), 'startsAt' => '2090-06-01T02:00:00+02:00', 'endsAt' => '2090-06-02T00:00:00Z'], $csrf); $campaign = $data['data']['campaign'];
    [, $data] = authRequest($app, 'POST', "$url/$id/publish", $token(), $csrf); $campaign = $data['data']['campaign'];
    authCheck($campaign['status'] === 'scheduled' && $campaign['startsAt'] === '2090-06-01T00:00:00+00:00', 'Offset input is normalized to UTC.');
    foreach (['2090-05-31T23:59:59Z' => false, '2090-06-01T00:00:00Z' => true, '2090-06-01T23:59:59Z' => true, '2090-06-02T00:00:00Z' => false] as $instant => $visible) {
        authCheck(($feed->forPage('home', 'de-DE', new DateTimeImmutable($instant)) !== null) === $visible, "Window boundary failed: $instant");
    }
    [, $empty] = authRequest($app, 'GET', '/api/v1/popups?pageKey=home&locale=de-DE'); authCheck($empty['data']['popup'] === null, 'Public HTTP delivery respects future schedules.');
    [, $data] = authRequest($app, 'POST', $url, [...$input, 'name' => 'Global fallback', 'priority' => 0, 'pageKeys' => []], $csrf); $fallback = $data['data']['campaign'];
    authRequest($app, 'POST', "$url/{$fallback['id']}/publish", ['version' => $fallback['version'], 'schemaHash' => $hash], $csrf);
    authCheck($feed->forPage('other', 'de-DE')['id'] === $fallback['id'] && $feed->forPage('home', 'de-DE', new DateTimeImmutable('2090-06-01T01:00:00Z'))['id'] === $id, 'Priority and global fallback select one campaign.');
    [, $data] = authRequest($app, 'POST', "$url/$id/unpublish", $token(), $csrf); $campaign = $data['data']['campaign'];
    authCheck($campaign['status'] === 'draft', 'Withdrawal also cancels scheduled delivery.');
    [, $other] = authRequest($app, 'GET', "$url/$id?locale=en-GB"); authCheck(isset($other['error']), 'Foreign locale cannot read drafts.');
    [$status] = authRequest($app, 'POST', "$url/$id/delete", $token(), $csrf); authCheck($status === 200, 'Explicit deletion succeeds.');
    [, $context] = authRequest($app, 'GET', $url); authCheck(count($context['data']['campaigns']) === 1, 'Deletion removes only the selected campaign.');
    $mod = [...$admin, 'username' => 'popup-mod', 'group' => 'moderator']; authRequest($app, 'POST', '/api/v1/admin/users', $mod, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $mod, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', $url, $input, $csrf); authCheck($status === 403, 'Moderators cannot write campaigns.');
    $config['popups'] = []; file_put_contents($directory . '/cms.json', json_encode($config));
    authCheck($feed->forPage('other', 'de-DE') === null, 'Removing a template stops public delivery without deleting saved drafts.');
    [$status] = authRequest($app, 'GET', $url); authCheck($status === 403, 'Moderators cannot read campaign drafts.');
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [, $overview] = authRequest($app, 'GET', $url); authCheck($overview['data']['campaigns'][0]['templateChanged'], 'Management explains delivery suppression after a template change.');
    authCheck(CampaignWindow::status(['startsAt' => null, 'endsAt' => '2090-01-01T00:00:00Z'], new DateTimeImmutable('2091-01-01')) === 'expired', 'Expired management status is computed without a cron job.');
    echo "Popup campaigns: auth/CSRF, drafts, nested defaults, UTC validation, schedule boundaries, priority, locales, targeting, withdrawal and deletion passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
