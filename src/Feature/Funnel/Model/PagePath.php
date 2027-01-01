<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Vizyon\Feature\Localization\Model\WebsitePath;

/** The address of a funnel page: a safe, lowercase path that is neither the homepage nor reserved for the CMS. */
final class PagePath
{
    public const LENGTH = 160;

    /** Returns the clean path or "" and notes an error under `$field`; an empty input stays empty. */
    public static function read(mixed $value, string $field, array &$errors): string
    {
        $path = is_string($value) ? trim($value) : '';
        if ($path === '') return '';
        if ($path[0] !== '/') $path = '/' . $path;
        if (strlen($path) > self::LENGTH || preg_match('~\A(?:/[a-z0-9]+(?:-[a-z0-9]+)*)+\z~', $path) !== 1) {
            $errors[$field] = 'Bitte einen Pfad wie /checkliste-umzug eingeben: Kleinbuchstaben, Ziffern und Bindestriche, Abschnitte mit /.';
            return '';
        }
        if (WebsitePath::reserved($path)) { $errors[$field] = 'Dieser Pfad gehört dem CMS. Bitte einen anderen wählen.'; return ''; }
        return $path;
    }

    /** A path made from a title, such as "/umzug-checkliste-danke". */
    public static function suggest(string $title, string $role): string
    {
        $slug = strtr(mb_strtolower($title), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e', 'è' => 'e', 'à' => 'a', 'ç' => 'c']);
        $slug = trim(substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-'), 0, 80), '-') ?: 'funnel';
        $suffix = ['optin' => '', 'sales' => '', 'bridge' => '-weiter', 'thanks' => '-danke', 'upsell' => '-extra', 'downsell' => '-angebot', 'apply' => '-bewerbung'][$role] ?? '';
        $path = "/{$slug}{$suffix}";
        return WebsitePath::reserved($path) ? "/seite{$path}" : $path;
    }
}
