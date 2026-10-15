<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use Vizyon\Shared\Http\ApiException;
use Psr\Http\Message\UploadedFileInterface;

/** Checks actual file content, not client extensions or browser MIME types. */
final class UploadValidator
{
    /** Rejects missing, partial or excessively large uploads before moving them. */
    public function check(?UploadedFileInterface $file): UploadedFileInterface
    {
        if ($file === null || $file->getError() !== UPLOAD_ERR_OK) {
            throw new ApiException(422, 'invalid_upload', 'Die Datei konnte nicht hochgeladen werden. Bitte erneut auswählen.');
        }
        if (($file->getSize() ?? 0) < 1 || $file->getSize() > 100 * 1024 * 1024) {
            throw new ApiException(422, 'upload_too_large', 'Dateien dürfen maximal 100 MB groß sein.');
        }
        return $file;
    }

    /** Accepts bounded raster images and local MP4/MOV/WebM containers. */
    public function kind(string $path, bool $favicon): string
    {
        if (filesize($path) > 100 * 1024 * 1024) throw new ApiException(422, 'upload_too_large', 'Dateien dürfen maximal 100 MB groß sein.');
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $size = @getimagesize($path);
            if ($size === false || $size[0] * $size[1] > 16000000 || filesize($path) > 20 * 1024 * 1024) {
                throw new ApiException(422, 'invalid_image', 'Bitte ein Bild mit maximal 16 Megapixeln und 20 MB auswählen.');
            }
            if ($favicon && ($size[0] !== $size[1] || $size[0] < 512)) {
                throw new ApiException(422, 'invalid_favicon', 'Bitte ein quadratisches Bild mit mindestens 512 × 512 Pixeln auswählen oder zuschneiden.',
                    ['favicon' => 'Quadratisches Bild mit mindestens 512 × 512 Pixeln erforderlich.']);
            }
            return 'image';
        }
        if (!$favicon && in_array($mime, ['video/mp4', 'video/quicktime', 'video/webm', 'video/x-matroska'], true)) return 'video';
        throw new ApiException(422, 'unsupported_media', $favicon
            ? 'Bitte ein PNG-, JPEG- oder WebP-Bild als Favicon auswählen.' : 'Unterstützt werden PNG, JPEG, WebP, MP4, MOV und WebM.');
    }
}
