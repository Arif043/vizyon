<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\General\Model\RobotsInput;

/** Resolves one crawler policy for all website languages without writing files. */
final class RobotsService
{
    /** Reuses CMS persistence; public requests use its read-only database connection. */
    public function __construct(private GeneralService $general, private array $settings) {}

    /** Exposes editable text separately from general head metadata. */
    public function read(): array
    {
        $saved = $this->general->get()->robotsTxt();
        return ['content' => $saved ?? $this->defaults(), 'usingDefault' => $saved === null,
            'defaultContent' => $this->defaults(), 'url' => $this->settings['base_path'] . '/robots.txt'];
    }

    /** Writes only after validation and service-level administrator authorization. */
    public function save(User $actor, RobotsInput $input): array
    {
        $this->general->saveRobots($actor, $input->content);
        return $this->read();
    }

    /** Avoids untrusted request Host headers when advertising the optional sitemap. */
    public function defaults(): string
    {
        $base = $this->settings['base_path'];
        $text = "User-agent: *\nDisallow: {$base}/admin\nDisallow: {$base}/api\n";
        $origin = $this->settings['website_origin'];
        return $text . ($origin === '' ? '' : "\nSitemap: {$origin}{$base}/sitemap.xml\n");
    }
}
