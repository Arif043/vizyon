<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use Vizyon\Feature\Media\Model\Media;
use Vizyon\Shared\Http\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/** Shared upload gateway: images are ready immediately; videos enter the worker queue. */
final class MediaService
{
    /** Receives ORM persistence and trusted media processors. */
    public function __construct(private EntityManagerInterface $manager, private MediaStorage $storage,
        private UploadValidator $validator, private ImageOptimizer $images) {}

    /** Validates an upload before publishing only generated, safe file formats. */
    public function upload(?UploadedFileInterface $file, bool $favicon = false): Media
    {
        $media = $this->prepare($file, $favicon);
        try {
            $this->manager->persist($media);
            $this->manager->flush();
            return $media;
        } catch (Throwable $error) {
            $this->discard($media);
            throw $error;
        }
    }

    /** Optimizes without database writes, so a caller can commit content and media together. */
    public function prepare(?UploadedFileInterface $file, bool $favicon = false): Media
    {
        $file = $this->validator->check($file);
        $temporary = new Media('image', $favicon);
        $path = $this->storage->path($temporary->id(), 'source');
        try {
            $file->moveTo($path);
            chmod($path, 0600);
            $kind = $this->validator->kind($path, $favicon);
            return $this->process($temporary, $path, $kind, $favicon);
        } catch (Throwable $error) {
            $this->discard($temporary);
            throw $error;
        }
    }

    /** Compensates filesystem staging even after Doctrine closes on rollback. */
    public function discard(Media $media): void
    {
        $this->storage->remove($media->id());
    }

    private function process(Media $temporary, string $path, string $kind, bool $favicon): Media
    {
        $media = $kind === 'image' ? $temporary : new Media($kind, $favicon);
        if ($media !== $temporary && !rename($path, $this->storage->path($media->id(), 'source'))) {
            throw new \RuntimeException('Unable to store uploaded media.');
        }
        if ($kind === 'image') {
            try { $this->images->optimize($media); }
            catch (\RuntimeException) { throw new ApiException(422, 'invalid_image', 'Das Bild konnte nicht gespeichert werden. Bitte ein anderes Bild auswählen.'); }
            $this->storage->removeSource($media->id());
            $media->complete();
        }
        return $media;
    }

    /** Resolves a media item without accepting arbitrary filesystem paths. */
    public function find(string $id): Media
    {
        return $this->manager->find(Media::class, $id)
            ?? throw new ApiException(404, 'media_not_found', 'Die Datei wurde nicht gefunden.');
    }

    /** Selects a ready derivative; originals and failed jobs never become public. */
    public function file(string $id, string $variant): array
    {
        $media = $this->find($id);
        if (!$media->ready() || ($variant === 'icon' && !$media->isFavicon())) {
            throw new ApiException(404, 'media_not_found', 'Die Datei wurde nicht gefunden.');
        }
        $extension = $variant === 'icon' ? 'png' : ($media->kind() === 'video' ? 'mp4' : 'webp');
        $path = $this->storage->path($id, $extension);
        if (!is_file($path)) throw new ApiException(404, 'media_not_found', 'Die Datei wurde nicht gefunden.');
        return ['path' => $path, 'mime' => $extension === 'mp4' ? 'video/mp4' : 'image/' . $extension];
    }
}
