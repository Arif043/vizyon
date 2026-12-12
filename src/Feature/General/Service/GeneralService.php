<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Service;

use Vizyon\Feature\Auth\Model\SetupClaim;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\General\Model\GeneralInput;
use Vizyon\Feature\General\Model\LlmsInput;
use Vizyon\Feature\General\Model\SeoSettings;
use Vizyon\Feature\General\Model\SocialProfiles;
use Vizyon\Feature\General\Model\PresentationSettings;
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\MediaService;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Feature\Localization\Service\RoutingPublicationService;
use Vizyon\Shared\Http\ApiException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/** Coordinates website defaults and their optimized favicon. */
final class GeneralService
{
    /** Receives ORM persistence and the common media pipeline. */
    public function __construct(private EntityManagerInterface $manager, private MediaService $media,
        private MediaCleanup $cleanup, private RoutingPublicationService $routing) {}

    /** Reads defaults without creating a row or inventing website content. */
    public function get(): WebsiteSettings
    {
        return $this->manager->find(WebsiteSettings::class, 1) ?? new WebsiteSettings();
    }

    /** An unset website language identifies an incomplete installation, without manufacturing defaults. */
    public function requiresSetup(): bool
    {
        return $this->get()->presentation()['language'] === null;
    }

    /** Initializes or repairs derived routing on authenticated CMS entry, never on website requests. */
    public function synchronizeRouting(): void
    {
        $this->routing->rebuild(function (): array {
            $settings = $this->get();
            if ($this->manager->contains($settings)) $this->manager->refresh($settings);
            return $settings->presentation();
        });
    }

    /** Commits head metadata independently of unsaved title or favicon edits. */
    public function saveSeo(User $actor, SeoSettings $seo): WebsiteSettings
    {
        return $this->saveSection($actor, fn (WebsiteSettings $settings) => $settings->setSeo($seo));
    }

    /** Commits validated crawler instructions under the installation settings lock. */
    public function saveRobots(User $actor, ?string $content): WebsiteSettings
    {
        return $this->saveSection($actor, fn (WebsiteSettings $settings) => $settings->setRobotsTxt($content));
    }

    /** Commits the Markdown file under the same lock as other website settings. */
    public function saveLlms(User $actor, LlmsInput $input): WebsiteSettings
    {
        return $this->saveSection($actor, fn (WebsiteSettings $settings) => $settings->setLlmsTxt($input));
    }

    /** Commits validated e-mail text overrides of one language under the installation settings lock. */
    public function saveMailTexts(User $actor, string $language, array $overrides): WebsiteSettings
    {
        return $this->saveSection($actor, fn (WebsiteSettings $settings) => $settings->setMailTexts($language, $overrides));
    }

    /** Coordinates validated SEO/media updates under the same installation lock as other settings. */
    public function updateSeo(User $actor, callable $update): WebsiteSettings
    {
        return $this->saveSection($actor, $update);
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
        $this->requireAdmin($actor);
        return $this->routing->save($presentation->values, fn () => $this->savePresentationSection($actor, $presentation));
    }

    private function savePresentationSection(User $actor, PresentationSettings $presentation): WebsiteSettings
    {
        return $this->saveSection($actor, function (WebsiteSettings $settings) use ($presentation): void {
            if (!$presentation->explicitLanguages && count($settings->presentation()['languages']) > 1) {
                throw new ApiException(422, 'invalid_presentation', 'Bitte die aktive Sprachliste mitsenden.',
                    ['languages' => 'Ein alter Client darf mehrere aktive Sprachen nicht unbemerkt entfernen.']);
            }
            $settings->setPresentation($presentation);
        });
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
