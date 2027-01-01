<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use Vizyon\Feature\Funnel\Model\{Revenue, RevenueQuery};
use Vizyon\Feature\Funnel\Service\RevenueSource;

/** Won applications with an order value are the real revenue of an application funnel. */
final class ApplicationRevenue implements RevenueSource
{
    /** Receives the numbers of the applications. */
    public function __construct(private ApplicationStats $stats) {}

    /** Returns one row per source and hook, or null while nothing is won with a value, so the estimate applies. */
    public function revenue(RevenueQuery $query): ?Revenue
    {
        $rows = [];
        foreach ($this->stats->won($query->funnelId, $query->from, $query->to) as $won) {
            if ($won['value'] === null) continue;
            $source = $query->source($won['origin']); $hook = $query->hook($won['hook']); $key = "$source|$hook";
            $rows[$key] ??= ['source' => $source, 'hook' => $hook, 'customers' => 0.0, 'revenue' => 0];
            $rows[$key]['customers']++; $rows[$key]['revenue'] += $won['value'];
        }
        return $rows === [] ? null : new Revenue(array_values($rows), false);
    }
}
