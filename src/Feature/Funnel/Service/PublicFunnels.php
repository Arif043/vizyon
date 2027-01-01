<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\StoredFile;
use Vizyon\Feature\Download\Service\{DownloadFiles, FreeDownloads};
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Shared\Http\ApiException;

/** Published funnels for the website; drafts and counters never leave the server. */
final class PublicFunnels implements FreeDownloads
{
    /**
     * Receives persistence and the file storage. `$pick` chooses the hook a visitor without a hook link sees when
     * the funnel spreads them; without it every request draws at random, so no cookie and no visitor identity is needed.
     * @param \Closure(list<string>): string|null $pick
     */
    public function __construct(private EntityManagerInterface $manager, private DownloadFiles $files, private ?\Closure $pick = null) {}

    /** Lists the published funnels of one website language, newest first. */
    public function funnels(mixed $locale): array
    {
        if (!is_string($locale) || !preg_match('/\A[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*\z/', $locale)) {
            throw new ApiException(422, 'invalid_locale', 'Bitte eine gültige Sprache angeben.');
        }
        $funnels = $this->manager->getRepository(Funnel::class)->findBy(['locale' => $locale, 'published' => true], ['createdAt' => 'DESC']);
        return array_values(array_map(static fn (Funnel $funnel) => $funnel->publicView(), array_filter($funnels, static fn (Funnel $funnel) => !$funnel->isSale())));
    }

    /** The own page of a published funnel at a prefix-free path, or null; unknown paths stay 404 before installation and migration. */
    public function page(string $locale, string $path, string $hook = ''): ?array
    {
        if ($path === '') return null;
        try { $funnel = $this->manager->getRepository(Funnel::class)->findOneBy(['locale' => $locale, 'pagePath' => $path, 'published' => true]); }
        catch (DBALException $error) { error_log('Funnel pages unavailable: ' . $error->getMessage()); return null; }
        if ($funnel === null || $funnel->isSale()) return null; // A sales funnel has its own sales page.
        return $funnel->pageView($hook === '' && $funnel->hookRandom() ? $this->draw(array_column($funnel->hooks(), 'id')) : $hook);
    }

    /** The own pages of the published funnels of one language, newest first; none while the database cannot answer. @return list<array> */
    public function pages(string $locale): array
    {
        try { $funnels = $this->manager->getRepository(Funnel::class)->findBy(['locale' => $locale, 'published' => true], ['createdAt' => 'DESC']); }
        catch (DBALException $error) { error_log('Funnel pages unavailable: ' . $error->getMessage()); return []; }
        return array_values(array_map(static fn (Funnel $funnel) => $funnel->pageView(), array_filter($funnels, static fn (Funnel $funnel) => $funnel->pagePath() !== '' && !$funnel->isSale())));
    }

    /** @param list<string> $ids */
    private function draw(array $ids): string
    {
        return $this->pick !== null ? ($this->pick)($ids) : $ids[random_int(0, count($ids) - 1)];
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
