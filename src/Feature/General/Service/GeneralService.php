<?php

declare(strict_types=1);

namespace App\Feature\General\Service;

use App\Feature\Auth\Model\SetupClaim;
use App\Feature\Auth\Model\User;
use App\Feature\General\Model\GeneralInput;
use App\Feature\General\Model\SeoSettings;
use App\Feature\General\Model\SocialProfiles;
use App\Feature\General\Model\PresentationSettings;
use App\Feature\General\Model\WebsiteSettings;
use App\Feature\Media\Model\Media;
use App\Feature\Media\Service\MediaService;
use App\Feature\Media\Service\MediaCleanup;
use App\Shared\Http\ApiException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/** Coordinates website defaults and their optimized favicon. */
final class GeneralService
{
    /** Receives ORM persistence and the common media pipeline. */
    public function __construct(private EntityManagerInterface $manager, private MediaService $media,
        private MediaCleanup $cleanup) {}

    /** Reads defaults without creating a row or inventing website content. */
    public function get(): WebsiteSettings
    {
        return $this->manager->find(WebsiteSettings::class, 1) ?? new WebsiteSettings();
    }

    /** Commits head metadata independently of unsaved title or favicon edits. */
    public function saveSeo(User $actor, SeoSettings $seo): WebsiteSettings
    {
        return $this->saveSection($actor, fn (WebsiteSettings $settings) => $settings->setSeo($seo));
    }

    /** Preserves IDs and rejects attempts to attach unknown profile rows. */
    public function saveSocialProfiles(User $actor, SocialProfiles $profiles): WebsiteSettings
    {
        return $this->saveSection($actor, function (WebsiteSettings $settings) use ($profiles): void {
            if (array_diff($profiles->providedIds, array_column($settings->socialProfiles(), 'id'))) {
                throw new ApiException(409, 'profiles_changed', 'Die Profilliste wurde geändert. Bitte lade sie erneut, bevor du speicherst.');
            }
            $settings->setSocialProfiles($profiles);
        });
    }

    /** Stores website presentation independently of other forms. */
    public function savePresentation(User $actor, PresentationSettings $presentation): WebsiteSettings
    {
        return $this->saveSection($actor, fn (WebsiteSettings $settings) => $settings->setPresentation($presentation));
    }

    private function saveSection(User $actor, callable $update): WebsiteSettings
    {
        $this->requireAdmin($actor);
        return $this->manager->wrapInTransaction(function () use ($actor, $update): WebsiteSettings {
            $this->lockAndAuthorize($actor);
            $settings = $this->get();
            if ($this->manager->contains($settings)) $this->manager->refresh($settings);
            $update($settings);
            $this->manager->persist($settings);
            return $settings;
        });
    }

    /** Updates defaults only for administrators and preserves existing icons on failure. */
    public function save(User $actor, GeneralInput $input, ?UploadedFileInterface $file): WebsiteSettings
    {
        $this->requireAdmin($actor);
        if ($file !== null && $input->removeFavicon) throw new ApiException(422, 'invalid_settings', 'Bitte Favicon ersetzen oder entfernen, nicht beides.');
        $favicon = $file === null ? null : $this->media->prepare($file, true);
        try {
            [$settings, $old] = $this->manager->wrapInTransaction(fn () =>
                $this->apply($actor, $input, $favicon, $file !== null || $input->removeFavicon));
        } catch (Throwable $error) {
            if ($favicon !== null) $this->media->discard($favicon);
            throw $error;
        }
        if ($old !== null) $this->purgeAfterCommit($old);
        return $settings;
    }

    private function apply(User $actor, GeneralInput $input, ?Media $favicon, bool $replace): array
    {
        $this->lockAndAuthorize($actor);
        $settings = $this->get();
        if ($this->manager->contains($settings)) $this->manager->refresh($settings);
        $old = $replace ? $settings->currentFavicon() : null;
        $settings->title($input->defaultTitle);
        if ($replace) $settings->favicon($favicon);
        if ($favicon !== null) $this->manager->persist($favicon);
        $this->manager->persist($settings);
        $this->manager->flush();
        if ($old !== null) $this->cleanup->schedule($old);
        return [$settings, $old];
    }

    private function purgeAfterCommit(Media $old): void
    {
        try { $this->cleanup->purge($old); }
        catch (Throwable $error) { error_log('Media cleanup ' . $old->id() . ': ' . $error->getMessage()); }
    }

    private function lockAndAuthorize(User $actor): void
    {
        if ($this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE) === null) {
            throw new ApiException(409, 'setup_required', 'Bitte zuerst die Ersteinrichtung abschließen.');
        }
        $this->manager->refresh($actor);
        $this->requireAdmin($actor);
    }

    private function requireAdmin(User $actor): void
    {
        if (!$actor->isActive() || !$actor->isAdmin()) throw new ApiException(403, 'admin_required', 'Diese Aktion erfordert Administratorrechte.');
    }
}
