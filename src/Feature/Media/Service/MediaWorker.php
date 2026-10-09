<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use Vizyon\Feature\Media\Model\Media;
use Doctrine\ORM\EntityManagerInterface;
use Throwable;

/** Processes persisted videos outside HTTP requests with restart recovery. */
final class MediaWorker
{
    /** Receives the ORM and bounded video encoder. */
    public function __construct(private EntityManagerInterface $manager, private VideoOptimizer $videos,
        private MediaStorage $storage, private MediaCleanup $cleanup) {}

    /** Requeues interrupted attempts after obtaining the exclusive storage lock. */
    public function recover(): void
    {
        foreach ($this->manager->getRepository(Media::class)->findBy(['status' => 'processing']) as $media) {
            $this->storage->removeParts($media->id());
            $media->retry();
        }
        $this->manager->flush();
        foreach (['ready', 'failed'] as $status) {
            foreach ($this->manager->getRepository(Media::class)->findBy(['status' => $status]) as $media) {
                if ($status === 'failed') $this->storage->remove($media->id());
                else $this->storage->removeSource($media->id());
            }
        }
    }

    /** Handles one job; return false when the queue is empty. */
    public function tick(): bool
    {
        $this->manager->clear();
        $repository = $this->manager->getRepository(Media::class);
        $deleting = $repository->findOneBy(['status' => 'deleting']);
        if ($deleting !== null) { $this->cleanup->purge($deleting); return true; }
        $optimized = $repository->findOneBy(['status' => 'optimized']);
        if ($optimized !== null) { $this->publish($optimized); return true; }
        $media = $repository->findOneBy(['status' => 'queued']);
        if ($media === null) return false;
        $this->encode($media);
        return true;
    }

    private function encode(Media $media): void
    {
        $media->start();
        $this->manager->flush();
        try {
            $this->videos->optimize($media);
            $media->optimized();
        } catch (Throwable $error) {
            $media->fail();
            error_log('Media ' . $media->id() . ': ' . $error->getMessage());
        }
        $this->manager->flush();
        if ($media->status() === 'optimized') $this->publish($media);
        else $this->storage->remove($media->id());
    }

    private function publish(Media $media): void
    {
        $path = $this->storage->path($media->id(), 'mp4');
        if (!is_file($path) || filesize($path) === 0 || (new \finfo(FILEINFO_MIME_TYPE))->file($path) !== 'video/mp4') {
            $media->fail();
            $this->manager->flush();
            $this->storage->remove($media->id());
            return;
        }
        $this->storage->removeSource($media->id());
        $this->storage->removeParts($media->id());
        $media->complete();
        $this->manager->flush();
    }
}
