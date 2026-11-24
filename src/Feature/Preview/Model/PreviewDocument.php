<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Model;

/**
 * A validated, never persisted website state: the page it is shown on plus the documents that
 * replace stored content there. Unset parts fall back to what the website currently shows.
 */
final readonly class PreviewDocument
{
    /** Each override uses the shape of the matching public reader (page, post, general content, popup). */
    public function __construct(public string $pageKey, public string $locale, public ?array $content = null,
        public ?array $post = null, public ?array $generalContent = null, public ?array $popup = null) {}

    /** Overrides for the website page renderer; post previews travel inside the route match instead. */
    public function overrides(): array
    {
        return array_filter(['content' => $this->content, 'generalContent' => $this->generalContent, 'popup' => $this->popup,
            'preview' => true], static fn ($value) => $value !== null);
    }

    /** Session form; restored by fromArray(). */
    public function toArray(): array { return get_object_vars($this); }

    /** Restores a stored preview; malformed session data yields null instead of a broken render. */
    public static function fromArray(mixed $data): ?self
    {
        if (!is_array($data) || !is_string($data['pageKey'] ?? null) || !is_string($data['locale'] ?? null)) return null;
        foreach (['content', 'post', 'generalContent', 'popup'] as $part) if (isset($data[$part]) && !is_array($data[$part])) return null;
        return new self($data['pageKey'], $data['locale'], $data['content'] ?? null, $data['post'] ?? null,
            $data['generalContent'] ?? null, $data['popup'] ?? null);
    }
}
