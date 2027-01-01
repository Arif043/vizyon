<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use DateTimeImmutable;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Model\{EconomicsMath, Funnel, Revenue, RevenueQuery};

/**
 * Cost and revenue of one funnel for the period of the view: as a whole, per source and per hook. Each cost entry
 * counts with the share of its days that lie in the period.
 */
final class FunnelEconomics
{
    public const CURRENCY = 'EUR';

    /** @param list<RevenueSource> $sources real revenue first; the estimate answers when none does. */
    public function __construct(private array $sources = [], private EstimatedRevenue $estimate = new EstimatedRevenue()) {}

    /** Settings, cost entries and the numbers of the period; `$loaded` comes from FunnelStats::load(). */
    public function of(DownloadOffer $offer, ?Funnel $funnel, array $loaded): array
    {
        $stored = $funnel?->economics() ?? Funnel::NO_ECONOMICS;
        $sourceIds = array_column($funnel?->sources() ?? [], 'id'); $hookIds = array_column($offer->hooks(), 'id');
        $keys = new RevenueQuery($offer->id(), $loaded['from'], $loaded['to'], $sourceIds, $hookIds, [], $stored['value'], $stored['rate']);
        $counts = $this->counts($loaded['days'][$offer->id()] ?? [], $keys, $stored['basis']);
        $goals = array_map(static fn (array $hooks) => array_map(static fn (array $numbers) => $numbers['goals'], $hooks), $counts);
        $query = new RevenueQuery($offer->id(), $loaded['from'], $loaded['to'], $sourceIds, $hookIds, $goals, $stored['value'], $stored['rate']);
        $revenue = $this->revenue($query);
        $costs = array_map(fn (array $cost) => [...$cost, 'source' => $cost['source'] === '' ? '' : $keys->source($cost['source']),
            'hook' => $cost['hook'] === '' ? '' : $keys->hook($cost['hook']), 'share' => $this->share($cost, $loaded)], $stored['costs']);
        return ['currency' => self::CURRENCY, 'revision' => $stored['revision'], 'estimated' => $revenue->estimated,
            'settings' => ['basis' => $stored['basis'], 'value' => $stored['value'] === null ? null : $stored['value'] / 100, 'rate' => $stored['rate']],
            'costs' => array_map(static fn (array $cost) => [...array_diff_key($cost, ['share' => 1]), 'amount' => $cost['amount'] / 100], $costs),
            'summary' => $this->row($costs, $counts, $revenue),
            'sources' => $this->rows(['other', ...$sourceIds], fn (string $id) => $this->row($costs, $counts, $revenue, $id)),
            'hooks' => $this->rows($hookIds, fn (string $id) => $this->row($costs, $counts, $revenue, null, $id))];
    }

    private function rows(array $ids, callable $row): object
    {
        return (object) array_combine($ids, array_map($row, $ids));
    }

    private function row(array $costs, array $counts, Revenue $revenue, ?string $source = null, ?string $hook = null): array
    {
        $cost = 0.0;
        foreach ($costs as $entry) if (($source === null || $entry['source'] === $source) && ($hook === null || $entry['hook'] === $hook)) $cost += $entry['share'];
        $sum = ['contacts' => 0, 'confirmed' => 0, 'goals' => 0];
        foreach ($counts as $origin => $hooks) {
            foreach ($hooks as $id => $numbers) {
                if (($source !== null && $origin !== $source) || ($hook !== null && $id !== $hook)) continue;
                foreach ($sum as $key => $value) $sum[$key] = $value + $numbers[$key];
            }
        }
        [$customers, $cents] = $revenue->sum($source, $hook);
        return EconomicsMath::row($cost, $sum, $customers, $cents, $revenue->known);
    }

    /** Contacts, confirmed contacts and reached goals per source and hook. */
    private function counts(array $days, RevenueQuery $keys, string $basis): array
    {
        $counts = [];
        foreach ($days as $day) {
            $source = $keys->source($day['origin']); $hook = $keys->hook($day['hook']);
            $numbers = $counts[$source][$hook] ?? ['contacts' => 0, 'confirmed' => 0, 'goals' => 0];
            $counts[$source][$hook] = ['contacts' => $numbers['contacts'] + $day['requests'], 'confirmed' => $numbers['confirmed'] + $day['confirmations'],
                'goals' => $numbers['goals'] + $day[$basis === 'click' ? 'nextSteps' : 'bookings']];
        }
        return $counts;
    }

    private function revenue(RevenueQuery $query): Revenue
    {
        foreach ($this->sources as $source) if (($found = $source->revenue($query)) !== null) return $found;
        return $this->estimate->revenue($query);
    }

    /** The cents of a cost entry that fall into the period. */
    private function share(array $cost, array $loaded): float
    {
        $days = static fn (string $from, string $to): int => (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days + 1;
        [$from, $to] = [max($cost['from'], $loaded['from']), min($cost['to'], $loaded['to'])];
        return $from > $to ? 0.0 : $cost['amount'] * $days($from, $to) / $days($cost['from'], $cost['to']);
    }
}
