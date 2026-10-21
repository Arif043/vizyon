<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Blog\Model\BlogPost;
use Vizyon\Feature\General\Model\{PresentationSettings, WebsiteSettings};
use Vizyon\Feature\Localization\Service\{RoutingPublicationService, RoutingSnapshotStore};
use Vizyon\Feature\Media\Model\Media;
use Website\Feature\Preview\Service\ElementView;

require dirname(__DIR__) . '/example/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('APP_BASE_PATH=');
putenv('WEBSITE_ORIGIN=http://localhost:8889');
$app = authIsolateRuntime(require dirname(__DIR__) . '/example/bootstrap.php');
$container = $app->getContainer();
$directory = sys_get_temp_dir() . '/vizyon-example-' . bin2hex(random_bytes(8));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$settings = new WebsiteSettings();
$settings->title('Example website');
$settings->setPresentation(PresentationSettings::fromInput(['language' => 'de-DE', 'languages' => ['de-DE'],
    'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h']));
$manager->persist($settings);
$image = new Media('image', true);
$image->markFaviconSet();
$image->complete();
$mobileImage = new Media('image', true); $mobileImage->complete(); $manager->persist($mobileImage);
$settings->favicon($image);
$manager->persist($image);
$draft = new PageDraft('home', 'de-DE');
$draft->replace('CMS title', ['description' => 'Specific description']);
$draft->section('hero', ['headline' => '<script>alert(1)</script>', 'intro' => 'Saved introduction',
    'image' => ['mediaId' => $image->id(), 'alt' => 'Garden', 'mobile' => ['mediaId' => $mobileImage->id(), 'alt' => 'Garden mobile']],
    'action' => ['url' => 'javascript:alert(1)', 'label' => 'Unsafe link']], [$image->id() => $image, $mobileImage->id() => $mobileImage]);
