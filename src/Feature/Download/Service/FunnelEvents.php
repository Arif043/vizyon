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
        $this->counter->count($offer->id(), $offer->hookId($origin['hook']), 'welcomeClicks', null, $this->sources->match($offer->id(), $origin));
    }

    /** Counts one view for the source the visitor came through; Without a hook link the view counts for the standard hook. Stores no visitor data. */
    public function view(string $id, mixed $input, string $address): void
    {
        $offer = $this->public->offer($id);
        if (!$this->limiter->view($address)) return;
        $origin = LeadOrigin::read($input);
        // Content pages used as another step (also the bridge page of a hook and its way on) count for their own step.
        $step = ['welcome' => 'welcomeViews', 'thanks' => 'thanksViews', 'bridge' => 'bridgeViews', 'bridge-click' => 'bridgeClicks', 'apply' => 'applicationViews', 'prepare' => 'prepareViews', 'order' => 'orderViews'][is_array($input) && is_string($input['step'] ?? null) ? $input['step'] : ''] ?? 'views';
        $this->counter->count($offer->id(), $offer->hookId($origin['hook']), $step, null, $this->sources->match($offer->id(), $origin));
    }
}
