<?php

declare(strict_types=1);

use Vizyon\Feature\Media\Controller\MediaController;
use Vizyon\Feature\Media\Service\{FaviconOptimizer, ImageOptimizer, MediaCleanup, MediaService, MediaStorage, MediaWorker, UploadValidator, VideoOptimizer};
use Vizyon\Shared\Http\{FileResponder, JsonResponder};
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(MediaStorage::class, fn () => new MediaStorage($container->get('settings')['media_directory']));
    $container->addShared(UploadValidator::class);
    $container->addShared(FaviconOptimizer::class)->addArgument(MediaStorage::class);
    $container->addShared(ImageOptimizer::class)->addArguments([MediaStorage::class, FaviconOptimizer::class]);
    $container->addShared(VideoOptimizer::class, fn () => new VideoOptimizer($container->get(MediaStorage::class), $container->get('settings')['ffmpeg_binary']));
    $container->addShared(MediaService::class)->addArguments([EntityManagerInterface::class, MediaStorage::class, UploadValidator::class, ImageOptimizer::class]);
    $container->addShared(MediaCleanup::class)->addArguments([EntityManagerInterface::class, MediaStorage::class]);
    $container->addShared(MediaWorker::class)->addArguments([EntityManagerInterface::class, VideoOptimizer::class, MediaStorage::class, MediaCleanup::class]);
    $container->addShared(FileResponder::class);
    $container->addShared(MediaController::class)->addArguments([MediaService::class, JsonResponder::class, FileResponder::class, 'settings']);
};
