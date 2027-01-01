<?php

declare(strict_types=1);

namespace Vizyon\Feature\Website\Service;

use Closure;

/** Finds the template of a funnel page and the extra data of its station. */
final class FunnelTemplateData
{
    /**
     * @param list<string> $directories website templates first, then those of the CMS
     * @param ?Closure(array, array): array $station extra data of a station by funnel page view and query
     */
    public function __construct(private array $directories, private string $assets = '/assets/vizyon', private ?Closure $station = null) {}

    /** Path of the CMS assets below the base path. */
    public function assets(): string { return $this->assets; }

    /** "website/funnel/<template>", or the built-in template of the station while the website has no file for it. */
    public function template(array $page): string
    {
        foreach ($this->directories as $directory) {
            if (is_file("{$directory}/website/funnel/{$page['template']}.php")) return "website/funnel/{$page['template']}";
        }
        $station = in_array($page['role'], ['upsell', 'downsell'], true) ? 'offer' : $page['role'];
        return "website/funnel/{$station}";
    }

    /** What the station block needs beyond the page, such as an order form. */
    public function station(array $page, array $query): array
    {
        return $this->station === null ? [] : ($this->station)($page, $query);
    }

    /** The station block every template includes: `require $funnelStation;`. */
    public function block(): string
    {
        return end($this->directories) . '/website/funnel/_station.php';
    }
}
