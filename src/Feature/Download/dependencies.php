<?php

declare(strict_types=1);

use League\Container\Container;
use Vizyon\Feature\Download\Controller\FreeDownloadController;
use Vizyon\Feature\Download\Middleware\VisitorHeaders;
use Vizyon\Feature\Download\Service\{DownloadFiles, FreeDownloads};

return static function (Container $container): void {
    $container->addShared(DownloadFiles::class, fn () => new DownloadFiles($container->get('settings')['download_directory']));
    $container->addShared(VisitorHeaders::class);
    // FreeDownloads is registered by the feature that offers the files.
    $container->addShared(FreeDownloadController::class)->addArgument(FreeDownloads::class);
};
