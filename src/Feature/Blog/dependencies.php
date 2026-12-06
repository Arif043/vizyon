<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Blog\Controller\BlogController;
use Vizyon\Feature\Blog\Model\{BlogComment, BlogCommentRepository, BlogPost, BlogPostRepository};
use Vizyon\Feature\Blog\Controller\BlogOverviewController;
use Vizyon\Feature\Blog\Service\BlogOverview;
use Vizyon\Feature\Blog\Service\PostScope;
use Vizyon\Feature\Blog\Service\BlogService;
use Vizyon\Feature\Blog\Service\PublishedBlog;
use Vizyon\Feature\Blog\Service\BlogPaths;
use Vizyon\Feature\Blog\Service\{CommentService, CommentScope, CommentRateLimiter};
use Vizyon\Feature\Blog\Controller\CommentController;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Feature\Content\Service\SectionMedia;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(BlogPostRepository::class,
        fn () => $container->get(EntityManagerInterface::class)->getRepository(BlogPost::class));
    $container->addShared(BlogCommentRepository::class,
        fn () => $container->get(EntityManagerInterface::class)->getRepository(BlogComment::class));
    $container->addShared(PostScope::class)->addArgument(BlogPostRepository::class);
    $container->addShared(CommentRateLimiter::class, fn () => new CommentRateLimiter($container->get('settings')['comment_limits_directory']));
    $container->addShared(CommentScope::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class, GeneralService::class]);
    $container->addShared(CommentService::class)->addArguments([EntityManagerInterface::class, CommentScope::class, CommentRateLimiter::class]);
    $container->addShared(CommentController::class)->addArguments([AuthService::class, CommentService::class, JsonResponder::class, \Vizyon\Shared\Http\ClientAddress::class, PostScope::class]);
    $container->addShared(PublishedBlog::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class]);
    $container->addShared(BlogPaths::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class, 'website.pages']);
    $container->addShared(BlogService::class)->addArguments([EntityManagerInterface::class, ContentService::class, SectionMedia::class, MediaCleanup::class, BlogPaths::class]);
    $container->addShared(BlogController::class)->addArguments([AuthService::class, BlogService::class, JsonResponder::class, PostScope::class]);
    $container->addShared(BlogOverview::class)->addArguments([ContentService::class, BlogPostRepository::class, BlogCommentRepository::class]);
    $container->addShared(BlogOverviewController::class)->addArguments([AuthService::class, BlogOverview::class, JsonResponder::class]);
};
