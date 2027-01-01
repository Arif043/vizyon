<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/**
 * Does a funnel pay for itself? DotCom Secrets compares the advertising cost per customer (CPA) with the revenue per
 * customer (AOV) and expects a request of a phone funnel to cost under 100.
 */
final class EconomicsMath
{
    /** Cost per request that a phone funnel should stay under, in cents. */
    public const REQUEST_LIMIT = 10000;
    /** Reached goals, or confirmed contacts, before a verdict is given. */
    public const GOALS = 5;
    public const CONFIRMED = 30;

    /**
     * Cost per step and verdict: "pays", "loses", "few" (not enough data), "nocost" or "novalue".
     * Money is given in cents and returned in the currency unit. @param array{contacts: int, confirmed: int, goals: int} $counts
     */
    public static function row(float $cost, array $counts, float $customers, int $revenue, bool $known): array
    {
        $per = static fn (float $part, float $whole): ?float => $whole > 0 && $part > 0 ? round($part / $whole / 100, 2) : null;
        $each = static fn (int|float $people): ?float => $cost > 0 && $people > 0 ? round($cost / $people / 100, 2) : null;
        return ['cost' => round($cost / 100, 2), ...$counts, 'customers' => round($customers, 1), 'revenue' => round($revenue / 100, 2),
            'perContact' => $each($counts['contacts']), 'perConfirmed' => $each($counts['confirmed']), 'perGoal' => $each($counts['goals']),
            'cpa' => $each($customers), 'aov' => $per($revenue, $customers), 'verdict' => self::verdict($cost, $counts, $customers, $revenue, $known),
            'goalOk' => self::goalOk($cost, $counts['goals'])];
    }

    private static function verdict(float $cost, array $counts, float $customers, int $revenue, bool $known): string
    {
        if ($cost <= 0) return 'nocost';
        if (!$known) return 'novalue';
        if ($counts['goals'] < self::GOALS && $counts['confirmed'] < self::CONFIRMED) return 'few';
        return $customers > 0 && $cost < $revenue ? 'pays' : 'loses';
    }

    /** Whether a request costs under the limit; null while nothing can be said. */
    private static function goalOk(float $cost, int $goals): ?bool
    {
        if ($cost <= 0) return null;
        if ($goals > 0) return $cost / $goals < self::REQUEST_LIMIT;
        return $cost < self::REQUEST_LIMIT ? null : false;
    }
}
