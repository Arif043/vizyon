<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Localization\Service\{RoutingSnapshotStore, WebsiteRouter};
use Vizyon\Feature\Website\Controller\SitemapController;
use Vizyon\Feature\Website\Service\{SitemapService, WebsiteService};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\{Factory\ServerRequestFactory, Response};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// The sitemap follows the saved state automatically: pages, posts, noindex and lastmod.
$pages = ['home' => ['path' => '/', 'template' => 'website/page'], 'journal' => ['path' => '/journal', 'template' => 'website/page'],
    'contact' => ['path' => '/kontakt', 'template' => 'website/page']];
$policy = ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB']];
$website = new WebsiteService($pages, fn (array $definitions) => new WebsiteRouter($policy, $definitions), fn () => [], '/site');
$siteRobots = ''; $postReads = 0;
$posts = [...array_map(static fn (int $i) => ['slug' => "eintrag-$i", 'publishedAt' => null], range(0, 110)),
    ...array_map(static fn (int $n) => ['slug' => "beitrag-$n", 'publishedAt' => '2026-10-01T10:00:00+00:00', 'updatedAt' => "2026-11-0{$n}T10:00:00+00:00"], range(1, 9))]; // 120 posts
$sitemap = function (string $origin) use ($website, $posts, &$siteRobots, &$postReads): SitemapService { return new SitemapService($website, function () use (&$siteRobots): array { return ['seo' => ['robots' => $siteRobots]]; },
    fn (string $key, string $locale) => match ($key) {
        'home' => ['seo' => [], 'lastModified' => '2026-11-20T08:00:00+00:00'],
        'contact' => ['seo' => ['robots' => 'noindex, follow'], 'lastModified' => null],
        default => null,
    },
    function (string $key, string $locale, int $offset) use ($posts, &$postReads): array {
        if ($key !== 'journal' || $locale !== 'de-DE') return [];
        $postReads++; return array_slice($posts, $offset, 50);
    }, $origin, '/site'); };

authCheck($sitemap('')->url() === null && $sitemap('')->build()['reason'] === 'origin', 'Without WEBSITE_ORIGIN there is no sitemap.');
$siteRobots = 'noindex, nofollow';
authCheck($sitemap('https://example.com')->url() === null && $sitemap('https://example.com')->build() === ['available' => false, 'reason' => 'noindex', 'url' => null, 'urls' => []],
    'A site-wide noindex removes the sitemap.');
$siteRobots = 'index, follow';
$built = $sitemap('https://example.com')->build();
$locations = array_column($built['urls'], 'lastmod', 'loc');
authCheck($built['available'] && $built['url'] === 'https://example.com/site/sitemap.xml', 'The sitemap URL uses the trusted origin and base path.');
authCheck(array_key_exists('https://example.com/site/de/', $locations) && array_key_exists('https://example.com/site/en/journal', $locations), 'Every published language variant is listed.');
authCheck(!array_key_exists('https://example.com/site/de/kontakt', $locations), 'Pages with their own noindex are left out.');
authCheck($locations['https://example.com/site/de/'] === '2026-11-20T08:00:00+00:00', 'Pages carry lastmod from their last save.');
authCheck(count(array_filter(array_keys($locations), static fn ($url) => str_starts_with($url, 'https://example.com/site/de/journal/'))) === 120 && $postReads === 3,
    'All published posts are listed, read page by page.');
authCheck($locations['https://example.com/site/de/journal/beitrag-9'] === '2026-11-09T10:00:00+00:00', 'Posts carry lastmod from their last change, not from their publication.');

$response = (new SitemapController($sitemap('https://example.com')))->show((new ServerRequestFactory())->createServerRequest('GET', '/site/sitemap.xml'), new Response());
$xml = (string) $response->getBody();
authCheck(str_contains($xml, '<url><loc>https://example.com/site/de/</loc><lastmod>2026-11-20T08:00:00+00:00</lastmod></url>')
    && str_contains($xml, '<url><loc>https://example.com/site/de/journal/eintrag-0</loc></url>'), 'XML lists lastmod only where it is known.');
authCheck(simplexml_load_string($xml) !== false && $response->getHeaderLine('Content-Type') === 'application/xml; charset=utf-8', 'The sitemap is well-formed XML.');
$siteRobots = 'noindex';
try { (new SitemapController($sitemap('https://example.com')))->show((new ServerRequestFactory())->createServerRequest('GET', '/site/sitemap.xml'), new Response()); throw new RuntimeException('Blocked sitemap served.'); }
catch (HttpNotFoundException) {}

// robots.txt advertises the sitemap on delivery, without changing the editable text or duplicating a line.
$directory = sys_get_temp_dir() . '/vizyon-sitemap-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 's', 'general' => [], 'content' => [
    'home' => ['label' => 'Start', 'order' => 0, 'path' => '/', 'sections' => []]]]));
putenv('DATABASE_WRITE_URL=sqlite:///:memory:'); putenv('APP_BASE_PATH='); putenv('WEBSITE_ORIGIN=https://example.com');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/page']]);
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$get = fn (string $path) => (string) $app->handle((new ServerRequestFactory())->createServerRequest('GET', $path))->getBody();
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'sitemap', 'password' => 'sitemap-password-123', 'fullName' => 'Sitemap Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    authCheck(str_ends_with($get('/robots.txt'), "Disallow: /api\n\nSitemap: https://example.com/sitemap.xml\n"), 'robots.txt links the sitemap automatically.');
    [, $robots] = authRequest($app, 'GET', '/api/v1/admin/settings/robots');
    authCheck(!str_contains($robots['data']['content'], 'Sitemap:') && $robots['data']['sitemap'] === ['available' => true, 'reason' => '', 'url' => 'https://example.com/sitemap.xml', 'count' => 1],
        'The editable text stays clean; the editor sees the live sitemap status.');
    authCheck(str_contains($get('/sitemap.xml'), '<loc>https://example.com/</loc>'), 'The real stack serves the sitemap.');
    authRequest($app, 'POST', '/api/v1/admin/settings/robots', ['content' => "User-agent: *\nSitemap: https://cdn.example.com/map.xml\n"], $csrf);
    authCheck(substr_count(strtolower($get('/robots.txt')), 'sitemap:') === 1, 'An own Sitemap line is never duplicated.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) is_dir($file) ? null : unlink($file);
    @rmdir($directory);
}
echo "Sitemap: automatic pages, languages, posts, noindex, lastmod, XML, 404 states and robots.txt link passed.\n";
