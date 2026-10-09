<?php

declare(strict_types=1);

use Vizyon\Feature\Media\Service\MediaStorage;
use Vizyon\Feature\Media\Service\MediaWorker;
use Vizyon\Feature\Media\Model\Media;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;

$ffmpeg = $container->get('settings')['ffmpeg_binary'];
authCheck(is_executable($ffmpeg), 'Video tests require the configured FFmpeg binary.');
$videoPath = $directory . '/fixture.mp4';
$process = proc_open([$ffmpeg, '-nostdin', '-loglevel', 'error', '-f', 'lavfi', '-i', 'testsrc2=size=320x240:rate=24',
    '-t', '1', '-c:v', 'libx264', '-crf', '0', '-threads', '1', $videoPath], [], $pipes);
authCheck(proc_close($process) === 0, 'Could not generate video fixture.');
$originalSize = filesize($videoPath);
[$status, $body] = mediaRequest($app, '/api/v1/admin/media', [],
    ['file' => new UploadedFile($videoPath, 'video.mp4', 'video/mp4', $originalSize)], $csrf);
authCheck($status === 202 && $body['data']['url'] === null, 'Video uploads must return quickly without publishing originals.');
$id = $body['data']['id'];
authCheck(is_file($storage->path($id, 'source')), 'Queued videos need a temporary processing input, not an original archive.');
$response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/media/' . $id . '/file'));
authCheck($response->getStatusCode() === 404, 'Queued videos must not be publicly accessible.');
$lock = $container->get(MediaStorage::class)->workerLock();
$worker = $container->get(MediaWorker::class);
$worker->recover();
authCheck($worker->tick(), 'Worker must consume queued videos.');
flock($lock, LOCK_UN);
fclose($lock);
[$status, $body] = authRequest($app, 'GET', '/api/v1/admin/media/' . $id);
authCheck($status === 200 && $body['data']['status'] === 'ready', 'Video encoder must successfully finish.');
$optimized = $storage->path($id, 'mp4');
authCheck(filesize($optimized) < $originalSize, 'Video fixture must be compressed.');
authCheck((new finfo(FILEINFO_MIME_TYPE))->file($optimized) === 'video/mp4', 'Output must be an MP4 container.');
authCheck(!file_exists($storage->path($id, 'source')), 'Ready videos must not retain an original.');
$response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', $body['data']['url'])->withHeader('Range', 'bytes=999999999-'));
authCheck($response->getStatusCode() === 416, 'Invalid media ranges must return 416.');

$interrupted = new Media('video');
$interrupted->start();
copy($optimized, $storage->path($interrupted->id(), 'source'));
$part = $storage->path($interrupted->id(), 'mp4') . '.' . str_repeat('a', 16) . '.part.mp4';
file_put_contents($part, 'interrupted encoder output');
$manager->persist($interrupted);
$manager->flush();
$worker->recover();
authCheck(!file_exists($part), 'Recovery must remove interrupted encoder staging.');
authCheck($worker->tick(), 'Interrupted jobs must resume after restart.');
[, $body] = authRequest($app, 'GET', '/api/v1/admin/media/' . $interrupted->id());
authCheck($body['data']['status'] === 'ready', 'Recovered videos must complete.');
authCheck(!file_exists($storage->path($interrupted->id(), 'source')), 'Recovered videos must discard temporary originals.');
// A durable optimization checkpoint survives crashes before or after input deletion.
foreach ([true, false] as $sourcePresent) {
    $checkpoint = new Media('video');
    $checkpoint->optimized();
    copy($optimized, $storage->path($checkpoint->id(), 'mp4'));
    if ($sourcePresent) copy($optimized, $storage->path($checkpoint->id(), 'source'));
    $manager->persist($checkpoint);
    $manager->flush();
    authCheck($worker->tick(), 'Worker must finish checkpointed optimizations without re-encoding.');
    $saved = $manager->find(Media::class, $checkpoint->id());
    authCheck($saved->ready() && !file_exists($storage->path($saved->id(), 'source')), 'Checkpoint recovery must publish only after input deletion.');
}
$broken = new Media('video');
file_put_contents($storage->path($broken->id(), 'source'), 'broken video');
$manager->persist($broken);
$manager->flush();
authCheck($worker->tick(), 'Worker must handle failed jobs without stopping.');
[, $body] = authRequest($app, 'GET', '/api/v1/admin/media/' . $broken->id());
authCheck($body['data']['status'] === 'failed' && $body['data']['url'] === null, 'Failed encoding must never publish the original.');
authCheck(!file_exists($storage->path($broken->id(), 'source'))
    && !file_exists($storage->path($broken->id(), 'mp4')), 'Failed encoding must discard originals and partial results.');
$exhausted = new Media('video');
for ($attempt = 0; $attempt < 3; $attempt++) $exhausted->start();
file_put_contents($storage->path($exhausted->id(), 'source'), 'abandoned input');
$manager->persist($exhausted);
$manager->flush();
$worker->recover();
authCheck($exhausted->status() === 'failed' && !file_exists($storage->path($exhausted->id(), 'source')),
    'Exhausted recovery attempts must permanently discard the temporary original.');
