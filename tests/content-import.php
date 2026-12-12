<?php

declare(strict_types=1);

/** vizyon content:import: dry run, import of empty sections and metadata, kept content, media, instance IDs and errors. */

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Content\Service\{ContentCatalog, ContentImport};
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-import-' . bin2hex(random_bytes(8));
mkdir($directory . '/content', 0700, true); mkdir($directory . '/images', 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:'); putenv('MEDIA_DIRECTORY=' . $directory . '/media');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());

$text = static fn (string $label, int $order, array $extra = []): array => ['type' => 'text', 'label' => $label, 'order' => $order] + $extra;
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'import-1', 'general' => [], 'content' => [
    'home' => ['label' => 'Startseite', 'order' => 0, 'path' => '/', 'title' => $text('Seitentitel', 0),
        'seo' => ['type' => 'container', 'label' => 'SEO', 'order' => 1, 'elements' => ['description' => $text('Beschreibung', 0)]],
        'sections' => [
            'hero' => ['label' => 'Einstieg', 'order' => 0, 'elements' => [
                'heading' => $text('Überschrift', 0, ['required' => true]),
                'photo' => ['type' => 'image', 'label' => 'Foto', 'order' => 1],
                'box' => ['type' => 'container', 'label' => 'Kasten', 'order' => 2, 'elements' => ['note' => $text('Hinweis', 0)]],
            ]],
            'prices' => ['label' => 'Preise', 'order' => 1, 'elements' => [
                'packages' => ['type' => 'container', 'label' => 'Pakete', 'order' => 0, 'repeatable' => true, 'allowAdd' => true, 'allowDelete' => true, 'sortable' => true,
                    'initialInstances' => ['basic'], 'elements' => [
                        'name' => $text('Name', 0, ['required' => true]),
                        'items' => ['type' => 'container', 'label' => 'Leistungen', 'order' => 1, 'repeatable' => true, 'allowAdd' => true, 'allowDelete' => true,
                            'elements' => ['text' => $text('Leistung', 0)]]]],
            ]],
            'faq' => ['label' => 'Fragen', 'order' => 2, 'elements' => ['heading' => $text('Überschrift', 0, ['validation' => ['maxLength' => 10]])]],
        ]],
]], JSON_THROW_ON_ERROR));
imagepng(imagecreatetruecolor(40, 30), $directory . '/images/photo.png');
$write = static fn (string $name, array $data) => file_put_contents($directory . '/content/' . $name, json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
$write('home.de-DE.json', ['title' => 'Willkommen', 'seo' => ['description' => 'Startseite der Testfirma'], 'sections' => [
    'hero' => ['heading' => 'Hallo Welt', 'photo' => ['file' => 'images/photo.png', 'alt' => 'Ein Foto'], 'box' => ['note' => 'Neu']],
    'prices' => ['packages' => [
        ['name' => 'Klein', 'items' => [['text' => 'Eins'], ['text' => 'Zwei']]],
        ['name' => 'Groß', 'items' => [['text' => 'Alles']]]]],
    'faq' => ['heading' => 'Viel zu lange Überschrift'],
]]);

$import = $container->get(ContentImport::class);
$sections = static fn (): array => $manager->getRepository(PageDraft::class)->findOneBy(['pageKey' => 'home'])?->sections() ?? [];
$status = static fn (array $report): array => array_map(static fn (array $line): string => $line['part'] . ':' . $line['status'], $report);
try {
    authCheck((static function () use ($import, $directory): bool {
        try { $import->run($directory, false); } catch (RuntimeException $error) { return str_contains($error->getMessage(), 'Zuerst die Einrichtung'); }
        return false;
    })(), 'Without a user who may edit the website the import stops.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'importer', 'password' => 'import-password-123', 'fullName' => 'Import Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);

    $dry = $import->run($directory, false);
    authCheck($status($dry) === ['Titel, SEO description:import', 'hero:import', 'prices:import', 'faq:import'] && $sections() === [], 'A dry run lists what it would fill and saves nothing.');

    $report = $import->run($directory, true);
    authCheck($status($report) === ['Titel, SEO description:import', 'hero:import', 'prices:import', 'faq:error'], 'The import fills metadata and sections; an invalid section is an error.');
    authCheck(str_contains($report[3]['message'], 'heading'), 'The error names the field.');
    $saved = $sections();
    authCheck($saved['hero']['heading'] === 'Hallo Welt' && $saved['hero']['box']['elements']['note'] === 'Neu' && !isset($saved['faq']), 'Saved values reach the page; the invalid section stays empty.');
    authCheck(is_string($saved['hero']['photo']['mediaId'] ?? null) && $saved['hero']['photo']['alt'] === 'Ein Foto' && is_file($directory . '/images/photo.png'), 'Images are uploaded and optimized; the source file stays.');
    $packages = $saved['prices']['packages'];
    authCheck(count($packages) === 2 && $packages[0]['elements']['name'] === 'Klein' && count($packages[0]['elements']['items']) === 2 && $packages[1]['elements']['items'][0]['elements']['text'] === 'Alles',
        'Lists and nested lists are imported in order.');
    [, $page] = authRequest($app, 'GET', '/api/v1/admin/content/home?locale=de-DE');
    authCheck($page['data']['values']['title'] === 'Willkommen' && $page['data']['values']['seo']['description'] === 'Startseite der Testfirma' && $page['data']['status'] === 'published', 'Title and SEO are saved and the page is public.');
    $defaults = array_values(array_filter($page['data']['sections'], static fn (array $section) => $section['key'] === 'prices'))[0]['values']['packages'];
    authCheck($defaults[0]['id'] === $packages[0]['id'], 'The instance the configuration creates keeps its ID.');

    $write('home.de-DE.json', ['title' => 'Anders', 'sections' => ['hero' => ['heading' => 'Überschrieben?'], 'faq' => ['heading' => 'Fragen']]]);
    $again = $import->run($directory, true);
    authCheck($status($again) === ['Titel und SEO:kept', 'hero:kept', 'faq:import'] && $sections()['hero']['heading'] === 'Hallo Welt' && $sections()['faq']['heading'] === 'Fragen',
        'A second run keeps everything in the CMS and fills only what is still empty.');

    $write('home.de-DE.json', ['sections' => ['missing' => ['x' => 1], 'hero' => ['heading' => 'x', 'unknown' => 'y']]]);
    $write('blog.de-DE.json', ['title' => 'x']);
    $errors = $import->run($directory, false, ['home', 'blog']);
    authCheck($status($errors) === ['Seite:error', 'missing:error', 'hero:kept'], 'Unknown pages and sections are errors; filled sections are kept before their fields are checked.');
    authCheck($status($import->run($directory, false, ['blog'])) === ['Seite:error'], '--page limits the run.');
    file_put_contents($directory . '/content/Home.json', '{}');
    authCheck((static function () use ($import, $directory): bool {
        try { $import->run($directory, false); } catch (RuntimeException $error) { return str_contains($error->getMessage(), 'Home.json'); }
        return false;
    })(), 'Badly named files stop the run before anything is saved.');
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    rmdir($directory);
}
echo "Content import: dry run, metadata, sections, images, nested lists, kept content, errors and page filter passed.\n";
