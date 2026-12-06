<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Combines weekly hours with dated exceptions into the open periods of one day, in minutes after midnight. */
final class OpeningDay
{
    /**
     * Closed whole days win; extra openings are added, partial closings are cut out.
     * @param list<array{int, int}> $weekly
     * @param list<array{string, ?int, ?int}> $overrides kind, start, end
     * @return list<array{int, int}>
     */
    public static function windows(array $weekly, array $overrides): array
    {
        $open = $weekly; $closed = [];
        foreach ($overrides as [$kind, $start, $end]) {
            if ($kind === OpeningOverride::CLOSED && $start === null) return [];
            if ($kind === OpeningOverride::OPEN) $open[] = [$start, $end]; else $closed[] = [$start, $end];
        }
        $windows = self::merge($open);
        foreach ($closed as $cut) $windows = self::cut($windows, $cut);
        return $windows;
    }

    /** @param list<array{int, int}> $periods */
    private static function merge(array $periods): array
    {
        usort($periods, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($periods as [$start, $end]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $start <= $merged[$last][1]) $merged[$last][1] = max($merged[$last][1], $end);
            else $merged[] = [$start, $end];
        }
        return $merged;
    }

    /** @param list<array{int, int}> $windows */
    private static function cut(array $windows, array $cut): array
    {
        $result = [];
        foreach ($windows as [$start, $end]) {
            if ($cut[1] <= $start || $cut[0] >= $end) { $result[] = [$start, $end]; continue; }
            if ($cut[0] > $start) $result[] = [$start, $cut[0]];
            if ($cut[1] < $end) $result[] = [$cut[1], $end];
        }
        return $result;
    }
}
