<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/** Validated website-wide head metadata, never executable HTML. */
final readonly class SeoSettings
{
    private const LIMITS = ['description' => 500, 'author' => 200, 'robots' => 32,
        'ogSiteName' => 200, 'twitterCard' => 32, 'twitterSite' => 16];

    private function __construct(public array $values) {}

    /** Validates a complete metadata update; empty fields remove their tags. */
    public static function fromInput(mixed $input): self
    {
        if (!is_array($input) || array_diff(array_keys($input), array_keys(self::LIMITS))) self::invalid();
        $values = [];
        foreach (self::LIMITS as $key => $limit) {
            $value = array_key_exists($key, $input) ? $input[$key] : '';
            if (!is_string($value)) self::invalid();
            $value = trim(preg_replace('/[\r\n\t]+/', ' ', $value));
            if (!preg_match('/\A[^\p{C}<>]{0,' . $limit . '}\z/u', $value)) self::invalid();
            $values[$key] = $value;
        }
        self::choices($values);
        return new self($values);
    }

    /** Returns only known name/property descriptors for safe frontend rendering. */
    public function tags(): array
    {
        $mapping = ['description' => ['name', 'description'], 'author' => ['name', 'author'],
            'robots' => ['name', 'robots'], 'ogSiteName' => ['property', 'og:site_name'],
            'twitterCard' => ['name', 'twitter:card'], 'twitterSite' => ['name', 'twitter:site']];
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
    }

    private static function invalid(): never
    {
        throw new ApiException(422, 'invalid_seo', 'Bitte die SEO-Felder prüfen: nur Text innerhalb der angegebenen Grenzen und gültige Auswahlwerte verwenden.');
    }
}
