<?php

declare(strict_types=1);

namespace Website\Feature\Preview\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Content\Service\ContentCatalog;

/** Reads drafts for this explicitly local demonstration, never a publishing API. */
final class PreviewService
{
    /** Keeps persistence and schema interpretation out of templates. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog,
        private ElementView $elements, private array $settings) {}

    /** Reads one locale's saved values without creating or changing any content. */
    public function page(string $key, string $locale): array
    {
        $pages = $this->catalog->read()['pages'];
        $draft = $this->manager->getRepository(PageDraft::class)->find(PageDraft::identity($key, $locale));
        $media = [];
        foreach ($draft?->media() ?? [] as $item) $media[$item->id()] = $item->toArray($this->settings['base_path']);
        $sections = [];
        foreach ($pages[$key]['sections'] as $id => $section) {
            $sections[$id] = ['label' => $section['label'],
                'elements' => $this->elements->build($section['elements'], $draft?->sections()[$id] ?? [], $media)];
        }
        return ['title' => $draft?->values()['title'] ?? '', 'seo' => $draft?->values()['seo'] ?? [],
            'pageLabel' => $pages[$key]['label'], 'navigation' => $pages, 'sections' => $sections];
    }
}
