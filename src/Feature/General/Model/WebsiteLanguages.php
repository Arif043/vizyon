<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates enabled locales and keeps URL prefixes stable across language changes. */
final class WebsiteLanguages
{
    private const PREFIXES = ['de-DE' => 'de', 'de-AT' => 'de-at', 'de-CH' => 'de-ch',
        'en-GB' => 'en', 'en-US' => 'en-us', 'fr-FR' => 'fr', 'es-ES' => 'es',
        'it-IT' => 'it', 'nl-NL' => 'nl', 'pt-PT' => 'pt', 'pl-PL' => 'pl', 'tr-TR' => 'tr'];

    /** Validates the list and requires its default to be an enabled language. */
    public static function validate(mixed $languages, ?string $default): array
    {
        if (!is_array($languages) || !array_is_list($languages) || count($languages) > count(self::PREFIXES)) self::invalid('languages');
        foreach ($languages as $locale) {
            if (!is_string($locale) || !isset(self::PREFIXES[$locale])) self::invalid('languages');
        }
        if (count(array_unique($languages)) !== count($languages)) self::invalid('languages');
        if (($languages === [] && $default !== null) || ($languages !== [] && !in_array($default, $languages, true))) self::invalid('language');
        return $languages;
    }

    /** Enriches legacy single-language JSON without mutating the database. */
    public static function normalize(array $values): array
    {
        $values['languages'] ??= empty($values['language']) ? [] : [$values['language']];
        return $values;
    }

    /** Exposes a portable website routing policy, not routes for the CMS itself. */
    public static function policy(array $presentation): array
    {
        $presentation = self::normalize($presentation);
        $labels = PresentationSettings::options()['language'];
        return ['defaultLocale' => $presentation['language'], 'prefixMode' => 'auto',
            'multilingual' => count($presentation['languages']) > 1,
            'languages' => array_map(static fn (string $locale): array => ['locale' => $locale,
                'prefix' => self::PREFIXES[$locale], 'label' => $labels[$locale]], $presentation['languages'])];
    }

    private static function invalid(string $field): never
    {
        throw new ApiException(422, 'invalid_presentation', 'Bitte aktive Website-Sprachen und Standardsprache prüfen.',
            [$field => $field === 'language' ? 'Die Standardsprache muss eine der aktiven Sprachen sein.' : 'Bitte gültige Sprachen ohne Duplikate auswählen.']);
    }
}
