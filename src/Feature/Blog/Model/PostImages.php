<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

/** Moves the image blocks of a post body through the same media pipeline as configured image elements. */
final class PostImages
{
    /** Body images are ordinary image elements whose alternative text may stay empty. */
    public const DEFINITION = ['type' => 'image', 'optionalAlt' => true];

    /**
     * Checks each reference with $accept(definition, value, path), the SectionMedia/PreviewMedia contract.
     * Caption and size are kept; client-sent pixel sizes are dropped.
     */
    public static function accept(?array $delta, callable $accept): ?array
    {
        return self::map($delta, static function (array $image, int $index) use ($accept): array {
            $source = array_intersect_key($image, array_flip(['mediaId', 'upload', 'alt']));
            $extra = ['size' => $image['size'] ?? 'text'] + (trim($image['caption'] ?? '') === '' ? [] : ['caption' => trim($image['caption'])]);
            return [...$accept(PostImages::DEFINITION, $source, 'body.images.' . $index), ...$extra];
        });
    }

    /** Replaces upload tokens with stored media IDs and records the real pixel size of each image. */
    public static function resolve(?array $delta, callable $reference, callable $measure): ?array
    {
        return self::map($delta, static function (array $image) use ($reference, $measure): array {
            $image = $reference($image);
            return [...$image, ...$measure($image['mediaId'])];
        });
    }

    private static function map(?array $delta, callable $change): ?array
    {
        if ($delta === null) return null;
        $index = 0;
        foreach ($delta['ops'] as &$op) {
            if (is_array($op['insert'])) $op['insert'][PostImage::NAME] = $change($op['insert'][PostImage::NAME], $index++);
        }
        unset($op);
        return $delta;
    }
}
