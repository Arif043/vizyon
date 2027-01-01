<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Vizyon\Feature\Localization\Model\WebsitePath;

/**
 * Validates the optional page of a download offer: whether it has one, its prefix-free path and its plain texts.
 * The website's template `website/download-page` decides how the texts look. Heading and introduction are those
 * of the standard hook; the other hooks (Hooks) replace them.
 */
final class OfferPageInput
{
    /** Longest path, maximum length of each text and the most points under "contents". */
    public const PATH_LENGTH = 160;
    public const CONTENTS = 12;
    private const LIMITS = ['title' => [120, false], 'description' => [300, false], 'eyebrow' => [60, false],
        'heading' => [160, true], 'intro' => [1000, true], 'contents' => [2000, true], 'facts' => [200, false]];

    /** Returns the clean page or notes errors under "page.<field>". */
    public static function read(mixed $input, array &$errors): array
    {
        if (!is_array($input) || !is_bool($input['enabled'] ?? null)) { $errors['page.enabled'] = 'Bitte Ja oder Nein wählen.'; return self::empty(); }
        $page = ['enabled' => $input['enabled'], 'path' => self::path($input['path'] ?? '', $input['enabled'], $errors)];
        foreach (self::LIMITS as $field => [$maximum, $multiline]) $page[$field] = self::text($input[$field] ?? '', $multiline, $maximum, "page.$field", $errors);
        $page['contents'] = self::lines($page['contents'], $errors);
        return $page;
    }

    /** The page of an offer that has none yet. */
    public static function empty(): array
    {
        return ['enabled' => false, 'path' => '', 'title' => '', 'description' => '', 'eyebrow' => '', 'heading' => '', 'intro' => '', 'contents' => [], 'facts' => ''];
    }

    /** The texts for the website template with those of a hook; empty ones fall back to the standard texts, title and description. */
    public static function view(?array $page, string $path, string $title, string $description, array $hook): array
    {
        $page = [...self::empty(), ...($page ?? [])];
        return ['path' => $path, 'title' => $page['title'] ?: $title, 'description' => $page['description'], 'eyebrow' => $page['eyebrow'],
            'heading' => $hook['heading'] ?: ($page['heading'] ?: $title), 'intro' => $hook['intro'] ?: ($page['intro'] ?: $description),
            'contents' => $page['contents'], 'facts' => $page['facts']];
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

    /** Plain text up to a length; problems are noted under `$key`. Also reads the texts of hooks. */
    public static function text(mixed $value, bool $multiline, int $maximum, string $key, array &$errors): string
    {
        if (is_array($value) && $key === 'page.contents' && array_is_list($value)) $value = implode("\n", array_map(static fn ($line) => is_string($line) ? $line : "\0", $value));
        $pattern = $multiline ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || preg_match($pattern, str_replace("\r\n", "\n", $value))) {
            $errors[$key] = 'Bitte nur Text ohne Steuerzeichen eingeben.';
            return '';
        }
        $value = trim(str_replace("\r\n", "\n", $value));
        if (mb_strlen($value) > $maximum) $errors[$key] = "Höchstens {$maximum} Zeichen.";
        return $value;
    }
}