$draft->section('obsolete', ['text' => 'DO NOT SHOW'], [$image->id() => $image, $mobileImage->id() => $mobileImage]);
$manager->persist($draft);
$post = new BlogPost('journal', 'gartenjournal', 'de-DE');
$post->replace('Aus dem Garten', 'Blog-Vorschau', "Erster Absatz\nZweiter Absatz", ['ops' => [
    ['insert' => 'Erster Absatz', 'attributes' => ['bold' => true]], ['insert' => "\nZweiter Absatz\n"],
]]);
$post->publish(['title' => 'Aus dem Garten', 'excerpt' => 'Blog-Vorschau', 'cover' => null]);
$manager->persist($post);
$contact = new \Vizyon\Feature\General\Model\GeneralContent('de-DE');
$contact->replace(['contact' => ['id' => 'contact-test', 'elements' => ['email' => 'kontakt@example.test', 'phone' => '+49 123 456']]], []);
$manager->persist($contact);
$manager->flush();
$container->get(RoutingPublicationService::class)->rebuild(fn () => $settings->presentation());
$factory = new ServerRequestFactory();
$request = fn (string $path, string $address = '127.0.0.1') => $factory->createServerRequest('GET', $path, ['REMOTE_ADDR' => $address]);
try {
    $response = $app->handle($request('/'));
    authCheck($response->getStatusCode() === 200, 'Example homepage must render.');
    $html = (string) $response->getBody();
    foreach (['<title>CMS title</title>', 'Specific description', 'Example website', 'Saved introduction',
        '&lt;script&gt;alert(1)&lt;/script&gt;', 'alt="Garden"', '/media/' . $image->id() . '/file',
        '/media/' . $image->id() . '/icon', 'href="/leistungen"', 'Noch keine Inhalte gespeichert',
        'href="mailto:kontakt@example.test"', 'href="tel:+49123456"'] as $expected) {
        authCheck(str_contains($html, $expected), 'Expected CMS-backed output: ' . $expected);
    }
    authCheck(str_contains($html, 'rel="apple-touch-icon"') && str_contains($html, 'rel="manifest"')
        && str_contains($html, '/media/' . $image->id() . '/ico') && substr_count($html, 'rel="icon"') === 2,
        'Connected websites must render the generated icon set once through the shared head partial.');
    authCheck(!str_contains($html, '<script>alert(1)</script>') && !str_contains($html, 'javascript:')
        && !str_contains($html, 'DO NOT SHOW'), 'Escape values, reject unsafe links and hide removed sections.');
    authCheck(str_contains($html, '<picture>') && str_contains($html, 'media="(width < 48rem)" srcset="/media/' . $mobileImage->id() . '/file"'),
        'The example must render a mobile picture source and desktop fallback.');
    authCheck($response->getHeaderLine('X-Robots-Tag') === ''
        && $response->getHeaderLine('Cache-Control') === 'public, max-age=300', 'The website uses regular caching without CMS indexing restrictions.');
    authCheck($app->handle($request('/unknown'))->getStatusCode() === 404, 'Unknown pages remain 404.');
    foreach (['/leistungen', '/journal', '/kontakt', '/impressum', '/admin/login', '/health'] as $path) {
        authCheck($app->handle($request($path))->getStatusCode() === 200, 'Copied starter routes work: ' . $path);
    }
    $html = (string) $app->handle($request('/journal'))->getBody();
    authCheck(str_contains($html, 'href="/journal/aus-dem-garten"') && !str_contains($html, 'Zweiter Absatz'), 'Topic overview must link to the published post subpage.');
    $response = $app->handle($request('/journal/aus-dem-garten'));
    authCheck($response->getStatusCode() === 200, 'Published post subpages must render.');
    $html = (string) $response->getBody();
    authCheck(str_contains($html, '<strong>Erster Absatz</strong>') && str_contains($html, 'Zweiter Absatz')
        && str_contains($html, '<title>Aus dem Garten</title>') && str_contains($html, 'href="http://localhost:8889/journal/aus-dem-garten"'), 'Post detail needs its own published body, title and canonical URL.');
    $post->replace('Privater Titel', '', 'Private Änderung'); $manager->flush();
    $html = (string) $app->handle($request('/journal/aus-dem-garten'))->getBody();
    authCheck(str_contains($html, '<strong>Erster Absatz</strong>') && !str_contains($html, 'Private Änderung'), 'Example website must never display newer blog drafts.');
    foreach (['192.0.2.1', ''] as $address) {
        authCheck($app->handle($request('/', $address))->getStatusCode() === 403, 'Draft preview rejects non-local/unknown clients.');
    }
    $settings->setPresentation(PresentationSettings::fromInput(['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'],
        'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h']));
    $manager->flush();
    $container->get(RoutingPublicationService::class)->rebuild(fn () => $settings->presentation());
    authCheck($app->handle($request('/'))->getHeaderLine('Location') === '/de/', 'Multiple languages activate prefixes.');
    $html = (string) $app->handle($request('/de/'))->getBody();
    authCheck(str_contains($html, 'href="/en/"') && str_contains($html, 'Saved introduction'), 'Language links preserve page identity.');
    $html = (string) $app->handle($request('/en/'))->getBody();
    authCheck(!str_contains($html, 'Saved introduction'), 'Never leak one locale into another.');
    $html = (string) $app->handle($request('/en/journal'))->getBody();
    authCheck(!str_contains($html, 'Aus dem Garten'), 'Preview posts must remain language-specific.');

    $view = new ElementView();
    $items = $view->build(['services' => ['type' => 'container', 'label' => 'Services', 'repeatable' => true,
        'elements' => ['price' => ['type' => 'number', 'label' => 'Price']]]],
        ['services' => [['elements' => ['price' => 0]], ['elements' => ['price' => 42]]]], []);
    authCheck($items[0]['children'][0][0]['text'] === '0' && $items[0]['children'][1][0]['text'] === '42', 'Preserve zero and container order.');
    foreach (['javascript:alert(1)', '//evil.test', '/\\evil.test', "https://example.test/\n"] as $url) {
        authCheck($view->build(['link' => ['type' => 'link', 'label' => 'Link']], ['link' => ['url' => $url]], []) === [], 'Reject unsafe URL.');
    }
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    if (is_dir($directory)) rmdir($directory);
}
echo "Example website: CMS content, metadata, media, escaping, empty states, local access and language routing passed.\n";
