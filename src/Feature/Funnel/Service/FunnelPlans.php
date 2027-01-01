<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelPlan, FunnelTarget};

/** Checks the funnels a funnel leads to, on its buttons and after its series, and lists the ones to choose from. */
final class FunnelPlans
{
    /** Receives persistence and the pages of the funnels. */
    public function __construct(private EntityManagerInterface $manager, private FunnelPages $pages) {}

    /** @return list<array{id: string, name: string, locale: string, published: bool, page: bool}> */
    public function choices(array $offers): array
    {
        return array_map(fn (DownloadOffer $offer) => ['id' => $offer->id(), 'name' => $offer->title(), 'locale' => $offer->locale(),
            'published' => $offer->published(), 'page' => $this->pages->entryPath($offer) !== ''], $offers);
    }

    /** Reads step and "Danach"; problems are noted under "ladder.<field>", "after.<field>", "goal.url" and "welcome.url". */
    public function read(DownloadOffer $offer, Funnel $funnel, mixed $input, array $urls, array &$errors): array
    {
        $stored = $funnel->plan();
        $plan = FunnelPlan::read($input, $stored, $errors);
        if ($plan['kind'] === FunnelPlan::FUNNEL && $plan['funnel'] !== '' && $plan['funnel'] !== $stored['funnel']) $this->after($offer, $plan['funnel'], $errors);
        foreach ($urls as $field => [$url, $before]) {
            $id = FunnelTarget::offerId($url);
            if ($id !== '' && $url !== $before && ($problem = $this->button($offer, $id)) !== '') $errors[$field] = $problem;
        }
        return $plan;
    }

    private function button(DownloadOffer $offer, string $id): string
    {
        $target = $this->target($offer, $id);
        if ($target === null) return 'Bitte einen anderen Funnel derselben Sprache wählen.';
        return $this->pages->entryPath($target) === '' ? "Der Funnel „{$target->title()}“ hat noch keine Eintragungsseite." : '';
    }

    /** The chain of "Danach" must not lead back to the funnel itself. */
    private function after(DownloadOffer $offer, string $id, array &$errors): void
    {
        if ($this->target($offer, $id) === null) { $errors['after.funnel'] = 'Bitte einen anderen Funnel derselben Sprache wählen.'; return; }
        for ($seen = []; $id !== '' && !isset($seen[$id]); $id = ($next['kind'] ?? '') === FunnelPlan::FUNNEL ? $next['funnel'] : '') {
            if ($id === $offer->id()) { $errors['after.funnel'] = 'Das ergäbe einen Kreis: Dieser Funnel führt danach wieder hierher.'; return; }
            $seen[$id] = true; $next = $this->manager->find(Funnel::class, $id)?->plan() ?? [];
        }
    }

    private function target(DownloadOffer $offer, string $id): ?DownloadOffer
    {
        $target = $id === $offer->id() ? null : $this->manager->find(DownloadOffer::class, $id);
        return $target !== null && $target->requiresEmail() && $target->locale() === $offer->locale() ? $target : null;
    }
}
