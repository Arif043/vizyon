<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

/** Converts titles into one bounded, safe URL segment without accepting paths or markup. */
final class PostSlug
{
    /** Produces readable German transliterations and an ASCII fallback. */
    public static function fromTitle(string $title): string
    {
        $title = strtr($title, ['Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $ascii = function_exists('iconv') ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $title) : $title;
        $ascii = str_replace([chr(96), "'", '"', '^', '~'], '', $ascii ?: '');
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $ascii ?: '') ?? '', '-'));
        return rtrim(substr($slug ?: 'beitrag', 0, 140), '-');
    }
    /** Appends collision suffixes within the schema's maximum length. */
    public static function candidate(string $base, int $number): string { return $number === 1 ? $base : $base . '-' . $number; }
    /** Recognizes exactly one canonical URL segment. */
    public static function valid(string $slug): bool { return strlen($slug) <= 160 && (bool) preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $slug); }
}
