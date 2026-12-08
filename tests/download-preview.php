<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaStorage;

/** Download offers carry an optional preview image: optimized on upload, public with size and alt text, replaced and removed without leftovers. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-download-preview-' . bin2hex(random_bytes(8)); mkdir($directory, 0700); mkdir("$directory/media", 0700);
putenv("MEDIA_DIRECTORY=$directory/media");
$sent = []; $app = downloadApp($directory, $sent);

/** Saves an offer as multipart with optional "file" and "preview" uploads. */
function previewSave(App $app, string $path, array $payload, array $headers, array $files = []): array
{
    $request = (new ServerRequestFactory())->createServerRequest('POST', $path)->withParsedBody(['payload' => json_encode($payload)]);
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    $uploads = [];
    foreach ($files as $field => [$name, $contents]) {
        $temporary = tempnam(sys_get_temp_dir(), 'vizyon-upload'); file_put_contents($temporary, $contents);
        $uploads[$field] = new UploadedFile($temporary, $name, null, strlen($contents), UPLOAD_ERR_OK, false);
    }
    $response = $app->handle($request->withUploadedFiles($uploads));
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
}

/** A PNG of the given size. */
function previewPng(int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height); imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
    ob_start(); imagepng($image); return (string) ob_get_clean();
}

$url = '/api/v1/admin/downloads';
$offer = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => '', 'previewAlt' => 'Erste Seite der Checkliste'];
try {
    $csrf = downloadAdmin($app);
    $manager = $app->getContainer()->get(EntityManagerInterface::class); $storage = $app->getContainer()->get(MediaStorage::class);
    $media = static fn (): int => $manager->getRepository(Media::class)->count([]);
    $public = static fn (): array => authRequest($app, 'GET', '/api/v1/downloads?locale=de-DE')[1]['data']['offers'][0];

    [$status, $body] = previewSave($app, $url, $offer, $csrf, ['file' => ['liste.pdf', downloadPdf()], 'preview' => ['seite.pdf', downloadPdf()]]);
    authCheck($status === 422 && isset($body['error']['fields']['preview']) && $media() === 0, 'A preview that is no image is refused without leftovers.');
    authCheck(authRequest($app, 'GET', $url)[1]['data']['offers'] === [], 'A refused preview saves no offer.');

    [$status, $body] = previewSave($app, $url, $offer, $csrf, ['file' => ['liste.pdf', downloadPdf()], 'preview' => ['seite.png', previewPng(600, 800)]]);
    $saved = $body['data']['offers'][0] ?? [];
    authCheck($status === 200 && $saved['preview']['width'] === 600 && $saved['preview']['height'] === 800 && $saved['preview']['alt'] === 'Erste Seite der Checkliste', 'The preview is saved with its size and alt text.');
    $first = $public()['preview'];
    authCheck(preg_match('~\A/media/([a-f0-9]{32})/file\z~', $first['path'], $match) === 1, 'Visitors get the preview path.');
    [$status, $headers] = downloadRaw($app, 'GET', $first['path']);
    authCheck($status === 200 && str_starts_with($headers['Content-Type'][0] ?? '', 'image/webp'), 'The preview is served as optimized WebP.');
    $firstId = $match[1];

    $version = static fn (): int => authRequest($app, 'GET', $url)[1]['data']['offers'][0]['version'];
    $id = $saved['id']; $kept = $offer; unset($kept['previewAlt']);
    [$status, $body] = previewSave($app, "$url/$id", ['version' => $version()] + $kept, $csrf);
    authCheck($status === 200 && $body['data']['offers'][0]['preview']['alt'] === 'Erste Seite der Checkliste' && $media() === 1, 'Saving without preview fields keeps image and alt text.');

    [$status, $body] = previewSave($app, "$url/$id", ['version' => $version()] + $offer, $csrf, ['preview' => ['cover.png', previewPng(400, 300)]]);
    $second = $body['data']['offers'][0]['preview'] ?? [];
    authCheck($status === 200 && $second['path'] !== $first['path'] && $second['width'] === 400 && $media() === 1, 'A new preview replaces the old one.');
    authCheck(!is_file($storage->path($firstId, 'webp')) && downloadRaw($app, 'GET', $first['path'])[0] === 404, 'The replaced preview is deleted with its files.');

    [$status, $body] = previewSave($app, "$url/$id", ['version' => $version(), 'removePreview' => true] + $offer, $csrf);
    authCheck($status === 200 && $body['data']['offers'][0]['preview'] === null && $public()['preview'] === null && $media() === 0, 'Removing the preview deletes it.');

    previewSave($app, "$url/$id", ['version' => $version()] + $offer, $csrf, ['preview' => ['cover.png', previewPng(400, 300)]]);
    authCheck($media() === 1, 'A preview can be added to an existing offer.');
    $deleted = authRequest($app, 'POST', "$url/$id/delete", ['version' => $version()], $csrf)[0];
    authCheck($deleted === 200 && $media() === 0 && glob("$directory/media/*.webp") === [], 'Deleting the offer deletes its preview.');
    echo "Download preview: image only, size and alt text, public WebP, keep, replace, remove and delete without leftovers passed.\n";
} finally {
    putenv('MEDIA_DIRECTORY');
    exec('rm -rf ' . escapeshellarg($directory));
}
