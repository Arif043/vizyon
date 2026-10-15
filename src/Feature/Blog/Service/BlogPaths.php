<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Blog\Model\{BlogPost, BlogPostPath, PostSlug};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Model\WebsitePath;
use Vizyon\Feature\General\Model\{PresentationSettings, WebsiteLanguages};
use Vizyon\Shared\Http\ApiException;

/** Allocates title-derived slugs while publication holds the installation write lock. */
final class BlogPaths
{
    /** Receives the same database and configured page namespaces as the publisher. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog, private array $websitePages = []) {}
    /** Reserves a unique name; historical names remain owned by their original post. */
    public function reserve(BlogPost $post, array $page): string
    {
        $base = PostSlug::fromTitle($post->toArray()['title']);
        $pages = array_replace($this->catalog->read()['pages'], $this->websitePages);
        for ($number = 1; $number <= 10000; $number++) {
            $slug = PostSlug::candidate($base, $number);
            if (self::blocked($pages, $page['key'], $page['locale'], $slug)) continue;
            $identity = ['pageKey' => $page['key'], 'locale' => $page['locale'], 'slug' => $slug];
            $reserved = $this->manager->find(BlogPostPath::class, $identity);
            if ($reserved !== null && $reserved->post()->toArray()['id'] !== $post->toArray()['id']) continue;
            if ($reserved === null) $this->manager->persist(new BlogPostPath($page['key'], $page['locale'], $slug, $post));
            return $slug;
        }
        throw new ApiException(409, 'blog_slug_unavailable', 'Für diesen Titel konnte keine freie URL vergeben werden. Bitte den Titel anpassen.');
    }
    /** Keeps configured child pages and infrastructure ahead of dynamic posts. */
    public static function blocked(array $pages, string $key, string $locale, string $slug): bool
    {
        $page = $pages[$key] ?? []; $parent = $page['paths'][$locale] ?? $page['path'] ?? '/';
        $path = rtrim($parent, '/') . '/' . $slug;
        if ($parent === '/' && in_array($slug, array_column(WebsiteLanguages::policy(['language' => 'de-DE',
            'languages' => array_keys(PresentationSettings::options()['language'])])['languages'], 'prefix'), true)) return true;
        if (WebsitePath::reserved($path) || $path === '/sitemap.xml') return true;
        foreach ($pages as $candidate) if (rtrim($candidate['paths'][$locale] ?? $candidate['path'] ?? '', '/') === $path) return true;
        return false;
    }
    /** Removes managed reservations with their post, including before a second ORM flush. */
    public function forget(BlogPost $post): void
    {
        foreach ($this->manager->getRepository(BlogPostPath::class)->findBy(['post' => $post]) as $path) $this->manager->remove($path);
    }
}
