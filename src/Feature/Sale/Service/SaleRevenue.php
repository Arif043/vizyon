<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Model\{Revenue, RevenueQuery};
use Vizyon\Feature\Funnel\Service\RevenueSource;

/** Paid orders are the real revenue of a sales funnel; a customer is one paid order of the form, refunds are taken off. */
final class SaleRevenue implements RevenueSource
{
    /** Receives persistence and the numbers of the orders. */
    public function __construct(private EntityManagerInterface $manager, private SaleNumbers $numbers) {}

    /** Returns one row per source and hook of a sales funnel, or null for other funnels. */
    public function revenue(RevenueQuery $query): ?Revenue
    {
        if (!$this->manager->find(DownloadOffer::class, $query->offerId)?->isSale()) return null;
        $rows = [];
        foreach ($this->numbers->paid($query->offerId, $query->from, $query->to) as $order) {
            $source = $query->source($order['origin']); $hook = $query->hook($order['hook']); $key = "$source|$hook";
            $rows[$key] ??= ['source' => $source, 'hook' => $hook, 'customers' => 0.0, 'revenue' => 0];
            if ($order['kind'] === 'main' && $order['refunded'] < $order['cents']) $rows[$key]['customers']++;
            $rows[$key]['revenue'] += $order['cents'] - $order['refunded'];
        }
        return new Revenue(array_values($rows), false);
    }
}
