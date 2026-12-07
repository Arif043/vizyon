<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadOffer, StoredFile};
use Vizyon\Shared\Http\ApiException;

/** Published offers for the website; drafts and counters never leave the server. */
final class PublicDownloads
{
    /** Receives persistence and the file storage. */
    public function __construct(private EntityManagerInterface $manager, private DownloadFiles $files) {}

    /** Lists the published offers of one website language, newest first. */
    public function offers(mixed $locale): array
    {
        if (!is_string($locale) || !preg_match('/\A[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*\z/', $locale)) {
            throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Sprache angeben.');
        }
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy(['locale' => $locale, 'published' => true], ['createdAt' => 'DESC']);
        return array_map(static fn (DownloadOffer $offer) => $offer->publicView(), $offers);
    }

    /** Returns a published offer or 404. */
    public function offer(string $id): DownloadOffer
    {
        $offer = $this->manager->find(DownloadOffer::class, $id);
        if ($offer === null || !$offer->published()) throw new ApiException(404, 'download_not_found', 'Dieser Download ist nicht mehr verfügbar.');
        return $offer;
    }

    /** Hands out a freely downloadable file and counts it; offers behind an e-mail address answer 404 here. */
    public function free(string $id): array
    {
        $offer = $this->offer($id);
        if ($offer->requiresEmail()) throw new ApiException(404, 'download_not_found', 'Diese Datei gibt es nur nach Bestätigung der E-Mail-Adresse.');
        $offer->countDownload(); $this->manager->flush();
        return $this->file($offer->file());
    }

    /** Returns path, name and type of a stored file. */
    public function file(StoredFile $file): array
    {
        $path = $this->files->path($file->storageName);
        if (!is_file($path)) throw new ApiException(404, 'download_file_missing', 'Die Datei ist gerade nicht verfügbar. Bitte später erneut versuchen.');
        return ['path' => $path, 'name' => $file->fileName, 'mime' => $file->mimeType];
    }
}
