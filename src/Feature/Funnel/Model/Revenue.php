<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/** Customers and revenue of a funnel in a period. */
final class Revenue
{
    /**
     * `$rows` are {source, hook, customers: float, revenue: int cents}. `$estimated` marks numbers that are not real
     * orders; `$known` is false while nothing can be said about the value of a customer.
     */
    public function __construct(public readonly array $rows, public readonly bool $estimated, public readonly bool $known = true) {}

    /** Customers and cents of the rows that match a source and/or hook; null matches all. @return array{float, int} */
    public function sum(?string $source = null, ?string $hook = null): array
    {
        $customers = 0.0; $revenue = 0;
        foreach ($this->rows as $row) {
            if (($source !== null && $row['source'] !== $source) || ($hook !== null && $row['hook'] !== $hook)) continue;
            $customers += $row['customers']; $revenue += $row['revenue'];
        }
        return [$customers, $revenue];
    }
}
