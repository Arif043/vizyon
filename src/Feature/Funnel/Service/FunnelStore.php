<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\StoredFile;
use Vizyon\Feature\Download\Service\DownloadFiles;
use Vizyon\Feature\Funnel\Model\{Contact, Funnel, FunnelSetup, FunnelInput};
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Mail\Service\NewsletterGateway;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaService, MediaStorage};
use Vizyon\Shared\Http\ApiException;

/** Creates, changes and deletes funnels; files and preview images are stored before and removed after the database change. */
final class FunnelStore
{
    /**
     * Receives persistence, access rules, the private file storage, Reach for the tag state and the media services for previews.
     * Own pages need the website template (`$pages`); `$routeTaken(path, locale)` tells whether a page or post of the website owns a path.
     */
    public function __construct(private EntityManagerInterface $manager, private FunnelAccess $access, private DownloadFiles $files, private NewsletterGateway $reach,
        private MediaService $media, private MediaStorage $storage, private MediaCleanup $cleanup, private FunnelKinds $kinds, private bool $pages = false, private ?\Closure $routeTaken = null) {}

    /** Lists all funnels, newest change first, with languages and the e-mail state. */
    public function overview(User $actor): array
    {
        $this->access->require($actor);
        $funnels = $this->manager->getRepository(Funnel::class)->findBy([], ['updatedAt' => 'DESC']);
        return [...$this->access->context(), 'funnels' => array_map(static fn (Funnel $funnel) => $funnel->view(), $funnels),
            'extensions' => DownloadFiles::extensions(), 'maxBytes' => DownloadFiles::MAX_BYTES,
            'reach' => ['configured' => $this->reach->configured(), 'tags' => $this->reach->tagsAvailable()], 'pages' => ['available' => $this->pages]];
    }

    /** Title, language and state of every funnel for editors of posts and pages, without texts, files or counters. */
    public function choices(User $actor): array
    {
        if (!$actor->can('managePosts') && !$actor->can('manageWebsite')) throw new ApiException(403, 'funnels_forbidden', 'Dein Zugang darf keine Funnels auswählen.');
        $funnels = $this->manager->getRepository(Funnel::class)->findBy([], ['title' => 'ASC']);
        return ['funnels' => array_map(static fn (Funnel $funnel) => ['id' => $funnel->id(), 'title' => $funnel->title(), 'locale' => $funnel->locale(), 'published' => $funnel->published(), 'newsletterOnly' => $funnel->newsletterOnly(),
            'hooks' => array_map(static fn (array $hook) => ['id' => $hook['id'], 'name' => $hook['name']], $funnel->hooks())], $funnels)];
    }

    /** Creates a funnel (a file is required) or updates one; a new file or preview replaces the old one. */
    public function save(User $actor, ?string $id, mixed $input, ?UploadedFileInterface $upload, ?UploadedFileInterface $previewUpload = null): array
    {
        $this->access->require($actor);
        $funnel = $id === null ? null : $this->find($id, FunnelInput::version($input));
        $values = FunnelInput::read($input, $this->access->context()['locales'], $funnel?->newsletterOnly(), $funnel?->isApplication() ?? false, $funnel?->isSale() ?? false);
        $this->checkPage($funnel, $values);
        $this->checkSeries($values);
        $this->checkFile($funnel, $values['newsletterOnly'], $upload !== null);
        $preview = $previewUpload === null ? null : $this->preview($previewUpload);
        try {
            $file = $upload === null ? null : $this->files->store($upload);
        } catch (Throwable $error) {
            if ($preview !== null) $this->media->discard($preview);
            throw $error;
        }
        try {
            [$replaced, $oldPreview, $freed] = $this->manager->wrapInTransaction(fn () => $this->apply($funnel, $values, $file, $preview));
        } catch (Throwable $error) {
            if ($file !== null) $this->files->delete($file->storageName);
            if ($preview !== null) $this->media->discard($preview);
            throw $error;
        }
        if (is_string($replaced)) $this->files->delete($replaced);
        foreach ([$oldPreview, ...$freed] as $media) $this->purge($media);
        return $this->overview($actor);
    }

    /** The settings of its kind that a new application or sales funnel starts with. */
    private function startSettings(array $values): array
    {
        return ['application' => $values['isApplication'] ? $this->kinds->defaults('application') : null,
            'sale' => $values['isSale'] ? $this->kinds->defaults('sale') : null];
    }

    /** Every e-mail of a series must exist. */
    private function checkSeries(array $values): void
    {
        foreach ($values['series']['mails'] ?? [] as $index => $mail) {
            if ($this->manager->find(Email::class, $mail['email']) !== null) continue;
            $message = 'Diese E-Mail gibt es nicht mehr.';
            throw new ApiException(422, 'invalid_funnel', $message, ["series.mails.$index.email" => $message]);
        }
    }

