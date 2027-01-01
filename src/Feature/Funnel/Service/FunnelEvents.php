<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\ContactOrigin;

/** Counts how often the form of a published funnel was seen on the website: the first step of the funnel; also clicks right after signing up. */
final class FunnelEvents
{
    /** Receives the published funnels, the per-address budget, the counter and the sources of the funnels. */
    public function __construct(private PublicFunnels $public, private VisitorLimiter $limiter, private FunnelCounter $counter, private FunnelSources $sources) {}

    /** Counts a click on the funnel shown after signing up, with the same anonymous source rule as views. */
    public function welcome(string $id, mixed $input, string $address): void
    {
        $funnel = $this->public->funnel($id);
        if ($funnel->welcome() === null || !$this->limiter->view($address)) return;
        $origin = ContactOrigin::read($input);
        $this->counter->count($funnel->id(), $funnel->hookId($origin['hook']), 'welcomeClicks', null, $this->sources->match($funnel->id(), $origin));
    }

    /** Counts one view for the source the visitor came through; Without a hook link the view counts for the standard hook. Stores no visitor data. */
    public function view(string $id, mixed $input, string $address): void
    {
        $funnel = $this->public->funnel($id);
        if (!$this->limiter->view($address)) return;
        $origin = ContactOrigin::read($input);
        // Content pages used as another step (also the bridge page of a hook and its way on) count for their own step.
        $step = ['welcome' => 'welcomeViews', 'thanks' => 'thanksViews', 'bridge' => 'bridgeViews', 'bridge-click' => 'bridgeClicks', 'apply' => 'applicationViews', 'prepare' => 'prepareViews', 'order' => 'orderViews'][is_array($input) && is_string($input['step'] ?? null) ? $input['step'] : ''] ?? 'views';
        $this->counter->count($funnel->id(), $funnel->hookId($origin['hook']), $step, null, $this->sources->match($funnel->id(), $origin));
    }
}
