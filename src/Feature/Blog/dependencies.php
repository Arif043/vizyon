<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Blog\Controller\BlogController;
use Vizyon\Feature\Blog\Service\BlogService;
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Feature\Content\Service\SectionMedia;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(BlogService::class)->addArguments([EntityManagerInterface::class, ContentService::class, SectionMedia::class, MediaCleanup::class]);
    $container->addShared(BlogController::class)->addArguments([AuthService::class, BlogService::class, JsonResponder::class]);
};
