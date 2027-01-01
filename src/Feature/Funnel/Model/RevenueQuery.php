<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/** What a revenue source is asked: one funnel, a period of UTC days and the ids its rows may carry. */
final class RevenueQuery
{
    /**
     * `$goals` is the number of reached goals per source and hook ({source: {hook: count}}), `$value` the value of
     * one customer in cents and `$rate` the percent of goals that become customers; both null while not entered.
     */
    public function __construct(public readonly string $funnelId, public readonly string $from, public readonly string $to,
        public readonly array $sourceIds, public readonly array $hookIds, public readonly array $goals,
        public readonly ?int $value, public readonly ?float $rate) {}

    /** The id a source counts as: removed and unknown sources are "other". */
    public function source(string $id): string
    {
        return in_array($id, $this->sourceIds, true) ? $id : 'other';
    }

    /** The id a hook counts as: removed and unknown hooks are the first one. */
    public function hook(string $id): string
    {
        return in_array($id, $this->hookIds, true) ? $id : ($this->hookIds[0] ?? '');
    }
}
