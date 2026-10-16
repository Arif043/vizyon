<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\{SeoSettings, SeoHead, WebsiteSettings};
use Vizyon\Feature\Media\Service\MediaStorage;
use Vizyon\Shared\Http\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-seo-extensions-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('MEDIA_DIRECTORY=' . $directory . '/storage');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$storage = $container->get(MediaStorage::class);
$upload = function (array $values, array $files, array $headers) use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/api/v1/admin/general/seo')
        ->withParsedBody($values)->withUploadedFiles($files);
    foreach ($headers as $key => $value) $request = $request->withHeader($key, $value);
    $response = $app->handle($request);
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
};
$image = function () use ($directory): UploadedFile {
    $path = $directory . '/' . bin2hex(random_bytes(4)) . '.png';
    imagepng(imagecreatetruecolor(160, 80), $path);
    return new UploadedFile($path, 'preview.png', 'image/png', filesize($path));
};
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'seo-media', 'password' => 'seo-media-password-123', 'fullName' => 'SEO Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $values = ['titleTemplate' => '{Seitentitel} – {Website-Name}', 'websiteName' => 'Example',
        'websiteAlternateName' => 'EX', 'publisherName' => 'Example GmbH', 'googleVerification' => 'abc_123-DEF',
        'description' => 'Deutsch', 'previewAlt' => 'Standardbild', 'translations' => ['en-GB' => ['description' => 'English']]];
    [$status, $body] = $upload(['seo' => json_encode($values)], ['preview' => $image(), 'logo' => $image()], $csrf);
    authCheck($status === 200, 'SEO images and metadata must commit together.');
    $general = $body['data'];
    $first = $general['seoMedia']['preview']['id'];
    $logo = $general['seoMedia']['logo']['id'];
    authCheck(is_file($storage->path($first, 'webp')) && !is_file($storage->path($first, 'source')), 'Only optimized preview files may remain.');
    $head = SeoHead::build($general, ['title' => 'Services', 'home' => true], 'en-GB', '/en/', ['en-GB' => '/en/'], 'https://example.com');
    authCheck($head['seoTitle'] === 'Services – Example', 'Title templates must resolve tokens.');
    authCheck(in_array(['name' => 'twitter:card', 'content' => 'summary_large_image'], $head['headTags'], true)
        && in_array(['name' => 'twitter:title', 'content' => 'Services – Example'], $head['headTags'], true)
        && in_array(['name' => 'twitter:description', 'content' => 'English'], $head['headTags'], true), 'Generate sharing tags from effective page content and images.');
    $freeTitle = SeoHead::build([...$general, 'seo' => [...$general['seo'], 'titleTemplate' => 'Mein freier Titel {Zusatz}']], ['title' => 'Services'], 'de-DE', '/', [], 'https://example.com');
    authCheck($freeTitle['seoTitle'] === 'Mein freier Titel {Zusatz}', 'Free title text must render without requiring placeholders.');
    authCheck(in_array(['name' => 'description', 'content' => 'English'], $head['headTags'], true), 'Translated metadata must override general defaults.');
    authCheck(count($head['structuredData']) === 2 && $head['structuredData'][1]['logo'] === 'https://example.com' . $general['seoMedia']['logo']['url'], 'Homepage must expose website and organization JSON-LD.');
    authCheck($head['headLinks'][0]['href'] === 'https://example.com/en/', 'Canonical links must use the trusted origin.');
    $override = SeoHead::build($general, ['title' => 'A', 'seo' => ['title' => 'Full SEO title', 'description' => 'Page description']], 'en-GB', '/en/a', [], 'https://example.com');
    authCheck($override['seoTitle'] === 'Full SEO title' && $override['structuredData'] === [], 'Page titles override templates; organization markup belongs on the homepage.');
    $withoutImage = SeoHead::build([...$general, 'seoMedia' => []], ['seo' => ['title' => 'Page title']], 'de-DE', '/', [], 'https://example.com');
    authCheck(in_array(['name' => 'twitter:card', 'content' => 'summary'], $withoutImage['headTags'], true), 'Without an image generate the compact sharing card.');
    authCheck(!in_array('twitter:site', array_column($head['headTags'], 'name'), true), 'Do not generate account tags from general SEO or social links.');
    foreach ([['titleTemplate' => str_repeat('x', 301)], ['googleVerification' => '<meta>'], ['translations' => ['xx' => []]],
        ['translations' => ['en-GB' => ['publisherName' => 'No']]]] as $invalid) {
        try { SeoSettings::fromInput($invalid); throw new RuntimeException('Invalid SEO accepted.'); }
        catch (ApiException $error) { authCheck($error->status === 422, 'Invalid SEO must be rejected.'); }
    }
    [$status] = $upload(['seo' => '{invalid'], ['preview' => $image()], $csrf);
    authCheck($status === 422 && is_file($storage->path($first, 'webp')), 'Invalid payloads must preserve old media.');
    [$status, $body] = $upload(['seo' => json_encode($values)], ['preview' => $image()], $csrf);
    authCheck($status === 200 && !is_file($storage->path($first, 'webp')), 'Replacing media must fully remove the old file.');
    authCheck(is_file($storage->path($logo, 'webp')), 'Replacing preview must preserve the independent publisher logo.');
    $current = $body['data']['seoMedia']['preview']['id'];
    [$status] = $upload(['seo' => json_encode($values), 'removePreview' => '1'], ['preview' => $image()], $csrf);
    authCheck($status === 422 && is_file($storage->path($current, 'webp')), 'Conflicting replace/remove must not change saved media.');
    [$status, $invalid] = $upload(['seo' => json_encode($values), 'removePreview' => '1'], ['preview' => $image()], $csrf);
    authCheck($status === 422 && isset($invalid['error']['fields']['preview']), 'Image failures must name the affected upload control.');
    [$status] = $upload(['seo' => json_encode($values), 'removePreview' => '1', 'removeLogo' => '1'], [], $csrf);
    authCheck($status === 200 && !is_file($storage->path($current, 'webp')) && !is_file($storage->path($logo, 'webp')), 'Removal must clean both owned images completely.');
    $before = glob($directory . '/storage/*');
    $preserved = $manager->find(WebsiteSettings::class, 1)->toArray();
    $listener = new class {
        public function onFlush(): void { throw new RuntimeException('Injected SEO rollback.'); }
    };
    $manager->getEventManager()->addEventListener(['onFlush'], $listener);
    [$status] = $upload(['seo' => json_encode([...$values, 'publisherName' => 'Must roll back'])], ['preview' => $image()], $csrf);
    authCheck($status === 500 && glob($directory . '/storage/*') === $before, 'Database failures must discard newly optimized images.');
    $manager->getEventManager()->removeEventListener(['onFlush'], $listener);
    $verifier = new Doctrine\ORM\EntityManager($manager->getConnection(), $manager->getConfiguration());
    authCheck($verifier->find(WebsiteSettings::class, 1)->toArray() === $preserved, 'Database rollback must preserve all prior SEO values.');
} finally {
    $manager->getConnection()->close();
    foreach ([$directory . '/storage', $directory . '/limits', $directory] as $folder) {
        foreach (glob($folder . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
        if (is_dir($folder)) rmdir($folder);
    }
}
echo "SEO localization, title resolution, structured output, optimized media and deletion checks passed.\n";
