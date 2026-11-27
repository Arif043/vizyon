<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Service;

use Closure;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\General\Model\RobotsInput;
use Vizyon\Feature\Website\Service\SitemapService;

/** Resolves one crawler policy for all website languages without writing files. */
final class RobotsService
{
    /**
     * Reuses CMS persistence; public requests use its read-only database connection.
     * @param ?Closure(): SitemapService $sitemap resolved lazily, so editing needs no website routing
     */
    public function __construct(private GeneralService $general, private array $settings, private ?Closure $sitemap = null) {}

    /** Exposes editable text, the automatic sitemap line and the sitemap status for the editor. */
    public function read(): array
    {
        $saved = $this->general->get()->robotsTxt();
        return ['content' => $saved ?? $this->defaults(), 'usingDefault' => $saved === null,
            'defaultContent' => $this->defaults(), 'url' => $this->settings['base_path'] . '/robots.txt', 'sitemap' => $this->status()];
    }

    /** Public text: the saved rules plus `Sitemap:` whenever a sitemap exists and none is written yet. */
    public function published(): string
    {
        $content = $this->general->get()->robotsTxt() ?? $this->defaults();
        $url = $this->sitemap === null ? null : ($this->sitemap)()->url();
        if ($url === null || preg_match('/^\s*sitemap\s*:/im', $content)) return $content;
        return ($content === '' ? '' : rtrim($content, "\n") . "\n\n") . "Sitemap: {$url}\n";
    }

    /** Writes only after validation and service-level administrator authorization. */
    public function save(User $actor, RobotsInput $input): array
    {
        $this->general->saveRobots($actor, $input->content);
        return $this->read();
    }

    /** Default rules; the sitemap line is added on delivery, see published(). */
    public function defaults(): string
    {
        $base = $this->settings['base_path'];
        return "User-agent: *\nDisallow: {$base}/admin\nDisallow: {$base}/api\n";
    }

    private function status(): ?array
    {
        if ($this->sitemap === null) return null;
        $sitemap = ($this->sitemap)()->build();
        return ['available' => $sitemap['available'], 'reason' => $sitemap['reason'], 'url' => $sitemap['url'], 'count' => count($sitemap['urls'])];
    }
}
