<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelSetup, FunnelPlan, FunnelTarget};

/** Checks the funnels a funnel contacts to, on its buttons and after its series, and lists the ones to choose from. */
final class FunnelPlans
{
    /** Receives persistence and the pages of the funnels. */
    public function __construct(private EntityManagerInterface $manager, private FunnelPages $pages) {}

    /** @return list<array{id: string, name: string, locale: string, published: bool, page: bool}> */
    public function choices(array $funnels): array
    {
        return array_map(fn (Funnel $funnel) => ['id' => $funnel->id(), 'name' => $funnel->title(), 'locale' => $funnel->locale(),
            'published' => $funnel->published(), 'page' => $this->pages->entryPath($funnel) !== ''], $funnels);
    }

    /** Reads step and "Danach"; problems are noted under "ladder.<field>", "after.<field>", "goal.url" and "welcome.url". */
    public function read(Funnel $funnel, FunnelSetup $setup, mixed $input, array $urls, array &$errors): array
    {
        $stored = $setup->plan();
        $plan = FunnelPlan::read($input, $stored, $errors);
        if ($plan['kind'] === FunnelPlan::FUNNEL && $plan['funnel'] !== '' && $plan['funnel'] !== $stored['funnel']) $this->after($funnel, $plan['funnel'], $errors);
        foreach ($urls as $field => [$url, $before]) {
            $id = FunnelTarget::funnelId($url);
            if ($id !== '' && $url !== $before && ($problem = $this->button($funnel, $id)) !== '') $errors[$field] = $problem;
        }
        return $plan;
    }

    private function button(Funnel $funnel, string $id): string
    {
        $target = $this->target($funnel, $id);
        if ($target === null) return 'Bitte einen anderen Funnel derselben Sprache wählen.';
        return $this->pages->entryPath($target) === '' ? "Der Funnel „{$target->title()}“ hat noch keine Eintragungsseite." : '';
    }

    /** The chain of "Danach" must not lead back to the funnel itself. */
    private function after(Funnel $funnel, string $id, array &$errors): void
    {
        if ($this->target($funnel, $id) === null) { $errors['after.funnel'] = 'Bitte einen anderen Funnel derselben Sprache wählen.'; return; }
        for ($seen = []; $id !== '' && !isset($seen[$id]); $id = ($next['kind'] ?? '') === FunnelPlan::FUNNEL ? $next['funnel'] : '') {
            if ($id === $funnel->id()) { $errors['after.funnel'] = 'Das ergäbe einen Kreis: Dieser Funnel führt danach wieder hierher.'; return; }
            $seen[$id] = true; $next = $this->manager->find(FunnelSetup::class, $id)?->plan() ?? [];
        }
    }

    private function target(Funnel $funnel, string $id): ?Funnel
    {
        $target = $id === $funnel->id() ? null : $this->manager->find(Funnel::class, $id);
        return $target !== null && $target->requiresEmail() && $target->locale() === $funnel->locale() ? $target : null;
    }
}
