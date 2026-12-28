<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Feature\Localization\Model\WebsitePath;

/**
 * Validates the optional page of a download offer: whether it has one, its prefix-free path and its plain texts.
 * The website's template `website/download-page` decides how the texts look. `headingB` and `introB` are the
 * second variant of a split test: half of the visitors see them in place of heading and introduction.
 */
final class OfferPageInput
{
    /** Longest path, maximum length of each text and the most points under "contents". */
    public const PATH_LENGTH = 160;
    public const CONTENTS = 12;
    private const LIMITS = ['title' => [120, false], 'description' => [300, false], 'eyebrow' => [60, false],
        'heading' => [160, true], 'intro' => [1000, true], 'contents' => [2000, true], 'facts' => [200, false],
        'headingB' => [160, true], 'introB' => [1000, true]];

    /** Returns the clean page or notes errors under "page.<field>". */
    public static function read(mixed $input, array &$errors): array
    {
        if (!is_array($input) || !is_bool($input['enabled'] ?? null)) { $errors['page.enabled'] = 'Bitte Ja oder Nein wählen.'; return self::empty(); }
        $page = ['enabled' => $input['enabled'], 'path' => self::path($input['path'] ?? '', $input['enabled'], $errors)];
        foreach (self::LIMITS as $field => [$maximum, $multiline]) $page[$field] = self::text($input[$field] ?? '', $multiline, $maximum, $field, $errors);
        $page['contents'] = self::lines($page['contents'], $errors);
        return $page;
    }

    /** The page of an offer that has none yet. */
    public static function empty(): array
    {
        return ['enabled' => false, 'path' => '', 'title' => '', 'description' => '', 'eyebrow' => '', 'heading' => '', 'intro' => '', 'contents' => [], 'facts' => '',
            'headingB' => '', 'introB' => ''];
    }

    /** The texts for the website template; empty ones fall back to title and description, variant "b" swaps in its texts. */
    public static function view(?array $page, string $path, string $title, string $description, string $variant = 'a'): array
    {
        $page = [...self::empty(), ...($page ?? [])]; $second = $variant === 'b';
        return ['path' => $path, 'title' => $page['title'] ?: $title, 'description' => $page['description'], 'eyebrow' => $page['eyebrow'],
            'heading' => ($second ? $page['headingB'] : '') ?: ($page['heading'] ?: $title),
            'intro' => ($second ? $page['introB'] : '') ?: ($page['intro'] ?: $description), 'contents' => $page['contents'], 'facts' => $page['facts']];
    }

    /** Notes the UTC day a split test started: whenever variant B's texts change, counting starts anew. */
    public static function stamp(array $page, ?array $before): array
    {
        $same = ($before['headingB'] ?? '') === $page['headingB'] && ($before['introB'] ?? '') === $page['introB'];
        $page['testSince'] = $same && isset($before['testSince']) ? $before['testSince'] : gmdate('Y-m-d');
        return $page;
    }

    /** True when the page runs a split test: variant B has its own heading or introduction. */
    public static function tested(?array $page): bool
    {
        return $page !== null && ($page['enabled'] ?? false) && (($page['headingB'] ?? '') !== '' || ($page['introB'] ?? '') !== '');
    }

    /** A page needs a safe, lowercase path that is not the homepage and not reserved for the CMS. */
    private static function path(mixed $value, bool $enabled, array &$errors): string
    {
        $path = is_string($value) ? trim($value) : '';
        if ($path !== '' && $path[0] !== '/') $path = '/' . $path;
        if ($path === '' && !$enabled) return '';
        $valid = strlen($path) <= self::PATH_LENGTH && preg_match('~\A(?:/[a-z0-9]+(?:-[a-z0-9]+)*)+\z~', $path) === 1;
        if (!$valid) $errors['page.path'] = 'Bitte einen Pfad wie /checkliste-umzug eingeben: Kleinbuchstaben, Ziffern und Bindestriche, Abschnitte mit /.';
        elseif (WebsitePath::reserved($path) || preg_match('~\A/downloads(?:/|\z)~', $path)) $errors['page.path'] = 'Dieser Pfad gehört dem CMS. Bitte einen anderen wählen.';
        return $valid ? $path : '';
    }

    /** One point per non-empty line; at most CONTENTS. @return list<string> */
    private static function lines(string $text, array &$errors): array
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), static fn (string $line) => $line !== ''));
        if (count($lines) > self::CONTENTS) $errors['page.contents'] = 'Höchstens ' . self::CONTENTS . ' Punkte, einer pro Zeile.';
        return $lines;
    }

    private static function text(mixed $value, bool $multiline, int $maximum, string $field, array &$errors): string
    {
        if (is_array($value) && $field === 'contents' && array_is_list($value)) $value = implode("\n", array_map(static fn ($line) => is_string($line) ? $line : "\0", $value));
        $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match($pattern, str_replace("\r\n", "\n", $value))) {
            $errors["page.$field"] = 'Bitte nur Text ohne Steuerzeichen eingeben.';
            return '';
        }
        $value = trim(str_replace("\r\n", "\n", $value));
        if (mb_strlen($value) > $maximum) $errors["page.$field"] = "Höchstens {$maximum} Zeichen.";
        return $value;
    }
}
