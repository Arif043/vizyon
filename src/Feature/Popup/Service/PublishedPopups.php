<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Popup\Model\PopupCampaign;

/** Resolves at most one currently eligible, explicitly approved popup without exposing drafts. */
final class PublishedPopups
{
    /** Receives trusted definitions and enabled website locales through DI. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog, private GeneralService $general) {}
    /** Evaluates windows on each public read; callers may inject an instant for deterministic tests. */
    public function forPage(string $pageKey, string $locale, ?DateTimeImmutable $now = null): ?array
    {
        $catalog = $this->catalog->read();
        if (!$catalog['popups'] || !isset($catalog['pages'][$pageKey])) return null;
        if (!in_array($locale, $this->general->get()->presentation()['languages'], true)) return null;
        $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('UTC'));
        foreach ($this->manager->getRepository(PopupCampaign::class)->active($locale, $now) as $item) {
            $snapshot = $item->publication(); $definition = $catalog['popups'][$item->template()] ?? null;
            if (!$definition || $definition['elements'] !== $snapshot['definitions']) continue;
            if ($snapshot['pageKeys'] !== [] && !in_array($pageKey, $snapshot['pageKeys'], true)) continue;
            return $this->document($item, $snapshot);
        }
        return null;
    }
    private function document(PopupCampaign $item, array $snapshot): array
    {
        $ids = SectionDefaults::mediaIds($snapshot['elements']); $media = [];
        foreach ($item->media() as $file) if (isset($ids[$file->id()]) && $file->ready()) $media[] = $file->toArray();
        return ['id' => $item->view(new DateTimeImmutable('now'))['id'], 'label' => $snapshot['label'], 'elements' => (object) $snapshot['elements'],
            'definitions' => (object) $snapshot['definitions'], 'media' => $media, 'delay' => $snapshot['delay'], 'endsAt' => $snapshot['endsAt']];
    }
}
