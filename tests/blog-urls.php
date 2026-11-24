<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Model\{PostSlug, BlogPostPath};
use Vizyon\Feature\Blog\Service\{BlogPaths, BlogService, PublishedBlog};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Localization\Service\{RoutingSnapshotStore, WebsiteRouter};
use Vizyon\Feature\Website\Service\{WebsiteService, WebsiteBlogRouter};
use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Shared\View\PhpRenderer;
use Slim\Psr7\Factory\{ServerRequestFactory, ResponseFactory};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-blog-urls-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:'); putenv('APP_BASE_PATH=');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$container->extend('website.pages')->setConcrete([]); // independent of the project's config/website.php
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'urls', 'general' => [], 'content' => [
    'journal' => ['label' => 'Blog', 'order' => 0, 'paths' => ['de-DE' => '/wissen/garten', 'en-GB' => '/knowledge/garden'], 'sections' => [],
        'blog' => ['topic' => 'garden', 'elements' => ['excerpt' => ['type' => 'text', 'label' => 'Teaser', 'order' => 0], 'title' => ['type' => 'text', 'label' => 'Titel', 'order' => 1]]]],
    'child' => ['label' => 'Fest', 'order' => 1, 'path' => '/wissen/garten/fest', 'sections' => []],
    'home' => ['label' => 'Home', 'order' => 2, 'path' => '/', 'sections' => [], 'blog' => ['topic' => 'home']],
]];
file_put_contents($directory . '/cms.json', json_encode($config));
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'urls', 'password' => 'blog-url-password', 'fullName' => 'URL Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    $actor = $manager->getRepository(User::class)->findOneBy(['username' => $admin['username']]);
    $blog = $container->get(BlogService::class); $feed = $container->get(PublishedBlog::class);
    $hash = $blog->overview($actor, 'journal', 'de-DE', 0)['schemaHash'];
    $save = fn (string $title, ?array $old = null) => $blog->save($actor, 'journal', 'de-DE', $old['id'] ?? null,
        ['version' => $old['version'] ?? 0, 'schemaHash' => $hash, 'elements' => ['title' => $title, 'excerpt' => 'Teaser zuerst'], 'body' => 'Nur veröffentlichter Inhalt'])['post'];
    $publish = fn (array $post, bool $visible = true) => $blog->publication($actor, 'journal', 'de-DE', $post['id'], ['version' => $post['version'], 'schemaHash' => $hash], $visible)['post'];
    $first = $publish($save('Gärten & Größe!')); $second = $publish($save('Gärten & Größe!'));
    authCheck($first['slug'] === 'gaerten-groesse' && $second['slug'] === 'gaerten-groesse-2', 'Title fields take priority over teasers and duplicate titles receive unique slugs.');
    $fixed = $publish($save('Fest')); authCheck($fixed['slug'] === 'fest-2', 'Configured child pages must not be shadowed by blog posts.');
    $presentation = ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB']];
    $pages = array_map(static fn ($page): array => [...array_intersect_key($page, ['paths' => true, 'path' => true]), 'template' => 'website/page'], $config['content']);
    $create = fn (array $policy) => new WebsiteService($pages, fn () => new WebsiteRouter($policy, $pages),
        fn () => $container->get(GeneralService::class)->get()->toArray(), '/site', 'https://example.test', null, $container->get(WebsiteBlogRouter::class));
    $website = $create($presentation); $path = '/de/wissen/garten/gaerten-groesse';
    $match = $website->resolve($path);
    authCheck($match['blogPost']['id'] === $first['id'] && $match['redirectStatus'] === null, 'A post is a direct child of its localized topic path.');
    $data = $website->page($match)['data'];
    authCheck($data['blogPost']['body'] === 'Nur veröffentlichter Inhalt'
        && count(array_filter($data['headLinks'], static fn ($link): bool => ($link['hreflang'] ?? '') === 'en-GB')) === 0,
        'Detail views must not invent translated post identities.');
    authCheck($website->resolve('/wissen/garten/gaerten-groesse')['canonicalPath'] === $path, 'Unprefixed default-language aliases still redirect.');
    $controller = new WebsiteController($website, new \Vizyon\Feature\Website\Service\WebsitePageView($website, new PhpRenderer(__DIR__ . '/fixtures'), ['base_path' => '/site']), ['base_path' => '/site']);
    $response = $controller->index((new ServerRequestFactory())->createServerRequest('GET', '/site/wissen/garten/gaerten-groesse?ref=test'), (new ResponseFactory())->createResponse());
    authCheck($response->getStatusCode() === 301 && $response->getHeaderLine('Location') === '/site' . $path . '?ref=test', 'HTTP redirects retain deployment prefix and query string.');
    $draft = $save('Noch privat');
    authCheck($website->resolve('/de/wissen/garten/noch-privat') !== null, 'Saving immediately creates the public post URL.');
    $draft = $publish($draft, false);
    foreach (['/de/wissen/garten/noch-privat', '/en/knowledge/garden/gaerten-groesse', '/de/wissen/garten/gaerten-groesse/more', '/de/wissen/garten/%2e%2e', '/de/admin/gaerten-groesse'] as $unknown) {
        authCheck($website->resolve($unknown) === null, 'Draft, foreign-language and unsafe post paths stay 404: ' . $unknown);
    }
    authCheck(!isset($website->resolve('/de/wissen/garten/fest')['blogPost']), 'Exact configured routes must win over dynamic blog routes.');
    $first = $save('Neuer Titel', $first);
    authCheck($website->resolve($path)['redirectStatus'] === 301, 'Saving a renamed title updates the URL and keeps its old alias.');
    $first = $publish($first);
    authCheck($website->resolve($path)['canonicalPath'] === '/de/wissen/garten/neuer-titel' && $website->resolve($path)['redirectStatus'] === 301, 'Old slugs redirect directly to the current published title.');
    $third = $publish($save('Gärten & Größe!')); authCheck($third['slug'] === 'gaerten-groesse-3', 'Old slugs cannot be reassigned to another post.');
    $first = $publish($first, false); authCheck($website->resolve($path) === null, 'Withdrawal disables aliases as well as canonical URLs.');
    $first = $publish($first); authCheck($first['slug'] === 'neuer-titel', 'Re-publishing retains the post namespace.');
    $single = $create(['language' => 'de-DE', 'languages' => ['de-DE']]);
    authCheck($single->resolve('/wissen/garten/neuer-titel')['redirectStatus'] === null
        && $single->resolve('/de/wissen/garten/neuer-titel')['canonicalPath'] === '/wissen/garten/neuer-titel', 'Single-language sites have prefix-free post URLs.');
    $root = $blog->save($actor, 'home', 'de-DE', null, ['version' => 0, 'schemaHash' => $hash, 'body' => 'Admin']);
    $root = $blog->publication($actor, 'home', 'de-DE', $root['post']['id'], ['version' => $root['post']['version'], 'schemaHash' => $hash], true)['post'];
    authCheck($root['slug'] === 'admin-2' && $website->resolve('/de/admin-2')['blogPost']['id'] === $root['id'], 'Root-page blogs must avoid reserved infrastructure names.');
    authCheck(BlogPaths::blocked($config['content'], 'home', 'de-DE', 'de'), 'Root blogs cannot steal language-root aliases.');
    $blog->save($actor, 'journal', 'de-DE', $first['id'], ['version' => $first['version'], 'schemaHash' => $hash], true);
    authCheck($website->resolve('/de/wissen/garten/neuer-titel') === null && $manager->getRepository(BlogPostPath::class)->count(['slug' => 'neuer-titel']) === 0, 'Deleting posts removes canonical URLs and redirect reservations.');
    authCheck(PostSlug::fromTitle('Crème / Grüße & Größe!') === 'creme-gruesse-groesse' && PostSlug::fromTitle('🎉') === 'beitrag', 'Unicode and punctuation must become safe slugs.');
    echo "Blog URLs: title slugs, duplicates, nested topics, redirects, locales, base paths, static priority, snapshots and removal passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
