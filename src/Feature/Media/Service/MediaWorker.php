<?php

declare(strict_types=1);

namespace App\Feature\Media\Service;

use App\Feature\Media\Model\Media;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/** Processes persisted videos outside HTTP requests with restart recovery. */
final class MediaWorker
{
    /** Receives the ORM and bounded video encoder. */
    public function __construct(private EntityManagerInterface $manager, private VideoOptimizer $videos) {}

    /** Requeues interrupted attempts after obtaining the exclusive storage lock. */
    public function recover(): void
    {
        foreach ($this->manager->getRepository(Media::class)->findBy(['status' => 'processing']) as $media) $media->retry();
        $this->manager->flush();
    }

    /** Handles one job; return false when the queue is empty. */
    public function tick(): bool
    {
        $this->manager->clear();
        $media = $this->manager->getRepository(Media::class)->findOneBy(['status' => 'queued']);
        if ($media === null) return false;
        $media->start();
        $this->manager->flush();
        try {
            $this->videos->optimize($media);
            $media->complete();
        } catch (Throwable $error) {
            $media->fail();
            error_log('Media ' . $media->id() . ': ' . $error->getMessage());
        }
        $this->manager->flush();
        return true;
    }
}
