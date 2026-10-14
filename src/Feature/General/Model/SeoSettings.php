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
        if (!is_array($input) || array_diff(array_keys($input), [...array_keys(self::LIMITS), 'translations'])) self::invalid();
        $values = [];
        foreach (self::LIMITS as $key => $limit) {
            $value = array_key_exists($key, $input) ? $input[$key] : '';
            if (!is_string($value)) self::invalid();
            $value = trim(preg_replace('/[\r\n\t]+/', ' ', $value));
            if (!preg_match('/\A[^\p{C}<>]{0,' . $limit . '}\z/u', $value)) self::invalid();
            $values[$key] = $value;
        }
        self::choices($values);
        $values['translations'] = self::translations($input['translations'] ?? []);
        return new self($values);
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

    private static function translations(mixed $translations): array
    {
        if (!is_array($translations) || count($translations) > 12) self::invalid();
        $result = [];
        foreach ($translations as $locale => $fields) {
            if (!isset(PresentationSettings::options()['language'][$locale]) || !is_array($fields)
                || array_diff(array_keys($fields), self::LOCALIZED)) self::invalid();
            $validated = self::fromInput($fields)->values;
            $result[$locale] = array_intersect_key($validated, array_flip(self::LOCALIZED));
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

    private static function choices(array $values): void
    {
        if (!in_array($values['robots'], ['', 'index, follow', 'index, nofollow', 'noindex, follow', 'noindex, nofollow'], true)
            || !in_array($values['twitterCard'], ['', 'summary', 'summary_large_image'], true)
            || !preg_match('/\A(?:@[A-Za-z0-9_]{1,15})?\z/', $values['twitterSite'])) self::invalid();
        if ($values['googleVerification'] !== '' && !preg_match('/\A[A-Za-z0-9_-]+\z/', $values['googleVerification'])) self::invalid();
        $template = $values['titleTemplate'];
        if ($template !== '' && (!str_contains($template, '{Seitentitel}')
            || preg_match('/[{}]/', str_replace(['{Seitentitel}', '{Website-Name}'], '', $template)))) self::invalid();
    }

    private static function invalid(): never
    {
        throw new ApiException(422, 'invalid_seo', 'Bitte die SEO-Felder prüfen: nur Text innerhalb der angegebenen Grenzen und gültige Auswahlwerte verwenden.');
    }
}
