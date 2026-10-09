<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Service;

use Vizyon\Feature\Media\Model\Media;
use GdImage;
use RuntimeException;

/** Re-encodes raster images with transparency and no embedded metadata. */
final class ImageOptimizer
{
    /** Receives private storage shared with uploads and delivery. */
    public function __construct(private MediaStorage $storage) {}

    /** Writes WebP plus a small lossless compatibility icon when requested. */
    public function optimize(Media $media): void
    {
        $source = $this->storage->path($media->id(), 'source');
        $image = @imagecreatefromstring(file_get_contents($source));
        if (!$image instanceof GdImage) throw new RuntimeException('Image decoding failed.');
        $image = $this->orient($image, $source);
        $scaled = $this->resize($image, $media->isFavicon() ? 256 : 2560);
        $output = $this->storage->path($media->id(), 'webp');
        imagewebp($scaled, $output, 82);
        $this->verify($output, 'image/webp');
        if ($media->isFavicon()) {
            $icon = $this->icon($scaled);
            $path = $this->storage->path($media->id(), 'png');
            imagepng($icon, $path, 9);
            $this->verify($path, 'image/png');
        }
    }

    private function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        return $image;
    }

    private function resize(GdImage $image, int $maximum): GdImage
    {
        $ratio = min(1, $maximum / max(imagesx($image), imagesy($image)));
        $width = max(1, (int) round(imagesx($image) * $ratio));
        $height = max(1, (int) round(imagesy($image) * $ratio));
        $result = $this->canvas($width, $height);
        imagecopyresampled($result, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
        return $result;
    }

    private function icon(GdImage $image): GdImage
    {
        $icon = $this->canvas(32, 32);
        $ratio = 32 / max(imagesx($image), imagesy($image));
        $width = max(1, (int) round(imagesx($image) * $ratio));
        $height = max(1, (int) round(imagesy($image) * $ratio));
        imagecopyresampled($icon, $image, (int) ((32 - $width) / 2), (int) ((32 - $height) / 2),
            0, 0, $width, $height, imagesx($image), imagesy($image));
        return $icon;
    }

    private function orient(GdImage $image, string $path): GdImage
    {
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($path)['Orientation'] ?? 1) : 1;
        if (in_array($orientation, [2, 4, 5, 7], true)) imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        $angle = match ($orientation) { 3 => 180, 5, 6 => -90, 7, 8 => 90, default => 0 };
        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    private function verify(string $path, string $mime): void
    {
        if (!is_file($path) || filesize($path) === 0 || (new \finfo(FILEINFO_MIME_TYPE))->file($path) !== $mime) {
            throw new RuntimeException('Image encoding failed.');
        }
        chmod($path, 0600);
    }
}
