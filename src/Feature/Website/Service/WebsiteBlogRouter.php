<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Vizyon\Feature\Blog\Model\BlogDefinition;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\WebsiteRouter;

/** Resolves one post segment beneath a known topic, reusing the file-backed language policy. */
final class WebsiteBlogRouter
{
    /** Receives the published-only content reader, not an administrative draft service. */
    public function __construct(private ContentCatalog $catalog, private \Closure $readPost) {}
    /** Called only after exact configured pages have had priority. */
    public function resolve(WebsiteRouter $router, string $path): ?array
    {
        $trimmed = rtrim($path, '/'); $slash = strrpos($trimmed, '/');
        if ($slash === false || $trimmed === '') return null;
        $parent = $router->resolve(substr($trimmed, 0, $slash) ?: '/');
        if ($parent === null) return null;
        $definition = $this->catalog->read()['pages'][$parent['pageKey']] ?? null;
        if ($definition === null || BlogDefinition::forPage($parent['pageKey'], $definition) === null) return null;
        $post = ($this->readPost)($parent['pageKey'], $parent['locale'], substr($trimmed, $slash + 1));
        if ($post === null) return null;
        $canonical = $router->postUrl($parent['pageKey'], $post['slug'], $parent['locale']);
        return [...$parent, 'blogPost' => $post, 'canonicalPath' => $canonical,
            'redirectStatus' => $path === $canonical ? null : 301];
    }
}
