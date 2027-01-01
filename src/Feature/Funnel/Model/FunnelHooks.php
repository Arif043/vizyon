<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Media\Model\Media;

/** The hooks of a funnel (Hooks), how visitors without a hook link are spread over them, and the media of its pages. */
trait FunnelHooks
{
    /** The ordered hooks; the first is the standard hook. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $hooks = null;
    /** True when visitors without a hook link see a random hook. */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $hookRandom = false;

    /**
     * Images and videos used by the pages of the funnel, deviations included.
     *
     * @var Collection<int, Media>
     */
    #[ORM\ManyToMany(targetEntity: Media::class)]
    #[ORM\JoinTable(name: 'cms_funnel_media')]
    #[ORM\JoinColumn(name: 'funnel_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'media_id', referencedColumnName: 'id')]
    private Collection $pageMedia;

    /** The media owned by the pages. @return list<Media> */
    public function pageMedia(): array { return array_values($this->pageMedia->toArray()); }

    /**
     * Adds new uploads and drops what no page refers to anymore.
     *
     * @param array<string, string> $used media ids the pages refer to
     * @param list<Media> $added
     * @return list<Media> the dropped media
     */
    public function ownPageMedia(array $used, array $added = []): array
    {
        foreach ($added as $item) if (!$this->pageMedia->contains($item)) $this->pageMedia->add($item);
        $dropped = array_values(array_filter($this->pageMedia(), static fn (Media $item): bool => !isset($used[$item->id()])));
        foreach ($dropped as $item) $this->pageMedia->removeElement($item);
        return $dropped;
    }

    /** Returns at least the standard hook. @return list<array{id: string, name: string, channelText: string, temperature: string, bridge: bool}> */
    public function hooks(): array
    {
        $hooks = $this->hooks ?? [['id' => '00000000', 'name' => 'Standard']];
        return array_map(static fn (array $hook): array => [...Hooks::OUTSIDE, ...$hook], $hooks);
    }

    /** True when visitors without a hook link are spread over all hooks. */
    public function hookRandom(): bool { return $this->hookRandom; }

    /** Returns the hook with this id, else the standard hook. */
    public function hook(string $id): array { return Hooks::find($this->hooks(), $id); }

    /** The id a visit or contact counts for: the given hook if it exists, else the standard hook. */
    public function hookId(string $id): string { return $this->hook($id)['id']; }

    /** Applies validated hooks; what is not sent stays. */
    private function applyHooks(array $values): void
    {
        $hooks = $values['hooks'] ?? $this->hooks ?? [Hooks::create('Standard')];
        $stored = array_column($this->hooks ?? [], null, 'id');
        $this->hooks = array_map(static fn (array $hook): array => [...Hooks::OUTSIDE, ...($stored[$hook['id']] ?? []), ...$hook], $hooks);
        $this->hookRandom = $values['hookRandom'] ?? $this->hookRandom;
    }
}
