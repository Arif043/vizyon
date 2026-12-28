<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/**
 * The arithmetic of the funnel report: conversion rate per step, the weakest step and the reading of a split test.
 * The opt-in benchmark of 20 % is the one DotCom Secrets names for lead funnels; the other two are rules of thumb.
 */
final class FunnelMath
{
    /** Percentages a step should reach, and the smallest number of people before a step is judged. */
    public const BENCHMARKS = ['optin' => 20, 'confirmation' => 60, 'nextStep' => 10];
    public const SAMPLE = 30;
    /** Form views each variant needs before a split test is read. */
    public const TEST_VIEWS = 100;

    /** Share of people who took each step, in percent with one decimal; null while nobody reached the step before. */
    public static function rates(array $totals): array
    {
        $rate = static fn (int $part, int $whole): ?float => $whole > 0 ? round(min($part, $whole) / $whole * 100, 1) : null;
        return ['optin' => $rate($totals['requests'], $totals['views']), 'confirmation' => $rate($totals['confirmations'], $totals['requests']),
            'nextStep' => $rate($totals['nextSteps'], $totals['confirmations']), 'booking' => $rate($totals['bookings'], $totals['confirmations'])];
    }

    /** The first step, from the front of the funnel, that stays under its benchmark with enough people; null when none does. */
    public static function bottleneck(array $totals, bool $hasNextStep): ?string
    {
        $rates = self::rates($totals);
        $steps = ['optin' => $totals['views'], 'confirmation' => $totals['requests'], ...($hasNextStep ? ['nextStep' => $totals['confirmations']] : [])];
        foreach ($steps as $step => $people) {
            if ($people >= self::SAMPLE && $rates[$step] !== null && $rates[$step] < self::BENCHMARKS[$step]) return $step;
        }
        return null;
    }

    /** Compares the opt-in rates of both variants: who leads, whether enough people saw each and whether the gap is beyond chance. */
    public static function test(array $a, array $b): array
    {
        $rate = static fn (array $side): ?float => $side['views'] > 0 ? round(min($side['requests'], $side['views']) / $side['views'] * 100, 1) : null;
        $enough = min($a['views'], $b['views']) >= self::TEST_VIEWS; [$rateA, $rateB] = [$rate($a), $rate($b)];
        $leader = $rateA === null || $rateB === null || $rateA === $rateB ? null : ($rateA > $rateB ? 'a' : 'b');
        return ['a' => [...$a, 'rate' => $rateA], 'b' => [...$b, 'rate' => $rateB], 'leader' => $leader, 'enough' => $enough,
            'significant' => $enough && self::significant($a, $b)];
    }

    /** Two-sided test of two proportions at the 95 % level. */
    private static function significant(array $a, array $b): bool
    {
        $pa = min($a['requests'], $a['views']) / $a['views']; $pb = min($b['requests'], $b['views']) / $b['views'];
        $pool = (min($a['requests'], $a['views']) + min($b['requests'], $b['views'])) / ($a['views'] + $b['views']);
        $error = sqrt($pool * (1 - $pool) * (1 / $a['views'] + 1 / $b['views']));
        return $error > 0 && abs($pa - $pb) / $error >= 1.96;
    }
}
