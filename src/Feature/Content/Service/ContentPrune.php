<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\{PageDraft, StoredElements};

/**
 * Removes stored page section values whose element was removed from config/cms.json. Saving such a section is refused
 * until then (content_config_changed). Pages and sections no longer in the config stay untouched.
 */
final class ContentPrune
{
    /** Receives the entity manager and the current content configuration. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog) {}

    /**
     * Lists what would be removed; with $apply the cleaned values are saved in one transaction.
     * @return array{removed: list<string>, kept: list<string>}
     */
    public function run(bool $apply): array
    {
        $pages = $this->catalog->read()['pages'];
        $report = ['removed' => [], 'kept' => []];
        $work = function () use ($pages, $apply, &$report): void {
            foreach ($this->manager->getRepository(PageDraft::class)->findAll() as $draft) $this->draft($draft, $pages[$draft->pageKey()] ?? null, $apply, $report);
            if ($apply) $this->manager->flush();
        };
        $apply ? $this->manager->wrapInTransaction($work) : $work();
        return $report;
    }
    private function draft(PageDraft $draft, ?array $page, bool $apply, array &$report): void
    {
        if ($page === null) return;
        $elements = new StoredElements();
        $id = PageDraft::identity($draft->pageKey(), $draft->locale());
        $sections = $this->sections($elements, $page, $draft->sections(), $id);
        $published = $this->sections($elements, $page, $draft->publication()['sections'] ?? [], "$id (öffentlich)");
        $report['removed'] = [...$report['removed'], ...$elements->removed()];
        $report['kept'] = [...$report['kept'], ...$elements->kept()];
        if ($apply && $elements->removed() !== []) $draft->prune($sections, $published);
    }
    private function sections(StoredElements $elements, array $page, array $sections, string $path): array
    {
        foreach ($sections as $key => $values) {
            $definitions = $page['sections'][$key]['elements'] ?? null;
            if ($definitions !== null && is_array($values)) $sections[$key] = $elements->prune($definitions, $values, "$path.$key");
        }
        return $sections;
    }
}
