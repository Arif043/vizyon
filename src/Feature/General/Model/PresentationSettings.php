<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;
use DateTimeZone;

/** Explicit website presentation choices; unset values never invent defaults. */
final readonly class PresentationSettings
{
    private const LANGUAGES = ['de-DE' => 'Deutsch (Deutschland)', 'de-AT' => 'Deutsch (Österreich)',
        'de-CH' => 'Deutsch (Schweiz)', 'en-GB' => 'English (UK)', 'en-US' => 'English (US)',
        'fr-FR' => 'Français', 'es-ES' => 'Español', 'it-IT' => 'Italiano', 'nl-NL' => 'Nederlands',
        'pt-PT' => 'Português', 'pl-PL' => 'Polski', 'tr-TR' => 'Türkçe'];
    private const DATES = ['day_month_year' => '09.10.2026', 'iso' => '2026-10-09',
        'month_day_year' => '10/09/2026'];
    private const TIMES = ['24h' => '24 Stunden (14:30)', '12h' => '12 Stunden (2:30 PM)'];

    private function __construct(public array $values, public bool $explicitLanguages) {}

    /** Returns central choices shared by validation and the native select controls. */
    public static function options(): array
    {
        return ['language' => self::LANGUAGES, 'timezone' => array_combine(
            DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()),
            'dateFormat' => self::DATES, 'timeFormat' => self::TIMES];
    }

    /** Represents legacy installations without writing any start values. */
    public static function emptyValues(): array
    {
        return array_fill_keys(['language', 'timezone', 'dateFormat', 'timeFormat'], null);
    }

    /** Requires explicit initial choices without changing optional legacy update semantics. */
    public static function forSetup(mixed $input): self
    {
        $settings = self::fromInput($input);
        foreach (array_keys(self::emptyValues()) as $field) {
            if ($settings->values[$field] === null) self::invalid($field, 'Bitte diesen Wert für die Ersteinrichtung auswählen.');
        }
        return $settings;
    }

    /** Validates a complete update against supported languages, zones and format IDs. */
    public static function fromInput(mixed $input): self
    {
        $options = self::options();
        if (!is_array($input) || array_diff(array_keys($input), [...array_keys($options), 'languages'])
            || array_diff(array_keys($options), array_keys($input))) self::invalid('presentation', 'Bitte alle vier Darstellungsfelder angeben.');
        $values = [];
        foreach ($options as $field => $choices) {
            $value = $input[$field];
            if (!is_string($value) || ($value !== '' && !isset($choices[$value]))) self::invalid($field, 'Bitte einen gültigen Auswahlwert verwenden.');
            $values[$field] = $value === '' ? null : $value;
        }
        $explicit = array_key_exists('languages', $input);
        $languages = $explicit ? $input['languages'] : ($values['language'] === null ? [] : [$values['language']]);
        $values['languages'] = WebsiteLanguages::validate($languages, $values['language']);
        return new self($values, $explicit);
    }

    private static function invalid(string $field, string $message): never
    {
        throw new ApiException(422, 'invalid_presentation', 'Bitte Sprache und Darstellung prüfen.', [$field => $message]);
    }
}
