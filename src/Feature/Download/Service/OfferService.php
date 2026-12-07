<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer, OfferInput};
use Vizyon\Shared\Http\ApiException;

/** Creates, changes and deletes download offers; files are stored before and removed after the database change. */
final class OfferService
{
    /** Receives persistence, access rules, the private file storage and Reach for the tag state. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private DownloadFiles $files, private ReachGateway $reach) {}

    /** Lists all offers, newest change first, with languages and the e-mail state. */
    public function overview(User $actor): array
    {
        $this->access->require($actor);
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy([], ['updatedAt' => 'DESC']);
        return [...$this->access->context(), 'offers' => array_map(static fn (DownloadOffer $offer) => $offer->view(), $offers),
            'extensions' => DownloadFiles::extensions(), 'maxBytes' => DownloadFiles::MAX_BYTES,
            'reach' => ['configured' => $this->reach->configured(), 'tags' => $this->reach->tagsAvailable()]];
    }

    /** Creates an offer (a file is required) or updates one; a new file replaces the old one. */
    public function save(User $actor, ?string $id, mixed $input, ?UploadedFileInterface $upload): array
    {
        $this->access->require($actor);
        $values = OfferInput::read($input, $this->access->context()['locales']);
        $offer = $id === null ? null : $this->find($id, OfferInput::version($input));
        if ($offer === null && $upload === null) throw new ApiException(422, 'invalid_download', 'Bitte eine Datei auswählen.', ['file' => 'Bitte eine Datei auswählen.']);
        $file = $upload === null ? null : $this->files->store($upload);
        try {
            $replaced = $this->manager->wrapInTransaction(fn () => $this->apply($offer, $values, $file));
        } catch (Throwable $error) {
            if ($file !== null) $this->files->delete($file->storageName);
            throw $error;
        }
        if (is_string($replaced)) $this->files->delete($replaced);
        return $this->overview($actor);
    }

    /** Deletes an offer and its file; contacts stay with the offer's title. */
    public function delete(User $actor, string $id, mixed $input): array
    {
        $this->access->require($actor);
        $offer = $this->find($id, OfferInput::version($input));
        $storageName = $offer->file()->storageName;
        $this->manager->wrapInTransaction(function () use ($offer): void {
            foreach ($this->manager->getRepository(DownloadLead::class)->findBy(['offer' => $offer]) as $lead) $lead->forgetOffer();
            $this->manager->remove($offer); $this->manager->flush();
        });
        $this->files->delete($storageName);
        return $this->overview($actor);
    }

    /** Returns the storage name of a replaced file, or null. */
    private function apply(?DownloadOffer $offer, array $values, mixed $file): ?string
    {
        if ($offer === null) { $this->manager->persist(new DownloadOffer($file, $values)); $this->manager->flush(); return null; }
        $offer->update($values);
        $replaced = $file === null ? null : $offer->replaceFile($file);
        $this->manager->flush();
        return $replaced;
    }

    private function find(string $id, int $version): DownloadOffer
    {
        $offer = $this->manager->find(DownloadOffer::class, $id);
        if ($offer === null) throw new ApiException(404, 'download_not_found', 'Dieser Download existiert nicht mehr. Bitte die Liste neu laden.');
        if ($offer->version() !== $version) throw new ApiException(409, 'download_conflict', 'Der Download wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
        return $offer;
    }
}
