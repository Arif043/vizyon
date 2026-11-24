<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Model;

use Vizyon\Shared\Http\ApiException;

/** Names what an unsaved preview shows: a page's metadata or section, a post, a popup or general content. */
final readonly class PreviewTarget
{
    public const KINDS = ['page', 'section', 'post', 'popup', 'general'];
    private const KEY = '/\A[a-z][a-z0-9_]{0,79}\z/';

    private function __construct(public string $kind, public ?string $key, public ?string $locale,
        public ?string $section, public ?string $id) {}

    /** Accepts only known kinds and safe identifiers; the owning editor's service checks access. */
    public static function fromInput(mixed $input): self
    {
        if (!is_array($input) || array_diff(array_keys($input), ['kind', 'key', 'locale', 'section', 'id'])
            || !in_array($input['kind'] ?? null, self::KINDS, true)) self::fail('Bitte einen gültigen Vorschau-Bereich angeben.');
        $kind = $input['kind'];
        $key = self::identifier($input['key'] ?? null, self::KEY, in_array($kind, ['page', 'section', 'post'], true));
        $section = self::identifier($input['section'] ?? null, self::KEY, $kind === 'section');
        $id = self::identifier($input['id'] ?? null, '/\A[a-f0-9]{32}\z/', false);
        $locale = $input['locale'] ?? null;
        if ($locale !== null && (!is_string($locale) || !preg_match('/\A[A-Za-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}\z/', $locale))) self::fail('Bitte eine gültige Inhaltssprache auswählen.');
        return new self($kind, $key, $locale, $section, $id);
    }

    private static function identifier(mixed $value, string $pattern, bool $required): ?string
    {
        if ($value === null && !$required) return null;
        if (!is_string($value) || !preg_match($pattern, $value)) self::fail('Die Vorschau verweist auf einen ungültigen Inhalt.');
        return $value;
    }

    private static function fail(string $message): never { throw new ApiException(422, 'invalid_preview', $message); }
}
