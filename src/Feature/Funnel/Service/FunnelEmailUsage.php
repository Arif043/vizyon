<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Email\Service\EmailUsage;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelSetup};

/** Which funnels refer to an e-mail, in their series or among the drafts beside it. */
final class FunnelEmailUsage implements EmailUsage
{
    /** Receives persistence. */
    public function __construct(private EntityManagerInterface $manager) {}

    /** @return array<string, list<array{id: string, name: string, draft: bool}>> per e-mail id the funnels using it. */
    public function all(): array
    {
        $funnels = []; $usage = [];
        foreach ($this->manager->getRepository(Funnel::class)->findBy([], ['title' => 'ASC']) as $funnel) {
            $funnels[$funnel->id()] = $funnel->title();
            foreach ($funnel->seriesEmails() as $id) $usage[$id][$funnel->id()] = ['id' => $funnel->id(), 'name' => $funnel->title(), 'draft' => false];
        }
        foreach ($this->manager->getRepository(FunnelSetup::class)->findAll() as $setup) {
            $name = $funnels[$setup->funnelId()] ?? null;
            if ($name === null) continue;
            foreach (array_column($setup->loose()['mails'], 'email') as $id) $usage[$id][$setup->funnelId()] ??= ['id' => $setup->funnelId(), 'name' => $name, 'draft' => true];
        }
        return array_map(array_values(...), $usage);
    }
}
