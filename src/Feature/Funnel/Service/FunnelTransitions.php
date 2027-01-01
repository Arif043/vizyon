<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelPlan, FunnelTarget};

/**
 * The ways from one funnel to another: the goal, the offer after signing up and what follows the series. Their
 * numbers are those of the target's daily counters whose origin is the funnel before.
 */
final class FunnelTransitions
{
    private const COUNTS = ['views', 'requests', 'confirmations', 'handovers'];

    /** Receives persistence. */
    public function __construct(private EntityManagerInterface $manager) {}

    /**
     * Per offer id: {out, in}, each a list of {id, name, via, views, requests, confirmations, handovers}. `via` names
     * the ways set up now ("goal", "welcome", "after"); numbers of a way that was removed since stay with an empty list.
     * @param list<DownloadOffer> $offers
     */
    public function of(array $offers, array $loaded): array
    {
        $names = []; $ways = [];
        foreach ($offers as $offer) $names[$offer->id()] = $offer->title();
        foreach ($offers as $offer) {
            foreach ($this->targets($offer) as $via => $to) if (isset($names[$to])) $ways[$offer->id()][$to]['via'][] = $via;
            foreach ($loaded['days'][$offer->id()] ?? [] as $row) {
                if (!isset($names[$row['origin']]) || $row['origin'] === $offer->id()) continue;
                foreach (self::COUNTS as $count) $ways[$row['origin']][$offer->id()][$count] = ($ways[$row['origin']][$offer->id()][$count] ?? 0) + (int) $row[$count];
            }
        }
        return $this->both($ways, $names);
    }

    /** @return array<string, string> the funnels a funnel leads to, by way. */
    public function targets(DownloadOffer $offer): array
    {
        $view = $offer->view(); $plan = $this->manager->find(Funnel::class, $offer->id())?->plan() ?? FunnelPlan::EMPTY;
        return array_filter(['goal' => FunnelTarget::offerId($view['nextStep']['url']), 'welcome' => FunnelTarget::offerId($view['welcome']['url']),
            'after' => $plan['kind'] === FunnelPlan::FUNNEL ? $plan['funnel'] : '']);
    }

    private function both(array $ways, array $names): array
    {
        $result = array_fill_keys(array_keys($names), ['out' => [], 'in' => []]);
        $entry = static fn (string $id, array $way) => ['id' => $id, 'name' => $names[$id], 'via' => $way['via'] ?? [],
            ...array_fill_keys(self::COUNTS, 0), ...array_intersect_key($way, array_flip(self::COUNTS))];
        foreach ($ways as $from => $targets) {
            foreach ($targets as $to => $way) { $result[$from]['out'][] = $entry($to, $way); $result[$to]['in'][] = $entry($from, $way); }
        }
        return $result;
    }
}
