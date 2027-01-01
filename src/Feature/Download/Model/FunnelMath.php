<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/**
 * The arithmetic of the funnel report: conversion rate per step and the weakest step.
 * The opt-in benchmark of 20 % is the one DotCom Secrets names for lead funnels; the other two are rules of thumb.
 */
final class FunnelMath
{
    /** Percentages a step should reach, and the smallest number of people before a step is judged. */
    public const BENCHMARKS = ['optin' => 20, 'confirmation' => 60, 'nextStep' => 10];
    public const SAMPLE = 30;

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
}
