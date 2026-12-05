<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

/**
 * One image block inside a post body: {"figure": {mediaId|upload, alt, caption, size, width, height}}.
 * Only a media reference is stored, never a URL; the server resolves it while rendering.
 */
final class PostImage
{
    /** Quill blot name and Delta embed key. */
    public const NAME = 'figure';
    /** Images per post. */
    public const LIMIT = 30;
    private const KEYS = ['mediaId', 'upload', 'alt', 'caption', 'size', 'width', 'height'];

    /** Validates one embed value; anything outside the contract is rejected, not repaired. */
    public static function valid(mixed $value): bool
    {
        if (!is_array($value) || array_is_list($value) || array_diff(array_keys($value), self::KEYS)
            || isset($value['mediaId']) === isset($value['upload'])) return false;
        if (isset($value['mediaId']) && !self::matches($value['mediaId'], '/\A(?:[0-9a-f]{32}|preview-f[0-9]{1,2})\z/')) return false;
        if (isset($value['upload']) && !self::matches($value['upload'], '/\Af[0-9]{1,2}\z/')) return false;
        foreach (['alt' => 300, 'caption' => 500] as $key => $limit) {
            if (isset($value[$key]) && !self::matches($value[$key], '/\A[^\p{C}]{0,' . $limit . '}\z/u')) return false;
        }
        if (isset($value['size']) && !in_array($value['size'], ['text', 'wide'], true)) return false;
        foreach (['width', 'height'] as $key) {
            if (isset($value[$key]) && (!is_int($value[$key]) || $value[$key] < 1 || $value[$key] > 20000)) return false;
        }
        return true;
    }

    private static function matches(mixed $value, string $pattern): bool
    {
        return is_string($value) && preg_match($pattern, $value) === 1;
    }
}
