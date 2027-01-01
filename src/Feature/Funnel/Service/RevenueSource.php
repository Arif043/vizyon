<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\{Revenue, RevenueQuery};

/**
 * Tells how many customers and how much revenue a funnel brought in a period, per source and hook. A funnel type
 * with real orders registers one with the container tag "funnel.revenue"; without one the numbers are estimated.
 */
interface RevenueSource
{
    /** Returns the customers and revenue, or null when this source does not know the funnel. */
    public function revenue(RevenueQuery $query): ?Revenue;
}