    /** A new file funnel needs a file; a newsletter sign-up takes none. */
    private function checkFile(?Funnel $funnel, bool $newsletterOnly, bool $uploaded): void
    {
        $message = match (true) {
            $newsletterOnly && $uploaded => 'Eine Newsletter-Anmeldung hat keine Datei.',
            !$newsletterOnly && $funnel === null && !$uploaded => 'Bitte eine Datei auswählen.',
            default => null,
        };
        if ($message !== null) throw new ApiException(422, 'invalid_funnel', $message, ['file' => $message]);
    }

    /** Deletes a funnel, its file, its preview and its funnel diagram; contacts stay with the funnel's title. */
    public function delete(User $actor, string $id, mixed $input): array
    {
        $this->access->require($actor);
        $funnel = $this->find($id, FunnelInput::version($input));
        $storageName = $funnel->newsletterOnly() ? null : $funnel->file()->storageName; $preview = $funnel->preview();
        $media = array_values(array_filter([$preview, ...$funnel->hookMedia()]));
        $this->manager->wrapInTransaction(function () use ($funnel, $media): void {
            foreach ($this->manager->getRepository(Contact::class)->findBy(['funnel' => $funnel]) as $contact) $contact->forgetFunnel();
            $setup = $this->manager->find(FunnelSetup::class, $funnel->id());
            if ($setup !== null) $this->manager->remove($setup);
            $this->manager->remove($funnel); $this->manager->flush();
            $this->release($media);
        });
        if ($storageName !== null) $this->files->delete($storageName);
        foreach ($media as $item) $this->purge($item);
        return $this->overview($actor);
    }

    /** Returns the storage name of a replaced file and the replaced preview, each or null, and the freed hook media. */
    private function apply(?Funnel $funnel, array $values, ?StoredFile $file, ?Media $preview): array
    {
        if ($funnel === null) { $funnel = new Funnel($file, [...$values, ...$this->startSettings($values)]); $this->manager->persist($funnel); $replaced = null; }
        else { $funnel->update($values); $replaced = $file === null ? null : $funnel->replaceFile($file); }
        $oldPreview = null;
        if ($preview !== null) {
            $this->manager->persist($preview);
            [$width, $height] = getimagesize($this->storage->path($preview->id(), 'webp')) ?: [0, 0];
            $oldPreview = $funnel->replacePreview($preview, $width, $height);
        } elseif ($values['removePreview']) {
            $oldPreview = $funnel->replacePreview(null);
        }
        $this->manager->flush();
        $freed = $funnel->ownHookMedia([]); // A hook removed here frees its images.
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
        throw new ApiException(422, 'invalid_funnel', 'Das Vorschaubild muss ein Bild sein.', ['preview' => 'Bitte ein Bild auswählen, zum Beispiel JPG oder PNG.']);
    }

    /** Removes a replaced preview's or hook medium's files once nothing refers to it; a failure stays retryable for the media worker. */
    private function purge(?Media $preview): void
    {
        if ($preview === null) return;
        try { $this->cleanup->purge($preview); } catch (Throwable $error) { error_log('Funnel preview cleanup: ' . $error->getMessage()); }
    }

    /** An own page needs a path that no other funnel of its language and no page or post of the website has. */
    private function checkPage(?Funnel $funnel, array $values): void
    {
        if (!($values['page']['enabled'] ?? false)) return;
        $path = $values['page']['path'];
        $other = $this->manager->getRepository(Funnel::class)->findOneBy(['locale' => $values['locale'], 'pagePath' => $path]);
        $message = match (true) {
            $other !== null && $other !== $funnel => "Die Datei „{$other->title()}“ hat schon eine Seite unter diesem Pfad.",
            $this->routeTaken !== null && ($this->routeTaken)($path, $values['locale']) => 'Unter diesem Pfad steht schon eine Seite der Website.',
            default => null,
        };
        if ($message !== null) throw new ApiException(422, 'invalid_funnel', 'Bitte die markierten Felder prüfen.', ['page.path' => $message]);
    }

    private function find(string $id, int $version): Funnel
    {
        $funnel = $this->manager->find(Funnel::class, $id);
        if ($funnel === null) throw new ApiException(404, 'funnel_not_found', 'Dieser Funnel existiert nicht mehr. Bitte die Liste neu laden.');
        if ($funnel->version() !== $version) throw new ApiException(409, 'funnel_conflict', 'Der Funnel wurde inzwischen geändert. Bitte neu laden und erneut speichern.');
        return $funnel;
    }
}
