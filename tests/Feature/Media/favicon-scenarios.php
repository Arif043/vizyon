<?php

declare(strict_types=1);

use Vizyon\Feature\Media\Model\{FaviconSet, Media};
use Vizyon\Feature\General\Model\SeoHead;
use Slim\Psr7\Factory\ServerRequestFactory;

foreach (FaviconSet::PNG as $variant => [$extension, $size]) {
    $path = $storage->path($media['id'], $extension);
    $dimensions = getimagesize($path);
    authCheck($dimensions[0] === $size && $dimensions[1] === $size && $dimensions['mime'] === 'image/png', 'Every icon must have its declared dimensions and format.');
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/media/' . $media['id'] . '/' . $variant));
    authCheck($response->getStatusCode() === 200 && $response->getHeaderLine('Content-Type') === 'image/png', 'Each icon variant must be served.');
}
$apple = imagecreatefrompng($storage->path($media['id'], 'apple.png'));
$png = imagecreatefrompng($storage->path($media['id'], 'png'));
authCheck((imagecolorat($apple, 0, 0) >> 24 & 127) === 0 && (imagecolorat($png, 0, 0) >> 24 & 127) > 0, 'Apple icons flatten onto white while browser icons preserve transparency.');
$ico = file_get_contents($storage->path($media['id'], 'ico'));
authCheck(unpack('vreserved/vtype/vcount', substr($ico, 0, 6)) === ['reserved' => 0, 'type' => 1, 'count' => 3], 'ICO must contain three directory entries.');
foreach ([16, 32, 48] as $index => $size) {
    $entry = unpack('Cwidth/Cheight/Cpalette/Creserved/vplanes/vdepth/Vlength/Voffset', substr($ico, 6 + $index * 16, 16));
    $embedded = substr($ico, $entry['offset'], $entry['length']);
    $dimensions = getimagesizefromstring($embedded);
    authCheck($entry['width'] === $size && $dimensions[0] === $size && $dimensions[1] === $size, 'ICO directory offsets must point to correctly sized, decodable PNG entries.');
}
foreach (['ico' => 'image/vnd.microsoft.icon', 'manifest' => 'application/manifest+json'] as $variant => $mime) {
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/media/' . $media['id'] . '/' . $variant));
    authCheck($response->getStatusCode() === 200 && $response->getHeaderLine('Content-Type') === $mime, 'Generated ICO/manifest delivery must declare the correct MIME type.');
}
$manifest = json_decode(file_get_contents($storage->path($media['id'], 'webmanifest')), true, 512, JSON_THROW_ON_ERROR);
authCheck(array_column($manifest['icons'], 'sizes') === ['192x192', '512x512'], 'Manifest must reference both app icon sizes.');
foreach ($manifest['icons'] as $icon) authCheck($app->handle((new ServerRequestFactory())->createServerRequest('GET', '/media/' . $media['id'] . '/' . $icon['src']))->getStatusCode() === 200, 'Relative manifest icons must resolve under the media ID.');
$general = $body['data'];
$head = SeoHead::build($general, [], null, '/', [], '');
authCheck(count($head['headLinks']) === 4 && $head['headLinks'] === $general['headLinks'], 'Icons must appear automatically even without a configured origin.');
authCheck(str_ends_with(FaviconSet::links($manager->find(Media::class, $media['id'])->toArray('/customer'))[3]['href'], '/manifest')
    && str_starts_with(FaviconSet::links($manager->find(Media::class, $media['id'])->toArray('/customer'))[0]['href'], '/customer/media/'), 'Icon links must respect the deployment base path.');
$before = glob($directory . '/storage/*');
foreach ([[128, 128], [1024, 512]] as [$width, $height]) {
    $path = $directory . '/bad-size.png'; $image = imagecreatetruecolor($width, $height); imagepng($image, $path);
    [$status, $invalid] = mediaRequest($app, '/api/v1/admin/general', ['defaultTitle' => 'Must not change'],
        ['favicon' => new \Slim\Psr7\UploadedFile($path, 'icon.png', 'image/png', filesize($path))], $csrf);
    authCheck($status === 422 && $invalid['error']['code'] === 'invalid_favicon' && isset($invalid['error']['fields']['favicon'])
        && glob($directory . '/storage/*') === $before, 'Invalid size/aspect ratio must preserve all old files and identify the field.');
}
$legacy = new Media('image', true); $legacy->complete();
file_put_contents($storage->path($legacy->id(), 'png'), file_get_contents($storage->path($media['id'], 'png')));
file_put_contents($storage->path($legacy->id(), 'webp'), 'legacy');
$manager->persist($legacy); $manager->flush();
authCheck(count(FaviconSet::links($legacy->toArray())) === 1 && !$legacy->toArray()['faviconSet'], 'Legacy favicons must not advertise missing new variants.');
authCheck($app->handle((new ServerRequestFactory())->createServerRequest('GET', '/media/' . $legacy->id() . '/icon'))->getStatusCode() === 200
    && $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/media/' . $legacy->id() . '/ico'))->getStatusCode() === 404, 'Legacy icons must remain available without pretending to have a full set.');
$storage->remove($legacy->id()); $manager->remove($legacy); $manager->flush();
