<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer, OfferInput, StoredFile};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaService, MediaStorage};
use Vizyon\Shared\Http\ApiException;

/** Creates, changes and deletes download offers; files and preview images are stored before and removed after the database change. */
final class OfferService
{
    /** Receives persistence, access rules, the private file storage, Reach for the tag state and the media services for previews. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private DownloadFiles $files, private ReachGateway $reach,
        private MediaService $media, private MediaStorage $storage, private MediaCleanup $cleanup) {}

    /** Lists all offers, newest change first, with languages and the e-mail state. */
    public function overview(User $actor): array
    {
        $this->access->require($actor);
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy([], ['updatedAt' => 'DESC']);
        return [...$this->access->context(), 'offers' => array_map(static fn (DownloadOffer $offer) => $offer->view(), $offers),
            'extensions' => DownloadFiles::extensions(), 'maxBytes' => DownloadFiles::MAX_BYTES,
            'reach' => ['configured' => $this->reach->configured(), 'tags' => $this->reach->tagsAvailable()]];
    }

    /** Creates an offer (a file is required) or updates one; a new file or preview replaces the old one. */
    public function save(User $actor, ?string $id, mixed $input, ?UploadedFileInterface $upload, ?UploadedFileInterface $previewUpload = null): array
    {
        $this->access->require($actor);
        $values = OfferInput::read($input, $this->access->context()['locales']);
        $offer = $id === null ? null : $this->find($id, OfferInput::version($input));
        if ($offer === null && $upload === null) throw new ApiException(422, 'invalid_download', 'Bitte eine Datei auswählen.', ['file' => 'Bitte eine Datei auswählen.']);
        $preview = $previewUpload === null ? null : $this->preview($previewUpload);
        try {
            $file = $upload === null ? null : $this->files->store($upload);
        } catch (Throwable $error) {
            if ($preview !== null) $this->media->discard($preview);
            throw $error;
        }
        try {
            [$replaced, $oldPreview] = $this->manager->wrapInTransaction(fn () => $this->apply($offer, $values, $file, $preview));
        } catch (Throwable $error) {
            if ($file !== null) $this->files->delete($file->storageName);
            if ($preview !== null) $this->media->discard($preview);
            throw $error;
        }
        if (is_string($replaced)) $this->files->delete($replaced);
        $this->purge($oldPreview);
        return $this->overview($actor);
    }

    /** Deletes an offer, its file and its preview; contacts stay with the offer's title. */
    public function delete(User $actor, string $id, mixed $input): array
    {
        $this->access->require($actor);
        $offer = $this->find($id, OfferInput::version($input));
        $storageName = $offer->file()->storageName; $preview = $offer->preview();
        $this->manager->wrapInTransaction(function () use ($offer, $preview): void {
            foreach ($this->manager->getRepository(DownloadLead::class)->findBy(['offer' => $offer]) as $lead) $lead->forgetOffer();
            $this->manager->remove($offer); $this->manager->flush();
            if ($preview !== null) { $this->cleanup->schedule($preview); $this->manager->flush(); }
        });
        $this->files->delete($storageName);
        $this->purge($preview);
        return $this->overview($actor);
    }

    /** Returns the storage name of a replaced file and the replaced preview, each or null. */
    private function apply(?DownloadOffer $offer, array $values, ?StoredFile $file, ?Media $preview): array
    {
        if ($offer === null) { $offer = new DownloadOffer($file, $values); $this->manager->persist($offer); $replaced = null; }
        else { $offer->update($values); $replaced = $file === null ? null : $offer->replaceFile($file); }
        $oldPreview = null;
        if ($preview !== null) {
            $this->manager->persist($preview);
            [$width, $height] = getimagesize($this->storage->path($preview->id(), 'webp')) ?: [0, 0];
            $oldPreview = $offer->replacePreview($preview, $width, $height);
        } elseif ($values['removePreview']) {
            $oldPreview = $offer->replacePreview(null);
        }
        $this->manager->flush();
        if ($oldPreview !== null) { $this->cleanup->schedule($oldPreview); $this->manager->flush(); }
        return [$replaced, $oldPreview];
    }

    /** Optimizes an uploaded preview to WebP before the transaction; only images are accepted. */
    private function preview(UploadedFileInterface $upload): Media
    {
        try { $media = $this->media->prepare($upload); }
        catch (ApiException $error) { throw new ApiException($error->status, $error->errorCode, $error->getMessage(), ['preview' => $error->getMessage()]); }
        if ($media->kind() === 'image' && $media->ready()) return $media;
        $this->media->discard($media);
        throw new ApiException(422, 'invalid_download', 'Das Vorschaubild muss ein Bild sein.', ['preview' => 'Bitte ein Bild auswählen, zum Beispiel JPG oder PNG.']);
    }

    /** Removes a replaced preview's files once nothing refers to it; a failure stays retryable for the media worker. */
    private function purge(?Media $preview): void
    {
        if ($preview === null) return;
        try { $this->cleanup->purge($preview); } catch (Throwable $error) { error_log('Download preview cleanup: ' . $error->getMessage()); }
    }

    private function find(string $id, int $version): DownloadOffer
    {
        $offer = $this->manager->find(DownloadOffer::class, $id);
        if ($offer === null) throw new ApiException(404, 'download_not_found', 'Dieser Download existiert nicht mehr. Bitte die Liste neu laden.');
        if ($offer->version() !== $version) throw new ApiException(409, 'download_conflict', 'Der Download wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
        return $offer;
    }
}
