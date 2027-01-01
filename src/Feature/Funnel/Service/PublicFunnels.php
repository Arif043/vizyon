<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\StoredFile;
use Vizyon\Feature\Download\Service\{DownloadFiles, FreeDownloads};
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Shared\Http\ApiException;

/** Published funnels for the website; drafts and counters never leave the server. */
final class PublicFunnels implements FreeDownloads
{
    /** Receives persistence and the file storage. */
    public function __construct(private EntityManagerInterface $manager, private DownloadFiles $files) {}

    /** Lists the published funnels of one website language, newest first. */
    public function funnels(mixed $locale): array
    {
        if (!is_string($locale) || !preg_match('/\A[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*\z/', $locale)) {
            throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Sprache angeben.');
        }
        $funnels = $this->manager->getRepository(Funnel::class)->findBy(['locale' => $locale, 'published' => true], ['createdAt' => 'DESC']);
        return array_values(array_map(static fn (Funnel $funnel) => $funnel->publicView(), array_filter($funnels, static fn (Funnel $funnel) => !$funnel->isSale())));
    }

    /** Returns a published funnel or 404. */
    public function funnel(string $id): Funnel
    {
        $funnel = $this->manager->find(Funnel::class, $id);
        if ($funnel === null || !$funnel->published()) {
            throw new ApiException(404, 'funnel_not_found', $funnel?->newsletterOnly() ? 'Diese Anmeldung ist nicht mehr verfügbar.' : 'Dieser Download ist nicht mehr verfügbar.');
        }
        return $funnel;
    }

    /** Hands out a freely downloadable file and counts it; funnels behind an e-mail address answer 404 here. */
    public function free(string $id): array
    {
        $funnel = $this->funnel($id);
        if ($funnel->requiresEmail()) throw new ApiException(404, 'funnel_not_found', 'Diese Datei gibt es nur nach Bestätigung der E-Mail-Adresse.');
        $funnel->countDownload(); $this->manager->flush();
        return $this->file($funnel->file());
    }

    /** Returns path, name and type of a stored file. */
    public function file(StoredFile $file): array
    {
        return $this->files->delivery($file);
    }
}
