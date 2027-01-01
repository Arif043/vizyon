<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelSetup, FunnelPlan, FunnelTarget};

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
     * Per funnel id: {out, in}, each a list of {id, name, via, views, requests, confirmations, handovers}. `via` names
     * the ways set up now ("goal", "welcome", "after"); numbers of a way that was removed since stay with an empty list.
     * @param list<Funnel> $funnels
     */
    public function of(array $funnels, array $loaded): array
    {
        $names = []; $ways = [];
        foreach ($funnels as $funnel) $names[$funnel->id()] = $funnel->title();
        foreach ($funnels as $funnel) {
            foreach ($this->targets($funnel) as $via => $to) if (isset($names[$to])) $ways[$funnel->id()][$to]['via'][] = $via;
            foreach ($loaded['days'][$funnel->id()] ?? [] as $row) {
                if (!isset($names[$row['origin']]) || $row['origin'] === $funnel->id()) continue;
                foreach (self::COUNTS as $count) $ways[$row['origin']][$funnel->id()][$count] = ($ways[$row['origin']][$funnel->id()][$count] ?? 0) + (int) $row[$count];
            }
        }
        return $this->both($ways, $names);
    }

    /** @return array<string, string> the funnels a funnel contacts to, by way. */
    public function targets(Funnel $funnel): array
    {
        $view = $funnel->view(); $plan = $this->manager->find(FunnelSetup::class, $funnel->id())?->plan() ?? FunnelPlan::EMPTY;
        return array_filter(['goal' => FunnelTarget::funnelId($view['nextStep']['url']), 'welcome' => FunnelTarget::funnelId($view['welcome']['url']),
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
