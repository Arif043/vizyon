<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Media\Model\Media;
use Doctrine\ORM\EntityManagerInterface;

/** Coordinates durable, reference-safe deletion across ORM metadata and private files. */
final class MediaCleanup
{
    /** Receives persistence and ID-scoped storage operations. */
    public function __construct(private EntityManagerInterface $manager, private MediaStorage $storage) {}

    /** Called after reference updates are flushed, inside the same transaction. */
    public function schedule(Media $media): void
    {
        if (!$this->referenced($media)) $media->delete();
    }

    /** Deletes files before metadata; an interrupted deletion remains a retryable job. */
    public function purge(Media $media): void
    {
        if ($media->status() !== 'deleting' || $this->referenced($media)) return;
        $this->storage->remove($media->id());
        $this->manager->remove($media);
        $this->manager->flush();
    }

    private function referenced(Media $media): bool
    {
        // Extend this policy when pages/sections gain media associations.
        foreach (['favicon', 'seoPreview', 'publisherLogo'] as $field) {
            if ($this->manager->getRepository(WebsiteSettings::class)->count([$field => $media]) > 0) return true;
        }
        return false;
    }
}
