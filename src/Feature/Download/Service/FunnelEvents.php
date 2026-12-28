<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

/** Counts how often the form of a published offer was seen on the website: the first step of the funnel. */
final class FunnelEvents
{
    /** Receives the published offers, the per-address budget and the counter. */
    public function __construct(private PublicDownloads $public, private DownloadRateLimiter $limiter, private FunnelCounter $counter) {}

    /** Counts one view; `variant` counts only while the offer's page runs a split test. Stores no visitor data. */
    public function view(string $id, mixed $input, string $address): void
    {
        $offer = $this->public->offer($id);
        if (!$this->limiter->view($address)) return;
        $variant = is_array($input) ? ($input['variant'] ?? '') : '';
        $this->counter->count($offer->id(), $offer->tested() && in_array($variant, ['a', 'b'], true) ? $variant : '', 'views');
    }
}
