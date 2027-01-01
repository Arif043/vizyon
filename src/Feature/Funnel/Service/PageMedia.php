<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Throwable;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelPage};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaCleanup;

/** Keeps the media a funnel owns in step with what its pages still use. */
final class PageMedia
{
    public function __construct(private EntityManagerInterface $manager, private MediaCleanup $cleanup) {}

    /** Media ids the pages of a funnel refer to, deviations included. */
    public static function used(array $pages): array
    {
        return SectionDefaults::mediaIds(array_map(static fn (FunnelPage $page): array => [$page->values(), $page->variants()], $pages));
    }

    /**
     * Commits uploads with the funnel inside the caller's transaction; the pages must already hold their new values.
     *
     * @param list<FunnelPage> $pages
     * @param list<Media> $added
     * @return list<Media> the media no page uses anymore
     */
    public function store(Funnel $funnel, array $pages, array $added = []): array
    {
        foreach ($added as $item) $this->manager->persist($item);
        $freed = $funnel->ownPageMedia(self::used($pages), $added);
        $this->manager->flush();
        foreach ($freed as $item) $this->cleanup->schedule($item);
        $this->manager->flush();
        return $freed;
    }

    /** Deletes freed files; a failure stays retryable for the media worker. @param list<Media> $freed */
    public function purge(array $freed): void
    {
        foreach ($freed as $item) {
            try { $this->cleanup->purge($item); } catch (Throwable $error) { error_log('Funnel media cleanup: ' . $error->getMessage()); }
        }
    }

    /** Media as templates and the dashboard need them for previews. */
    public static function view(Funnel $funnel, ?array $used = null): array
    {
        $media = [];
        foreach ($funnel->pageMedia() as $item) if ($used === null || (isset($used[$item->id()]) && $item->ready())) $media[] = $item->toArray();
        return $media;
    }
}
