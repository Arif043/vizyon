<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/**
 * Reads where a download request came from: the campaign source (utm_source) or the referring site, the campaign
 * name and the page with the form. Everything is optional and cleaned; odd values become empty, never an error,
 * so a strange link cannot block a download.
 */
final class LeadOrigin
{
    /** Returns source, campaign, entryPath and variant ("a", "b" or ""). */
    public static function read(mixed $input): array
    {
        $input = is_array($input) ? $input : [];
        $variant = $input['variant'] ?? '';
        return ['source' => self::label($input['source'] ?? '', 60), 'campaign' => self::label($input['campaign'] ?? '', 80),
            'entryPath' => self::path($input['entryPath'] ?? ''), 'variant' => in_array($variant, ['a', 'b'], true) ? $variant : ''];
    }

    /** A short lowercase name such as "newsletter", "google" or "linkedin.com". */
    private static function label(mixed $value, int $maximum): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) return '';
        $value = mb_strtolower(trim($value));
        return preg_match('/\A[\p{L}\p{N}][\p{L}\p{N} ._+-]*\z/u', $value) === 1 && mb_strlen($value) <= $maximum ? $value : '';
    }

    /** A path of the website without query string or fragment. */
    private static function path(mixed $value): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || strlen($value) > 200) return '';
        return preg_match('~\A/(?!/)[^\s?#\x00-\x1F\x7F\\\\]*\z~', $value) === 1 ? $value : '';
    }
}
