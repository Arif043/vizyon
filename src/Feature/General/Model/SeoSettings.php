<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/** Validated website-wide head metadata, never executable HTML. */
final readonly class SeoSettings
{
    private const LIMITS = ['description' => 500, 'author' => 200, 'robots' => 32,
        'ogSiteName' => 200, 'twitterCard' => 32, 'twitterSite' => 16,
        'titleTemplate' => 300, 'websiteName' => 200, 'websiteAlternateName' => 200,
        'publisherName' => 200, 'previewAlt' => 300, 'googleVerification' => 256];
    public const LOCALIZED = ['description', 'titleTemplate', 'ogSiteName', 'websiteName', 'websiteAlternateName', 'previewAlt'];

    private function __construct(public array $values) {}

    /** Validates a complete metadata update; empty fields remove their tags. */
    public static function fromInput(mixed $input): self
    {
        if (!is_array($input) || array_diff(array_keys($input), [...array_keys(self::LIMITS), 'translations'])) {
            self::invalid(['seo' => 'Die SEO-Einstellungen enthalten unbekannte Felder oder ein ungültiges Datenformat. Bitte das Dashboard neu laden.']);
        }
        $values = [];
        $errors = [];
        foreach (self::LIMITS as $key => $limit) {
            $values[$key] = self::text($input[$key] ?? '', $key, $limit, $errors, array_key_exists($key, $input) && $input[$key] === null);
        }
        self::choices($values, $errors);
        $values['translations'] = self::translations($input['translations'] ?? [], $errors);
        if ($errors) self::invalid($errors);
        return new self($values);
    }

    private static function text(mixed $value, string $key, int $limit, array &$errors, bool $explicitNull): string
    {
        if (!is_string($value) || $explicitNull) { $errors[$key] = 'Bitte einen Text eingeben oder das Feld leer lassen.'; return ''; }
        $value = preg_replace('/[\r\n\t]+/', ' ', $value);
        if ($value === null || !preg_match('/\A[^\p{C}<>]*\z/u', $value)) {
            $errors[$key] = $key === 'googleVerification' ? 'Nur den Verifizierungscode einfügen, nicht den vollständigen HTML-Tag.' : 'Bitte nur Text ohne HTML-Tags oder Steuerzeichen eingeben.';
            return '';
        }
        $value = trim($value);
        if (!preg_match('/\A.{0,' . $limit . '}\z/us', $value)) $errors[$key] = 'Maximal ' . $limit . ' Zeichen erlaubt.';
        return $value;
    }

    /** Resolves locale overrides; empty translated fields inherit the general value. */
    public function localized(?string $locale): self
    {
        $values = $this->values;
        foreach ($values['translations'][$locale ?? ''] ?? [] as $key => $value) {
            if ($value !== '') $values[$key] = $value;
        }
        return new self($values);
    }

    private static function translations(mixed $translations, array &$errors): array
    {
        if (!is_array($translations) || count($translations) > 12) { $errors['translations'] = 'Maximal 12 gültige Sprachvarianten sind erlaubt.'; return []; }
        $result = [];
        foreach ($translations as $locale => $fields) {
            if (!isset(PresentationSettings::options()['language'][$locale]) || !is_array($fields)
                || array_diff(array_keys($fields), self::LOCALIZED)) { $errors['translations.' . $locale] = 'Ungültige Sprache oder nicht übersetzbare Felder. Bitte die Sprachvariante prüfen.'; continue; }
            try {
                $validated = self::fromInput($fields)->values;
                $result[$locale] = array_intersect_key($validated, array_flip(self::LOCALIZED));
            } catch (ApiException $error) {
                foreach ($error->fields as $key => $message) $errors['translations.' . $locale . '.' . $key] = $message;
            }
        }
        return $result;
    }

    /** Returns only known name/property descriptors for safe frontend rendering. */
    public function tags(): array
    {
        $mapping = ['description' => ['name', 'description'], 'author' => ['name', 'author'],
            'robots' => ['name', 'robots'], 'ogSiteName' => ['property', 'og:site_name'],
            'twitterCard' => ['name', 'twitter:card'], 'twitterSite' => ['name', 'twitter:site'],
            'googleVerification' => ['name', 'google-site-verification']];
        $tags = [];
        foreach ($mapping as $key => [$attribute, $name]) {
            if ($this->values[$key] !== '') $tags[] = [$attribute => $name, 'content' => $this->values[$key]];
        }
        return $tags;
    }

    private static function choices(array $values, array &$errors): void
    {
        if (!in_array($values['robots'], ['', 'index, follow', 'index, nofollow', 'noindex, follow', 'noindex, nofollow'], true)) $errors['robots'] = 'Bitte eine der angebotenen Suchmaschinen-Regeln auswählen.';
        if (!in_array($values['twitterCard'], ['', 'summary', 'summary_large_image'], true)) $errors['twitterCard'] = 'Bitte eine der angebotenen Vorschauarten auswählen.';
        if (!preg_match('/\A(?:@[A-Za-z0-9_]{1,15})?\z/', $values['twitterSite'])) $errors['twitterSite'] = 'Mit @ beginnen, danach 1–15 Buchstaben, Ziffern oder Unterstriche; keine URL.';
        if ($values['googleVerification'] !== '' && !preg_match('/\A[A-Za-z0-9_-]+\z/', $values['googleVerification'])) $errors['googleVerification'] = 'Nur den Code aus content einfügen: Buchstaben, Ziffern, Unterstriche und Bindestriche.';
        $template = $values['titleTemplate'];
        if ($template !== '' && (!str_contains($template, '{Seitentitel}')
            || preg_match('/[{}]/', str_replace(['{Seitentitel}', '{Website-Name}'], '', $template)))) $errors['titleTemplate'] = 'Bitte {Seitentitel} einfügen. Erlaubt sind nur {Seitentitel} und {Website-Name}, z. B. {Seitentitel} – {Website-Name}.';
    }

    private static function invalid(array $fields): never
    {
        throw new ApiException(422, 'invalid_seo', 'Bitte die markierten SEO-Felder korrigieren. Es wurde nichts gespeichert.', $fields);
    }
}
