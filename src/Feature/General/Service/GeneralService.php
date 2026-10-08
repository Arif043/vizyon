<?php

declare(strict_types=1);

namespace App\Feature\General\Service;

use App\Feature\Auth\Model\SetupClaim;
use App\Feature\Auth\Model\User;
use App\Feature\General\Model\GeneralInput;
use App\Feature\General\Model\WebsiteSettings;
use App\Feature\Media\Service\MediaService;
use App\Shared\Http\ApiException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;

/** Coordinates website defaults and their optimized favicon. */
final class GeneralService
{
    /** Receives ORM persistence and the common media pipeline. */
    public function __construct(private EntityManagerInterface $manager, private MediaService $media) {}

    /** Reads defaults without creating a row or inventing website content. */
    public function get(): WebsiteSettings
    {
        return $this->manager->find(WebsiteSettings::class, 1) ?? new WebsiteSettings();
    }

    /** Updates defaults only for administrators and preserves existing icons on failure. */
    public function save(User $actor, GeneralInput $input, ?UploadedFileInterface $file): WebsiteSettings
    {
        $this->requireAdmin($actor);
        if ($file !== null && $input->removeFavicon) throw new ApiException(422, 'invalid_settings', 'Bitte Favicon ersetzen oder entfernen, nicht beides.');
        $favicon = $file === null ? null : $this->media->upload($file, true);
        return $this->manager->wrapInTransaction(function () use ($actor, $input, $file, $favicon): WebsiteSettings {
            if ($this->manager->find(SetupClaim::class, 1, LockMode::PESSIMISTIC_WRITE) === null) {
                throw new ApiException(409, 'setup_required', 'Bitte zuerst die Ersteinrichtung abschließen.');
            }
            $this->manager->refresh($actor);
            $this->requireAdmin($actor);
            $settings = $this->get();
            if ($this->manager->contains($settings)) $this->manager->refresh($settings);
            $settings->title($input->defaultTitle);
            if ($file !== null || $input->removeFavicon) $settings->favicon($favicon);
            $this->manager->persist($settings);
            return $settings;
        });
    }

    private function requireAdmin(User $actor): void
    {
        if (!$actor->isActive() || !$actor->isAdmin()) throw new ApiException(403, 'admin_required', 'Diese Aktion erfordert Administratorrechte.');
    }
}
