<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer, OfferInput, StoredFile};
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Feature\Mail\Service\NewsletterGateway;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaService, MediaStorage};
use Vizyon\Shared\Http\ApiException;

/** Creates, changes and deletes download offers; files and preview images are stored before and removed after the database change. */
final class OfferService
{
    /**
     * Receives persistence, access rules, the private file storage, Reach for the tag state and the media services for previews.
     * Own pages need the website template (`$pages`); `$routeTaken(path, locale)` tells whether a page or post of the website owns a path.
     */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private DownloadFiles $files, private NewsletterGateway $reach,
        private MediaService $media, private MediaStorage $storage, private MediaCleanup $cleanup, private bool $pages = false, private ?\Closure $routeTaken = null) {}

    /** Lists all offers, newest change first, with languages and the e-mail state. */
    public function overview(User $actor): array
    {
        $this->access->require($actor);
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy([], ['updatedAt' => 'DESC']);
        return [...$this->access->context(), 'offers' => array_map(static fn (DownloadOffer $offer) => $offer->view(), $offers),
            'extensions' => DownloadFiles::extensions(), 'maxBytes' => DownloadFiles::MAX_BYTES,
            'reach' => ['configured' => $this->reach->configured(), 'tags' => $this->reach->tagsAvailable()], 'pages' => ['available' => $this->pages]];
    }

    /** Title, language and state of every offer for editors of posts and pages, without texts, files or counters. */
    public function choices(User $actor): array
    {
        if (!$actor->can('managePosts') && !$actor->can('manageWebsite')) throw new ApiException(403, 'downloads_forbidden', 'Dein Zugang darf keine Downloads auswählen.');
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy([], ['title' => 'ASC']);
        return ['offers' => array_map(static fn (DownloadOffer $offer) => ['id' => $offer->id(), 'title' => $offer->title(), 'locale' => $offer->locale(), 'published' => $offer->published(), 'newsletterOnly' => $offer->newsletterOnly(),
            'hooks' => array_map(static fn (array $hook) => ['id' => $hook['id'], 'name' => $hook['name']], $offer->hooks())], $offers)];
    }

    /** Creates an offer (a file is required) or updates one; a new file or preview replaces the old one. */
    public function save(User $actor, ?string $id, mixed $input, ?UploadedFileInterface $upload, ?UploadedFileInterface $previewUpload = null): array
    {
        $this->access->require($actor);
        $offer = $id === null ? null : $this->find($id, OfferInput::version($input));
        $values = OfferInput::read($input, $this->access->context()['locales'], $offer?->newsletterOnly(), $offer?->isApplication() ?? false, $offer?->isSale() ?? false);
        $this->checkPage($offer, $values);
        $this->checkSeries($values);
        $this->checkFile($offer, $values['newsletterOnly'], $upload !== null);
        $preview = $previewUpload === null ? null : $this->preview($previewUpload);
        try {
            $file = $upload === null ? null : $this->files->store($upload);
        } catch (Throwable $error) {
            if ($preview !== null) $this->media->discard($preview);
            throw $error;
        }
        try {
            [$replaced, $oldPreview, $freed] = $this->manager->wrapInTransaction(fn () => $this->apply($offer, $values, $file, $preview));
        } catch (Throwable $error) {
            if ($file !== null) $this->files->delete($file->storageName);
            if ($preview !== null) $this->media->discard($preview);
            throw $error;
        }
        if (is_string($replaced)) $this->files->delete($replaced);
        foreach ([$oldPreview, ...$freed] as $media) $this->purge($media);
        return $this->overview($actor);
    }

    /** Every e-mail of a series must exist. */
    private function checkSeries(array $values): void
    {
        foreach ($values['series']['mails'] ?? [] as $index => $mail) {
            if ($this->manager->find(Email::class, $mail['email']) !== null) continue;
            $message = 'Diese E-Mail gibt es nicht mehr.';
            throw new ApiException(422, 'invalid_download', $message, ["series.mails.$index.email" => $message]);
        }
    }

    /** A new file offer needs a file; a newsletter sign-up takes none. */
    private function checkFile(?DownloadOffer $offer, bool $newsletterOnly, bool $uploaded): void
    {
        $message = match (true) {
            $newsletterOnly && $uploaded => 'Eine Newsletter-Anmeldung hat keine Datei.',
            !$newsletterOnly && $offer === null && !$uploaded => 'Bitte eine Datei auswählen.',
            default => null,
        };
        if ($message !== null) throw new ApiException(422, 'invalid_download', $message, ['file' => $message]);
    }

    /** Deletes an offer, its file, its preview and its funnel diagram; contacts stay with the offer's title. */
    public function delete(User $actor, string $id, mixed $input): array
    {
        $this->access->require($actor);
        $offer = $this->find($id, OfferInput::version($input));
        $storageName = $offer->newsletterOnly() ? null : $offer->file()->storageName; $preview = $offer->preview();
        $media = array_values(array_filter([$preview, ...$offer->hookMedia()]));
        $this->manager->wrapInTransaction(function () use ($offer, $media): void {
            foreach ($this->manager->getRepository(DownloadLead::class)->findBy(['offer' => $offer]) as $lead) $lead->forgetOffer();
            $funnel = $this->manager->find(Funnel::class, $offer->id());
            if ($funnel !== null) $this->manager->remove($funnel);
            $this->manager->remove($offer); $this->manager->flush();
            $this->release($media);
        });
        if ($storageName !== null) $this->files->delete($storageName);
        foreach ($media as $item) $this->purge($item);
        return $this->overview($actor);
    }

    /** Returns the storage name of a replaced file and the replaced preview, each or null, and the freed hook media. */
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
        $freed = $offer->ownHookMedia([]); // A hook removed here frees its images.
        $this->release(array_values(array_filter([$oldPreview, ...$freed])));
        return [$replaced, $oldPreview, $freed];
    }

    /** Marks media without any reference for deletion, after the references were flushed. @param list<Media> $media */
    private function release(array $media): void
    {
        foreach ($media as $item) $this->cleanup->schedule($item);
        $this->manager->flush();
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

    /** Removes a replaced preview's or hook medium's files once nothing refers to it; a failure stays retryable for the media worker. */
    private function purge(?Media $preview): void
    {
        if ($preview === null) return;
        try { $this->cleanup->purge($preview); } catch (Throwable $error) { error_log('Download preview cleanup: ' . $error->getMessage()); }
    }

    /** An own page needs a path that no other offer of its language and no page or post of the website has. */
    private function checkPage(?DownloadOffer $offer, array $values): void
    {
        if (!($values['page']['enabled'] ?? false)) return;
        $path = $values['page']['path'];
        $other = $this->manager->getRepository(DownloadOffer::class)->findOneBy(['locale' => $values['locale'], 'pagePath' => $path]);
        $message = match (true) {
            $other !== null && $other !== $offer => "Die Datei „{$other->title()}“ hat schon eine Seite unter diesem Pfad.",
            $this->routeTaken !== null && ($this->routeTaken)($path, $values['locale']) => 'Unter diesem Pfad steht schon eine Seite der Website.',
            default => null,
        };
        if ($message !== null) throw new ApiException(422, 'invalid_download', 'Bitte die markierten Felder prüfen.', ['page.path' => $message]);
    }

    private function find(string $id, int $version): DownloadOffer
    {
        $offer = $this->manager->find(DownloadOffer::class, $id);
        if ($offer === null) throw new ApiException(404, 'download_not_found', 'Dieser Download existiert nicht mehr. Bitte die Liste neu laden.');
        if ($offer->version() !== $version) throw new ApiException(409, 'download_conflict', 'Der Download wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
        return $offer;
    }
}
