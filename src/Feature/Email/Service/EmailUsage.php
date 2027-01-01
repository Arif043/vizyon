<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Model\Funnel;

/** Which funnels refer to an e-mail, in their series or among the drafts beside it. */
final class EmailUsage
{
    /** Receives persistence. */
    public function __construct(private EntityManagerInterface $manager) {}

    /** @return array<string, list<array{id: string, name: string, draft: bool}>> per e-mail id the funnels using it. */
    public function all(): array
    {
        $offers = []; $usage = [];
        foreach ($this->manager->getRepository(DownloadOffer::class)->findBy([], ['title' => 'ASC']) as $offer) {
            $offers[$offer->id()] = $offer->title();
            foreach ($offer->seriesEmails() as $id) $usage[$id][$offer->id()] = ['id' => $offer->id(), 'name' => $offer->title(), 'draft' => false];
        }
        foreach ($this->manager->getRepository(Funnel::class)->findAll() as $funnel) {
            $name = $offers[$funnel->offerId()] ?? null;
            if ($name === null) continue;
            foreach (array_column($funnel->loose()['mails'], 'email') as $id) $usage[$id][$funnel->offerId()] ??= ['id' => $funnel->offerId(), 'name' => $name, 'draft' => true];
        }
        return array_map(array_values(...), $usage);
    }
}
