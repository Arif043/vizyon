<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Vizyon\Feature\Localization\Model\WebsitePath;
use Vizyon\Feature\Localization\Service\WebsiteRouter;
use Closure;
use InvalidArgumentException;

/** Connects published frontend definitions to the shared language router. */
final class WebsiteService
{
    private ?WebsiteRouter $router = null;

    /** Lazy providers keep an unconfigured website independent of database availability. */
    public function __construct(private array $pages, private Closure $createRouter,
        private Closure $readGeneral, private string $basePath)
    {
        foreach ($pages as $page) {
            if (!is_string($page['template'] ?? null)
                || !preg_match('~\Awebsite/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\z~', $page['template'])) {
                throw new InvalidArgumentException('Expected a trusted website template name without a file extension.');
            }
        }
    }

    /** Returns null for infrastructure and unknown/unsafe paths, never a CMS fallback. */
    public function resolve(string $path): ?array
    {
        if ($this->pages === [] || WebsitePath::reserved($path)) return null;
        $this->router = ($this->createRouter)($this->pages);
        try { return $this->router->resolve($path); }
        catch (InvalidArgumentException) { return null; }
    }

    /** Supplies only the selected public page and general website settings to its template. */
    public function page(array $match): array
    {
        $general = ($this->readGeneral)();
        return ['template' => $this->pages[$match['pageKey']]['template'], 'data' => [
            'pageKey' => $match['pageKey'], 'locale' => $match['locale'],
            'basePath' => $this->basePath, 'general' => $general,
            'headTags' => $general['headTags'], 'websiteRouter' => $this->router,
            'routingSettings' => $this->router->configuration(),
        ]];
    }
}
