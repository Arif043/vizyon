<?php

declare(strict_types=1);

use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Slim\Psr7\Factory\ServerRequestFactory;

$cleanup = $container->get(MediaCleanup::class);
$current = $manager->find(Media::class, $media['id']);
$cleanup->schedule($current);
$cleanup->purge($current);
authCheck($current->ready() && is_file($storage->path($current->id(), 'webp')), 'Still referenced media must never be deleted.');
$before = glob($directory . '/storage/*');
$invalidPath = $directory . '/truncated.png';
fixtureImage($invalidPath);
file_put_contents($invalidPath, substr(file_get_contents($invalidPath), 0, 33));
$count = $manager->getRepository(Media::class)->count([]);
[$status] = mediaRequest($app, '/api/v1/admin/general', ['defaultTitle' => 'Must not save'],
    ['favicon' => new \Slim\Psr7\UploadedFile($invalidPath, 'bad.png', 'image/png', filesize($invalidPath))], $csrf);
authCheck($status === 422 && glob($directory . '/storage/*') === $before
    && $manager->getRepository(Media::class)->count([]) === $count,
    'Failed optimization must leave neither originals, outputs nor metadata.');
authCheck($manager->find(\Vizyon\Feature\General\Model\WebsiteSettings::class, 1)->titleFor(null) === 'Website Titel',
    'Failed optimization must preserve the previous title and icon.');
[$status] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Website Titel'], $csrf);
authCheck($status === 200 && glob($directory . '/storage/*') === $before, 'Saving only a title must preserve the icon.');
$oldId = $media['id'];
[$status, $body] = mediaRequest($app, '/api/v1/admin/general', ['defaultTitle' => 'Website Titel'],
    ['favicon' => fixtureImage($directory . '/replacement.png')], $csrf);
$media = $body['data']['favicon'];
authCheck($status === 200 && $media['id'] !== $oldId, 'Replacing the icon must publish a new optimized media ID.');
authCheck($manager->find(Media::class, $oldId) === null, 'Replaced icon metadata must be deleted.');
foreach (['source', 'webp', 'png', 'mp4'] as $extension) {
    authCheck(!file_exists($storage->path($oldId, $extension)), 'Replaced icon files must all be deleted.');
}
$response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/media/' . $oldId . '/icon'));
authCheck($response->getStatusCode() === 404, 'A replaced media URL must no longer be served.');
authCheck(!file_exists($storage->path($media['id'], 'source')), 'The replacement must not retain its original.');

// Resume a deletion interrupted after its first file was removed.
$obsolete = new Media('image', true);
$obsolete->delete();
file_put_contents($storage->path($obsolete->id(), 'png'), 'obsolete derivative');
file_put_contents($storage->path($obsolete->id(), 'mp4') . '.' . str_repeat('a', 16) . '.part.mp4', 'partial');
$manager->persist($obsolete);
$manager->flush();
authCheck($container->get(\Vizyon\Feature\Media\Service\MediaWorker::class)->tick(), 'Worker must resume persisted deletions.');
authCheck($manager->find(Media::class, $obsolete->id()) === null
    && !file_exists($storage->path($obsolete->id(), 'png'))
    && glob($storage->path($obsolete->id(), 'mp4') . '.*.part.mp4') === [], 'Deletion recovery must remove remaining files and metadata.');
