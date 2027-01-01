<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Doctrine\ORM\Mapping as ORM;

/** The hooks of a download offer (Hooks) and how visitors without a hook link are spread over them. */
trait DownloadOfferHooks
{
    /** The ordered hooks; the first is the standard hook, whose texts are mirrored into the page. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $hooks = null;
    /** True when visitors of the own page without a hook link see a random hook. */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $hookRandom = false;

    /** Returns at least the standard hook. @return list<array{id: string, name: string, heading: string, intro: string, channelText: string, temperature: string, bridge: string}> */
    public function hooks(): array
    {
        $hooks = $this->hooks ?? [['id' => '00000000', 'name' => 'Standard', 'heading' => $this->page['heading'] ?? '', 'intro' => $this->page['intro'] ?? '']];
        return array_map(static fn (array $hook): array => [...Hooks::OUTSIDE, ...$hook], $hooks);
    }

    /** True when visitors without a hook link are spread over all hooks. */
    public function hookRandom(): bool { return $this->hookRandom; }

    /** Returns the hook with this id, else the standard hook. */
    public function hook(string $id): array { return Hooks::find($this->hooks(), $id); }

    /** The id a visit or contact counts for: the given hook if it exists, else the standard hook. */
    public function hookId(string $id): string { return $this->hook($id)['id']; }

    /** Applies validated hooks, or else the texts of the page to the standard hook; what is not sent stays. */
    private function applyHooks(array $values): void
    {
        $hooks = $values['hooks'] ?? $this->hooks ?? [Hooks::create('Standard')];
        if (($values['hooks'] ?? null) === null && ($values['page'] ?? null) !== null) {
            [$hooks[0]['heading'], $hooks[0]['intro']] = [$values['page']['heading'], $values['page']['intro']];
        }
        $stored = array_column($this->hooks ?? [], null, 'id');
        $this->hooks = array_map(static fn (array $hook): array => [...Hooks::OUTSIDE, ...($stored[$hook['id']] ?? []), ...$hook], $hooks);
        $this->hookRandom = $values['hookRandom'] ?? $this->hookRandom;
        $this->page = [...($this->page ?? OfferPageInput::empty()), 'heading' => $hooks[0]['heading'], 'intro' => $hooks[0]['intro']];
    }
}
