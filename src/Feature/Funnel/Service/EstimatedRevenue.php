<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\{Revenue, RevenueQuery};

/** Without real orders: customers are reached goals times the close rate, revenue is customers times their value. */
final class EstimatedRevenue implements RevenueSource
{
    /** Always answers; unknown while value or rate are missing. */
    public function revenue(RevenueQuery $query): Revenue
    {
        if ($query->value === null || $query->rate === null) return new Revenue([], true, false);
        $rows = [];
        foreach ($query->goals as $source => $hooks) {
            foreach ($hooks as $hook => $goals) {
                $customers = $goals * $query->rate / 100;
                $rows[] = ['source' => (string) $source, 'hook' => (string) $hook, 'customers' => $customers, 'revenue' => (int) round($customers * $query->value)];
            }
        }
        return new Revenue($rows, true);
    }
}
