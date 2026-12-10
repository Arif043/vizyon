<?php

declare(strict_types=1);

use Vizyon\Api\Content;
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Visual\Model\FieldMarks;
use Vizyon\Feature\Visual\Service\{FieldProbe, VisualAnnotator};
use Vizyon\Shared\View\PhpRenderer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Slim\Psr7\Factory\ServerRequestFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// Values read through $content name their editor field; the annotator turns that into data-vizyon-fields.
$marks = new FieldMarks();
$view = (new Content(['hero' => ['headline' => ' Hallo & Welt ', 'cta' => ['url' => 'https://example.com', 'label' => 'Los'],
    'items' => [['id' => 'a1', 'elements' => ['name' => 'Eins']]], 'details' => ['id' => 'd9', 'elements' => ['note' => 'Notiz']]]],
    [], ['elements' => ['contact' => ['phone' => '123']]]))->withMarks($marks);
$html = '<!doctype html><html><head><title>' . htmlspecialchars($view->text('hero', 'headline')) . '</title></head><body>'
    . '<h1>' . htmlspecialchars($view->text('hero', 'headline')) . '</h1><a href="' . htmlspecialchars($view->link('hero', 'cta')) . '">x</a>'
    . '<i>' . $view->containers('hero', 'items')[0]->text('name') . '</i><b>' . $view->text('hero', 'details', 'note') . '</b>'
    . '<u>' . $view->generalText('contact', 'phone') . '</u></body></html>';
$annotated = (new VisualAnnotator())->annotate($html, $marks);
authCheck(str_contains($annotated, '<h1 data-vizyon-fields="hero:elements.headline">Hallo &amp; Welt</h1>'), 'Text names its field.');
authCheck(str_contains($annotated, '<a href="https://example.com" data-vizyon-fields="hero:elements.cta">'), 'Links keep their URL and name their field.');
authCheck(str_contains($annotated, '<i data-vizyon-fields="hero:elements.items.a1.elements.name">') && str_contains($annotated, '<b data-vizyon-fields="hero:elements.details.d9.elements.note">'),
    'Container values carry instance IDs like the section editor paths.');
authCheck(str_contains($annotated, '<title>Hallo &amp; Welt</title>') && str_contains($annotated, '<u>123</u>') && !FieldMarks::contains($annotated),
    'Head values and general content are cleaned but never clickable; no marker survives.');
authCheck(FieldMarks::contains($view->value('hero', 'headline')) && $view->value('hero', 'items')[0]['id'] === 'a1'
    && (new Content(['hero' => ['headline' => 'x']]))->value('hero', 'headline') === 'x', 'value() marks strings but keeps IDs; normal renders stay unmarked.');
$number = (new Content(['hero' => ['price' => 12, 'day' => '2026-10-09']]))->withMarks($marks = new FieldMarks());
authCheck($number->number('hero', 'price') === 12 && $number->date('hero', 'day') === '2026-10-09' && array_keys($marks->probes()) === ['hero:elements.price', 'hero:elements.day'],
    'Numbers and dates keep their exact type and value; they are probed instead of marked.');
authCheck(FieldProbe::replace(['hero' => ['items' => [['id' => 'a1', 'elements' => ['n' => 1]]], 'one' => ['id' => 'd9', 'elements' => ['n' => 1]]]], ['hero', 'items', 'a1', 'elements', 'n'], 2)['hero']['items'][0]['elements']['n'] === 2
    && FieldProbe::replace(['hero' => ['one' => ['id' => 'd9', 'elements' => ['n' => 1]]]], ['hero', 'one', 'd9', 'elements', 'n'], 2)['hero']['one']['elements']['n'] === 2
    && FieldProbe::replace(['hero' => []], ['hero', 'gone'], 2) === null && FieldProbe::changed('2026-10-09', 'date') === '2027-11-11',
    'Probes change exactly one value along the editor path, in lists and single containers.');
authCheck((new VisualAnnotator())->annotate('<p>ohne</p>', new FieldMarks()) === '<p>ohne</p>', 'HTML without markers is returned as is.');
$split = (new Content(['about' => ['intro' => 'Ich baue Systeme', 'cta' => 'Schreib mir']]))->withMarks($marks = new FieldMarks());
$words = implode(' ', array_map(static fn (string $word): string => "<span>$word</span>", preg_split('/\s+/', $split->text('about', 'intro'))));
$annotated = (new VisualAnnotator())->annotate("<!doctype html><body><div><p>$words</p><p>" . explode(' ', $split->text('about', 'cta'))[0] . '</p><b>'
    . $split->text('about', 'intro') . '</b></div></body>', $marks);
authCheck(str_contains($annotated, '<p data-vizyon-fields="about:elements.intro"><span>Ich</span> <span>baue</span> <span>Systeme</span></p>'),
    'A text split into one element per word names the element around all words, not the first word. Got ' . $annotated);
