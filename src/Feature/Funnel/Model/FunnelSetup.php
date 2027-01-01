<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * What the diagram of a funnel keeps beside the funnel itself: where the steps lie, the sources that are counted
 * on their own, and steps that are not connected yet. Texts, next step and e-mail series stay with the funnel (Funnel).
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_funnel_setups')]
final class FunnelSetup
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $funnelId;
    /** Position per step id: {x, y}. */
    #[ORM\Column(type: 'json')]
    private array $layout = [];
    /** Sources counted on their own: {id, kind: "page"|"link", title, target}. */
    #[ORM\Column(type: 'json')]
    private array $sources = [];
    /** Steps without a connection: {mails: [{day, subject, body}], goal: bool, goalTitle: string}. */
    #[ORM\Column(type: 'json')]
    private array $loose = [];

    /** Tracked links for e-mails: {id, title, target}. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $links = null;
    /** The automation of the newsletter service: {automation}; null without that step. Older rows may carry `mails`. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $reach = null;

    /** Value of a customer and what was spent: {basis, value, rate, costs, revision}; money in cents. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $economics = null;

    /** Step on the value ladder and what follows the e-mail series (FunnelPlan). */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $plan = null;

    public const NO_ECONOMICS = ['basis' => 'booking', 'value' => null, 'rate' => null, 'costs' => [], 'revision' => 0];

    /** The setup belongs to exactly one funnel. */
    public function __construct(string $funnelId)
    {
        $this->funnelId = $funnelId;
    }

    /** Replaces positions, sources and unconnected steps with validated values. */
    public function store(array $layout, array $sources, array $loose): void
    {
        $this->layout = $layout; $this->sources = array_values($sources); $this->loose = $loose;
    }

    /** Replaces the tracked links and the automation with validated values. */
    public function track(array $links, ?array $reach): void
    {
        $this->links = array_values($links); $this->reach = $reach;
    }

    /** Replaces value and costs with validated values and counts the change. */
    public function spend(array $economics): void
    {
        $this->economics = [...$economics, 'revision' => $this->economics()['revision'] + 1];
    }

    /** Replaces the step on the ladder and what follows the series with validated values. */
    public function arrange(array $plan): void { $this->plan = $plan; }

    /** Returns stage, price and what follows the series. */
    public function plan(): array { return [...FunnelPlan::EMPTY, ...$this->plan ?? []]; }

    /** Returns value, rate, basis and cost entries. */
    public function economics(): array { return [...self::NO_ECONOMICS, ...$this->economics ?? []]; }

    /** Returns the tracked links. @return list<array{id: string, title: string, target: string}> */
    public function links(): array { return $this->links ?? []; }
    /** Returns the chosen automation, or null without that step. */
    public function reach(): ?array { return $this->reach; }
    /** Returns the id of the funnel. */
    public function funnelId(): string { return $this->funnelId; }
    /** Returns the position per step id. */
    public function layout(): array { return $this->layout; }
    /** Returns the sources counted on their own. @return list<array{id: string, kind: string, title: string, target: string}> */
    public function sources(): array { return $this->sources; }
    /** Returns the unconnected e-mails, whether an unconnected goal exists and the goal's title. */
    public function loose(): array { return ['mails' => [], 'goal' => false, 'goalTitle' => '', ...$this->loose]; }
}
