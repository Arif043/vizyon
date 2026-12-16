<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates complete Quill documents with text and image blocks, never change operations or executable HTML. */
final class RichText
{
    /** Languages a code block may name, with their label; `plain` names none. */
    public const LANGUAGES = ['plain' => '', 'bash' => 'Bash', 'css' => 'CSS', 'dart' => 'Dart', 'html' => 'HTML', 'java' => 'Java',
        'javascript' => 'JavaScript', 'json' => 'JSON', 'kotlin' => 'Kotlin', 'php' => 'PHP', 'python' => 'Python', 'sql' => 'SQL',
        'swift' => 'Swift', 'typescript' => 'TypeScript', 'yaml' => 'YAML'];

    /** Allows bounded text inserts and an explicit subset of formatting attributes. */
    public static function validate(mixed $delta): array
    {
        if (!is_array($delta) || array_keys($delta) !== ['ops'] || !is_array($delta['ops'])
            || !array_is_list($delta['ops']) || count($delta['ops']) > 10000) self::fail();
        $encoded = json_encode($delta, JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded === false || strlen($encoded) > 2097152) self::fail();
        $text = ''; $images = 0;
        foreach ($delta['ops'] as $op) {
            if (!is_array($op) || array_diff(array_keys($op), ['insert', 'attributes'])) self::fail();
            if (is_array($op['insert'] ?? null)) { self::image($op, ++$images); continue; }
            if (!is_string($op['insert'] ?? null)
                || !preg_match('//u', $op['insert']) || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/u', $op['insert'])) self::fail();
            self::attributes($op['attributes'] ?? [], $op['insert']);
            $text .= $op['insert'];
            if (strlen($text) > 400004) self::fail();
        }
        if (!str_ends_with($text, "\n") || preg_match_all('/./us', $text) > 100001) self::fail();
        return $delta;
    }
    /** Derives a plain-text compatibility value without trusting a second client payload. */
    public static function text(array $delta): string
    {
        return substr(implode('', array_filter(array_column($delta['ops'], 'insert'), is_string(...))), 0, -1);
    }
    /** An image block stands alone: no formatting attributes, bounded count, strict value contract. */
    private static function image(array $op, int $count): void
    {
        if (isset($op['attributes']) || array_keys($op['insert']) !== [PostImage::NAME] || $count > PostImage::LIMIT
            || !PostImage::valid($op['insert'][PostImage::NAME])) self::fail();
    }
    private static function attributes(mixed $attributes, string $text): void
    {
        if (!is_array($attributes) || array_diff(array_keys($attributes), ['bold', 'italic', 'underline', 'strike', 'code', 'link', 'header', 'list', 'blockquote', 'code-block'])) self::fail();
        foreach ($attributes as $key => $value) {
            $valid = match ($key) {
                'bold', 'italic', 'underline', 'strike', 'code', 'blockquote' => $value === true,
                'code-block' => $value === true || (is_string($value) && isset(self::LANGUAGES[$value])),
                'header' => in_array($value, [2, 3], true), 'list' => in_array($value, ['ordered', 'bullet'], true),
                'link' => is_string($value) && self::link($value),
                default => false,
            };
            if (!$valid) self::fail();
        }
        $blocks = array_intersect_key($attributes, array_flip(['header', 'list', 'blockquote', 'code-block']));
        if (count($blocks) > 1 || ($blocks && trim($text, "\n") !== '')) self::fail();
    }
    private static function link(string $url): bool
    {
        $decoded = rawurldecode($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\p{C}\s<>\\\\]/u', $decoded) || str_starts_with($decoded, '//')) return false;
        if (str_starts_with($url, '/') || str_starts_with($url, '#')) return true;
        $parts = parse_url($url);
        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https', 'mailto', 'tel'], true)
            && !isset($parts['user']) && !isset($parts['pass'])
            && (!in_array(strtolower($parts['scheme']), ['http', 'https'], true) || filter_var($url, FILTER_VALIDATE_URL) !== false);
    }
    private static function fail(): never
    {
        throw new ApiException(422, 'invalid_blog', 'Bitte den Beitragstext prüfen.', ['body' => 'Ungültiger Rich-Text-Inhalt. Erlaubt sind maximal 100.000 Zeichen, die angebotenen Textformatierungen und höchstens 30 Bilder; kein HTML.']);
    }
}