authCheck(str_contains($annotated, '<p data-vizyon-fields="about:elements.cta">Schreib</p>') && str_contains($annotated, '<b data-vizyon-fields="about:elements.intro">Ich baue Systeme</b>')
    && !FieldMarks::contains($annotated), 'A shortened text without its end still names its element; a second output is named on its own.');

$directory = sys_get_temp_dir() . '/vizyon-visual-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$text = static fn (string $label, int $order) => ['type' => 'text', 'label' => $label, 'order' => $order];
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'visual', 'general' => [
    'contact' => ['type' => 'container', 'label' => 'Kontakt', 'order' => 0, 'elements' => ['phone' => $text('Telefon', 0)]]], 'content' => [
    'home' => ['label' => 'Start', 'order' => 0, 'path' => '/', 'sections' => ['hero' => ['label' => 'Kopf', 'order' => 0, 'elements' => ['headline' => $text('Überschrift', 0),
        'price' => ['type' => 'number', 'label' => 'Preis', 'order' => 1], 'day' => ['type' => 'date', 'label' => 'Tag', 'order' => 2]]]]]],
], JSON_THROW_ON_ERROR));
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/visual']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', __DIR__ . '/fixtures'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$get = static function (string $path) use ($app): array {
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
    return [$response->getStatusCode(), (string) $response->getBody(), $response];
};
try {
    authCheck($get('/admin/visual/home?locale=de-DE')[0] === 401, 'Signed-out visitors cannot open the visual editor.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'visual', 'password' => 'visual-password-123', 'fullName' => 'Visual Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $page] = authRequest($app, 'GET', '/api/v1/admin/content/home?locale=de-DE'); $hash = $page['data']['schemaHash'];
    authRequest($app, 'POST', '/api/v1/admin/content/home/sections/hero?locale=de-DE', ['version' => 0, 'schemaHash' => $hash, 'elements' => ['headline' => 'Live', 'price' => 1234.5, 'day' => '2026-10-09']], $csrf);

    [$status, $body, $response] = $get('/admin/visual/home?locale=de-DE');
    authCheck($status === 200 && str_contains($body, '<h1 data-vizyon-fields="hero:elements.headline">Live</h1>'), 'The visual frame marks saved fields.');
    authCheck(str_contains($body, '<p data-price="" data-vizyon-fields="hero:elements.price">1.234,50 €</p>')
        && str_contains($body, '<time data-day="" datetime="2026-10-09" data-vizyon-fields="hero:elements.day">2026-10-09</time>'), 'Numbers and dates are found by probing, including formatted output.');
    authCheck(str_contains($body, '<p data-raw="" data-vizyon-fields="hero:elements.headline">Live</p>') && preg_match('~<p data-token="">[a-f0-9]{8}</p>~', $body) === 1,
        'value() strings are clickable; random output never counts as a field.');
    authCheck(!str_contains($body, 'data-analytics') && !str_contains($body, 'vizyon-preview') && $response->getHeaderLine('Cache-Control') === 'no-store'
        && $response->getHeaderLine('X-Robots-Tag') === 'noindex, nofollow', 'The frame is neither tracked, bannered, cached nor indexed.');
    authCheck(!str_contains($get('/')[1], 'data-vizyon'), 'The public page never carries visual markers.');
    authCheck($get('/admin/visual/missing?locale=de-DE')[0] === 404, 'Unknown pages answer with the unavailable page.');

    $target = ['kind' => 'section', 'key' => 'home', 'locale' => 'de-DE', 'section' => 'hero'];
    [, $created] = authRequest($app, 'POST', '/api/v1/admin/preview', ['target' => $target, 'payload' => ['version' => 1, 'schemaHash' => $hash, 'elements' => ['headline' => 'Neu', 'price' => 3, 'day' => '2026-01-31']]], $csrf);
    [, $visual] = $get($created['data']['url'] . '?visual=1');
    authCheck(str_contains($visual, 'data-vizyon-fields="hero:elements.price">3,00 €</p>') && str_contains($visual, '<h1 data-vizyon-fields="hero:elements.headline">Neu</h1>') && !str_contains($visual, 'vizyon-preview'), 'Live updates render the unsaved section annotated, without banner.');
    authCheck(str_contains($get($created['data']['url'])[1], 'vizyon-preview'), 'The normal preview keeps its banner.');

    [, $page] = authRequest($app, 'GET', '/api/v1/admin/content/home?locale=de-DE');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/home/unpublish?locale=de-DE', ['version' => $page['data']['values']['version'], 'schemaHash' => $hash], $csrf);
    authCheck($status === 200 && str_contains($get('/')[1], 'Kein Titel'), 'Fixture: the hidden page falls back on the website.');
    authCheck(str_contains($get('/admin/visual/home?locale=de-DE')[1], '>Live</h1>'), 'A hidden page shows its saved state in the visual editor.');
} finally {
    $manager->getConnection()->close();
    foreach (glob($directory . '/*') ?: [] as $file) is_dir($file) ? null : unlink($file);
    @rmdir($directory);
}
echo "Visual editor: field marks, annotation, access, frame headers, live preview and hidden pages passed.\n";
