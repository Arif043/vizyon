<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use GdImage;
use RuntimeException;
use Vizyon\Feature\Media\Model\{FaviconSet, Media};

/** Generates every favicon derivative before the caller publishes any database reference. */
final class FaviconOptimizer
{
    /** Shares the private, ID-scoped staging directory with the normal media pipeline. */
    public function __construct(private MediaStorage $storage) {}

    /** Re-encodes sanitized pixels without retaining the uploaded original or producing WebP. */
    public function optimize(Media $media, GdImage $image): void
    {
        foreach (FaviconSet::PNG as [$extension, $size]) {
            $path = $this->storage->path($media->id(), $extension);
            if (!imagepng($this->resize($image, $size, $size === 180), $path, 9)) throw new RuntimeException('Icon encoding failed.');
            $dimensions = @getimagesize($path);
            if ($dimensions === false || $dimensions[0] !== $size || $dimensions[1] !== $size) throw new RuntimeException('Invalid generated icon.');
            chmod($path, 0600);
        }
        $this->write($media, 'ico', $this->ico($media));
        $icons = [];
        foreach ([192, 512] as $size) $icons[] = ['src' => 'icon' . $size, 'type' => 'image/png', 'sizes' => $size . 'x' . $size, 'purpose' => 'any'];
        $this->write($media, 'webmanifest', json_encode(['icons' => $icons], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        $media->markFaviconSet();
    }

    private function resize(GdImage $source, int $size, bool $opaque): GdImage
    {
        $image = imagecreatetruecolor($size, $size);
        imagealphablending($image, false); imagesavealpha($image, !$opaque);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, $opaque ? 0 : 127));
        if ($opaque) imagealphablending($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $size, $size, imagesx($source), imagesy($source));
        return $image;
    }

    private function ico(Media $media): string
    {
        $directory = ''; $images = ''; $offset = 6 + 3 * 16;
        foreach (['icon16', 'icon', 'icon48'] as $variant) {
            [$extension, $size] = FaviconSet::PNG[$variant];
            $png = file_get_contents($this->storage->path($media->id(), $extension));
            $directory .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($png), $offset);
            $images .= $png; $offset += strlen($png);
        }
        return pack('vvv', 0, 1, 3) . $directory . $images;
    }

    private function write(Media $media, string $extension, string $contents): void
    {
        $path = $this->storage->path($media->id(), $extension);
        if (file_put_contents($path, $contents) !== strlen($contents)) throw new RuntimeException('Icon set encoding failed.');
        chmod($path, 0600);
    }
}
