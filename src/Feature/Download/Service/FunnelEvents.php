<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Vizyon\Feature\Download\Model\LeadOrigin;
use Vizyon\Feature\Funnel\Service\FunnelSources;

/** Counts how often the form of a published offer was seen on the website: the first step of the funnel; also clicks right after signing up. */
final class FunnelEvents
{
    /** Receives the published offers, the per-address budget, the counter and the sources of the funnels. */
    public function __construct(private PublicDownloads $public, private DownloadRateLimiter $limiter, private FunnelCounter $counter, private FunnelSources $sources) {}

    /** Counts a click on the offer shown after signing up, with the same anonymous source rule as views. */
    public function welcome(string $id, mixed $input, string $address): void
    {
        $offer = $this->public->offer($id);
        if ($offer->welcome() === null || !$this->limiter->view($address)) return;
        $origin = LeadOrigin::read($input);
        $this->counter->count($offer->id(), $offer->tested() ? $origin['variant'] : '', 'welcomeClicks', null, $this->sources->match($offer->id(), $origin));
    }

    /** Counts one view for the source the visitor came through; `variant` counts only while the page runs a split test. Stores no visitor data. */
    public function view(string $id, mixed $input, string $address): void
    {
        $offer = $this->public->offer($id);
        if (!$this->limiter->view($address)) return;
        $origin = LeadOrigin::read($input);
        $this->counter->count($offer->id(), $offer->tested() ? $origin['variant'] : '', 'views', null, $this->sources->match($offer->id(), $origin));
    }
}
