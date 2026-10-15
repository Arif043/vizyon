<?php

declare(strict_types=1);

namespace Vizyon\Feature\Media\Model;

/** Defines the complete, server-generated icon family and its public descriptors. */
final class FaviconSet
{
    public const PNG = ['icon16' => ['icon16.png', 16], 'icon' => ['png', 32],
        'icon48' => ['icon48.png', 48], 'apple' => ['apple.png', 180],
        'icon192' => ['icon192.png', 192], 'icon512' => ['icon512.png', 512]];

    /** Lists all owned files, including the icon manifest and multi-resolution ICO. */
    public static function extensions(): array
    {
        return [...array_column(self::PNG, 0), 'ico', 'webmanifest'];
    }

    /** Returns bounded file variants; callers never accept arbitrary extensions. */
    public static function file(string $variant): ?array
    {
        if (isset(self::PNG[$variant])) return ['extension' => self::PNG[$variant][0], 'mime' => 'image/png'];
        return match ($variant) {
            'ico' => ['extension' => 'ico', 'mime' => 'image/vnd.microsoft.icon'],
            'manifest' => ['extension' => 'webmanifest', 'mime' => 'application/manifest+json'],
            default => null,
        };
    }

    /** Provides website-wide link descriptors, retaining compatibility with existing icons. */
    public static function links(?array $media): array
    {
        if (empty($media['faviconUrl'])) return [];
        if (empty($media['faviconSet'])) return [['rel' => 'icon', 'type' => 'image/png', 'sizes' => '32x32', 'href' => $media['faviconUrl']]];
        $base = substr($media['faviconUrl'], 0, -strlen('icon'));
        return [['rel' => 'icon', 'type' => 'image/vnd.microsoft.icon', 'sizes' => '16x16 32x32 48x48', 'href' => $base . 'ico'],
            ['rel' => 'icon', 'type' => 'image/png', 'sizes' => '32x32', 'href' => $base . 'icon'],
            ['rel' => 'apple-touch-icon', 'sizes' => '180x180', 'href' => $base . 'apple'],
            ['rel' => 'manifest', 'href' => $base . 'manifest']];
    }
}
