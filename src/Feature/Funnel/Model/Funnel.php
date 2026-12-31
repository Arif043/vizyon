<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * What the diagram of a funnel keeps beside its download offer: where the steps lie, the sources that are counted
 * on their own, and steps that are not connected yet. Texts, next step and e-mail series stay with the offer.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_funnels')]
final class Funnel
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $offerId;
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
    /** The automation of the newsletter service: {automation, mails: [id]}; null without that step. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $reach = null;

    /** A funnel belongs to exactly one download offer. */
    public function __construct(string $offerId)
    {
        $this->offerId = $offerId;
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

    /** Returns the tracked links. @return list<array{id: string, title: string, target: string}> */
    public function links(): array { return $this->links ?? []; }
    /** Returns the automation and its assigned e-mails, or null without that step. */
    public function reach(): ?array { return $this->reach; }
    /** Returns the id of the offer. */
    public function offerId(): string { return $this->offerId; }
    /** Returns the position per step id. */
    public function layout(): array { return $this->layout; }
    /** Returns the sources counted on their own. @return list<array{id: string, kind: string, title: string, target: string}> */
    public function sources(): array { return $this->sources; }
    /** Returns the unconnected e-mails, whether an unconnected goal exists and the goal's title. */
    public function loose(): array { return ['mails' => [], 'goal' => false, 'goalTitle' => '', ...$this->loose]; }
}
