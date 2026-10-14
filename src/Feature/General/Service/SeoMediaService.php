<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Service;

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\General\Model\{SeoSettings, WebsiteSettings};
use Vizyon\Feature\Media\Service\{MediaService, MediaCleanup};
use Vizyon\Shared\Http\ApiException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

/** Stages SEO images before committing settings and reference-safe replacement together. */
final class SeoMediaService
{
    /** Receives the existing settings transaction and media pipeline. */
    public function __construct(private GeneralService $general, private MediaService $media,
        private MediaCleanup $cleanup, private EntityManagerInterface $manager) {}

    /** Accepts only new uploads/removal flags, never arbitrary existing media IDs. */
    public function save(User $actor, SeoSettings $seo, array $files, array $remove): WebsiteSettings
    {
        if (!$actor->isActive() || !$actor->isAdmin()) throw new ApiException(403, 'admin_required', 'Administratorrechte erforderlich.');
        $prepared = [];
        try {
            $this->prepare($files, $remove, $prepared);
            [$settings, $old] = $this->commit($actor, $seo, $prepared, $remove);
        } catch (Throwable $error) {
            foreach ($prepared as $media) $this->media->discard($media);
            throw $error;
        }
        foreach ($old as $media) {
            try { $this->cleanup->purge($media); }
            catch (Throwable $error) { error_log('SEO media cleanup: ' . $error->getMessage()); }
        }
        return $settings;
    }

    private function prepare(array $files, array $remove, array &$prepared): void
    {
        foreach (['preview', 'logo'] as $slot) {
            $file = $files[$slot] ?? null;
            if ($file !== null && !$file instanceof UploadedFileInterface) throw new ApiException(422, 'invalid_upload', 'Bitte genau ein Bild auswählen.');
            if ($file?->getError() === UPLOAD_ERR_NO_FILE) $file = null;
            if ($file !== null && $remove[$slot]) throw new ApiException(422, 'invalid_upload', 'Bild ersetzen oder entfernen, nicht beides.');
            if ($file !== null) $prepared[$slot] = $this->media->prepare($file);
            if (isset($prepared[$slot]) && $prepared[$slot]->kind() !== 'image') throw new ApiException(422, 'invalid_image', 'Bitte ein Bild auswählen.');
        }
    }

    private function commit(User $actor, SeoSettings $seo, array $prepared, array $remove): array
    {
        $old = [];
        $settings = $this->general->updateSeo($actor, function (WebsiteSettings $settings) use ($seo, $prepared, $remove, &$old): void {
            $settings->setSeo($seo);
            foreach (['preview', 'logo'] as $slot) {
                if (!isset($prepared[$slot]) && !$remove[$slot]) continue;
                if ($previous = $settings->seoMedia($slot)) $old[] = $previous;
                $settings->setSeoMedia($slot, $prepared[$slot] ?? null);
                if (isset($prepared[$slot])) $this->manager->persist($prepared[$slot]);
            }
            $this->manager->flush();
            foreach ($old as $media) $this->cleanup->schedule($media);
        });
        return [$settings, $old];
    }
}
