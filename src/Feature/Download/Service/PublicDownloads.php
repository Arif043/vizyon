<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadOffer, StoredFile};
use Vizyon\Shared\Http\ApiException;

/** Published offers for the website; drafts and counters never leave the server. */
final class PublicDownloads
{
    /**
     * Receives persistence and the file storage. `$pick` chooses the hook a visitor without a hook link sees when
     * the funnel spreads them; without it every request draws at random, so no cookie and no visitor identity is needed.
     * @param \Closure(list<string>): string|null $pick
     */
    public function __construct(private EntityManagerInterface $manager, private DownloadFiles $files, private ?\Closure $pick = null) {}

    /** Lists the published offers of one website language, newest first. */
    public function offers(mixed $locale): array
    {
        if (!is_string($locale) || !preg_match('/\A[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*\z/', $locale)) {
            throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Sprache angeben.');
        }
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy(['locale' => $locale, 'published' => true], ['createdAt' => 'DESC']);
        return array_values(array_map(static fn (DownloadOffer $offer) => $offer->publicView(), array_filter($offers, static fn (DownloadOffer $offer) => !$offer->isSale())));
    }

    /** The own page of a published offer at a prefix-free path, or null; unknown paths stay 404 before installation and migration. */
    public function page(string $locale, string $path, string $hook = ''): ?array
    {
        if ($path === '') return null;
        try { $offer = $this->manager->getRepository(DownloadOffer::class)->findOneBy(['locale' => $locale, 'pagePath' => $path, 'published' => true]); }
        catch (DBALException $error) { error_log('Download pages unavailable: ' . $error->getMessage()); return null; }
        if ($offer === null || $offer->isSale()) return null; // A sales funnel has its own sales page.
        return $offer->pageView($hook === '' && $offer->hookRandom() ? $this->draw(array_column($offer->hooks(), 'id')) : $hook);
    }

    /** The own pages of the published offers of one language, newest first; none while the database cannot answer. @return list<array> */
    public function pages(string $locale): array
    {
        try { $offers = $this->manager->getRepository(DownloadOffer::class)->findBy(['locale' => $locale, 'published' => true], ['createdAt' => 'DESC']); }
        catch (DBALException $error) { error_log('Download pages unavailable: ' . $error->getMessage()); return []; }
        return array_values(array_map(static fn (DownloadOffer $offer) => $offer->pageView(), array_filter($offers, static fn (DownloadOffer $offer) => $offer->pagePath() !== '' && !$offer->isSale())));
    }

    /** @param list<string> $ids */
    private function draw(array $ids): string
    {
        return $this->pick !== null ? ($this->pick)($ids) : $ids[random_int(0, count($ids) - 1)];
    }

    /** Returns a published offer or 404. */
    public function offer(string $id): DownloadOffer
    {
        $offer = $this->manager->find(DownloadOffer::class, $id);
        if ($offer === null || !$offer->published()) {
            throw new ApiException(404, 'download_not_found', $offer?->newsletterOnly() ? 'Diese Anmeldung ist nicht mehr verfügbar.' : 'Dieser Download ist nicht mehr verfügbar.');
        }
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
