<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Blog\Controller\BlogController;
use Vizyon\Feature\Blog\Service\BlogService;
use Vizyon\Feature\Blog\Service\PublishedBlog;
use Vizyon\Feature\Blog\Service\BlogPaths;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Feature\Content\Service\SectionMedia;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(PublishedBlog::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class]);
    $container->addShared(BlogPaths::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class, 'website.pages']);
    $container->addShared(BlogService::class)->addArguments([EntityManagerInterface::class, ContentService::class, SectionMedia::class, MediaCleanup::class, BlogPaths::class]);
    $container->addShared(BlogController::class)->addArguments([AuthService::class, BlogService::class, JsonResponder::class]);
};
