<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Localization\Service\WebsiteRouter;
use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService, WebsiteBlogRouter};
use Vizyon\Shared\View\PhpRenderer;
use Slim\Psr7\{Factory\ServerRequestFactory, Response};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-content-views-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$catalog = ['schemaVersion' => 1, 'revision' => 'views', 'general' => [], 'content' => [
    'journal' => ['label' => 'Journal', 'order' => 0, 'path' => '/journal', 'sections' => [], 'blog' => ['topic' => 'journal']],
]];
file_put_contents($directory . '/cms.json', json_encode($catalog));
$pages = ['home' => ['path' => '/', 'template' => 'website/content-accessors'],
    'journal' => ['path' => '/journal', 'template' => 'website/content-accessors', 'listPosts' => true]];
$reads = ['page' => 0, 'general' => 0, 'custom' => 0, 'post' => 0];
$page = ['sections' => ['hero' => ['headline' => '<Saved title>', 'image' => ['mediaId' => 'image', 'alt' => 'Garden']]],
    'media' => ['image' => ['id' => 'image', 'kind' => 'image', 'status' => 'ready', 'url' => '/site/media/image/file']]];
$post = ['title' => 'Post', 'slug' => 'post', 'elements' => ['author' => 'Blog author'], 'media' => []];
$policy = ['language' => 'de-DE', 'languages' => ['de-DE']];
$blog = new WebsiteBlogRouter(new ContentCatalog($directory . '/cms.json'), function () use (&$reads, $post): array {
    $reads['post']++; return $post;
});
$website = new WebsiteService($pages, fn (array $definitions) => new WebsiteRouter($policy, $definitions),
    function () use (&$reads): array { $reads['general']++; return [...(new WebsiteSettings())->toArray(),
        'presentation' => ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => 'Europe/Berlin', 'dateFormat' => 'day_month_year', 'timeFormat' => '24h']]; }, '/site', '',
    function () use (&$reads, &$page): array { $reads['page']++; return $page; }, $blog,
    function (string $key, string $locale) use (&$reads, $post): array { $reads['list'] = ($reads['list'] ?? 0) + 1; return [$post]; });
$controller = new WebsiteController($website, new WebsitePageView($website, new PhpRenderer(__DIR__ . '/fixtures'), ['base_path' => '/site'], null,
    function () use (&$reads): array {
        $reads['custom']++;
        return ['elements' => ['contact' => ['id' => 'contact', 'elements' => ['phone' => '123']]], 'media' => []];
    }), ['base_path' => '/site']);
$factory = new ServerRequestFactory();
try {
    $response = $controller->index($factory->createServerRequest('GET', '/site/'), new Response());
    $html = (string) $response->getBody();
    authCheck(str_contains($html, '<h1>&lt;Saved title&gt;</h1>') && str_contains($html, '<p>123</p>'), 'Standard website templates must receive page and general helpers.');
    authCheck(str_contains($html, 'src="/site/media/image/file"') && str_contains($html, 'data-raw="&lt;Saved title&gt;"'), 'URLs retain the deployment prefix and raw arrays remain available.');
    authCheck(str_contains($html, '<time data-date datetime="2026-11-27T00:30:00+01:00">27.11.2026, 00:30</time>'), 'Templates format dates with the presentation settings.');
    authCheck($reads === ['page' => 1, 'general' => 1, 'custom' => 1, 'post' => 0], 'Creating/accessing views must not perform additional reads.');
    authCheck($response->getHeaderLine('Cache-Control') === 'public, no-cache' && !str_contains($html, 'noindex'), 'Public caching and indexability must remain unchanged.');
    $response = $controller->index($factory->createServerRequest('GET', '/site/journal/post'), new Response());
    authCheck(str_contains((string) $response->getBody(), '<p>Blog author</p>'), 'Blog templates must receive their own element helper.');
    authCheck($reads === ['page' => 2, 'general' => 2, 'custom' => 2, 'post' => 1], 'Blog helpers must reuse the already loaded post.');
    $html = (string) $controller->index($factory->createServerRequest('GET', '/site/journal'), new Response())->getBody();
    authCheck(str_contains($html, '<ol data-posts><li>Post</li></ol>') && $reads['list'] === 1, 'Pages with listPosts receive published posts once.');
    authCheck(!str_contains((string) $controller->index($factory->createServerRequest('GET', '/site/'), new Response())->getBody(), 'data-posts') && $reads['list'] === 1,
        'Pages without listPosts neither read nor receive a post list.');
    $reads = ['page' => 2, 'general' => 2, 'custom' => 2, 'post' => 1];
    $page = [];
    $response = $controller->index($factory->createServerRequest('GET', '/site/'), new Response());
    authCheck(str_contains((string) $response->getBody(), '<h1>Fallback</h1>'), 'Missing page data must remain empty, allowing website-specific fallbacks.');
} finally {
    unlink($directory . '/cms.json'); rmdir($directory);
}
echo "Content template integration: page/general/blog views, escaping, base paths, empty states and no additional reads passed.\n";
