<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Feature\Popup\Model\CampaignInput;

/** Keeps draft/live media owned until their last retained reference disappears. */
final class CampaignMedia
{
    /** Receives existing transaction-safe persistence and deletion services. */
    public function __construct(private EntityManagerInterface $manager, private MediaCleanup $cleanup) {}
    /** Attaches optimized entities only after validation has succeeded. */
    public function references(array $values, array $prepared): array
    {
        $items = []; $refs = [];
        foreach ($prepared as $item) { $this->manager->persist($item); $items[$item->id()] = $item; }
        foreach (SectionDefaults::mediaIds($values) as $id) {
            $item = $items[$id] ?? $this->manager->find(Media::class, $id);
            if (!$item?->ready()) throw CampaignInput::conflict();
            $refs[$id] = $item;
        }
        return $refs;
    }
    /** Schedules reference-safe removal inside the content transaction. */
    public function schedule(array $previous): void { foreach ($previous as $item) $this->cleanup->schedule($item); }
    /** Failed filesystem cleanup remains retryable without undoing an accepted campaign. */
    public function purge(array $previous): void
    {
        foreach ($previous as $item) {
            try { $this->cleanup->purge($item); } catch (\Throwable $error) { error_log('Popup media cleanup: ' . $error->getMessage()); }
        }
    }
}
