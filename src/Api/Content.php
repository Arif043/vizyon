<?php

declare(strict_types=1);

namespace Vizyon\Api;

use Vizyon\Feature\Content\Model\MediaValueResolver;

/** Read-only convenience view of CMS documents; never queries persistence or renders HTML. */
final class Content
{
    private MediaValueResolver $media;
    private ?string $instanceId = null;
    private ?self $generalView = null;

    /** Accepts page sections, document-owned media (map or list), and optional general custom content. */
    public function __construct(private array $values = [], array $media = [], private readonly array $generalContent = [])
    {
        $this->media = new MediaValueResolver($media);
    }

    /** Wraps a public CmsReader page; a missing page becomes an empty view, never a preview. */
    public static function fromPage(?array $page, array $generalContent = []): self
    {
        return new self(self::map($page['sections'] ?? null), self::map($page['media'] ?? null), $generalContent);
    }

    /** Wraps general custom content or a blog post, each with its own elements and media. */
    public static function fromElements(?array $document): self
    {
        return new self(self::map($document['elements'] ?? null), self::map($document['media'] ?? null));
    }

    /** Resolves path segments while transparently unwrapping single container instances. */
    public function value(string ...$path): mixed
    {
        $value = $this->values;
        foreach ($path as $key) {
            if (self::instance($value)) $value = $value['elements'];
            if (!is_array($value) || !array_key_exists($key, $value)) return null;
            $value = $value[$key];
        }
        return $value;
    }

    /** Returns trimmed text or null, leaving escaping and website fallbacks to the caller. */
    public function text(string ...$path): ?string { return self::filled($this->value(...$path)); }

    /** Returns finite numeric values without coercing strings or losing zero. */
    public function number(string ...$path): int|float|null
    {
        $value = $this->value(...$path);
        return is_int($value) || (is_float($value) && is_finite($value)) ? $value : null;
    }

    /** Returns a valid ISO calendar date; formatting remains a website concern. */
    public function date(string ...$path): ?string
    {
        $value = $this->text(...$path);
        if ($value === null || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/D', $value, $parts)) return null;
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $value : null;
    }

    /** Returns the URL of a CMS link value; labels remain accessible through value(). */
    public function link(string ...$path): ?string
    {
        $value = $this->value(...$path);
        return is_array($value) ? self::filled($value['url'] ?? null) : null;
    }

    /** @return array{src: string, alt: string, mobile: array{src: string, alt: string}|null}|null */
    public function image(string ...$path): ?array { return $this->media->image($this->value(...$path)); }

    /** @return array{src: string, mobile: array{src: string}|null}|null */
    public function video(string ...$path): ?array { return $this->media->video($this->value(...$path)); }

    /** @return list<array{src: string, alt: string, mobile: array{src: string, alt: string}|null}> */
    public function images(string ...$path): array
    {
        $items = $this->value(...$path);
        if (!is_array($items) || !array_is_list($items)) return [];
        $images = [];
        foreach ($items as $item) if (($image = $this->media->image($item)) !== null) $images[] = $image;
        return $images;
    }

    /** Scopes a section or a single container, without changing the parent view. */
    public function container(string ...$path): ?self
    {
        $value = $this->value(...$path);
        if (self::instance($value)) return $this->scope($value['elements'], $value['id']);
        if (!is_array($value) || array_is_list($value)) return null;
        if (array_key_exists('id', $value) && array_key_exists('elements', $value)) return null;
        return $this->scope($value);
    }

    /** @return list<self> Saved order and stable instance IDs are preserved. */
    public function containers(string ...$path): array
    {
        $items = $this->value(...$path);
        if (!is_array($items) || !array_is_list($items)) return [];
        $scopes = [];
        foreach ($items as $item) if (self::instance($item)) $scopes[] = $this->scope($item['elements'], $item['id']);
        return $scopes;
    }

    /** Returns the stable ID of a scoped container, not its position. */
    public function id(): ?string { return $this->instanceId; }

    /** Returns an independent general-content scope using only its own media. */
    public function general(): self { return $this->generalView ??= self::fromElements($this->generalContent); }

    /** Convenience equivalent of general()->text(), also supporting numeric contact values. */
    public function generalText(string ...$path): ?string
    {
        $general = $this->general(); $number = $general->number(...$path);
        return $number !== null ? (string) $number : $general->text(...$path);
    }

    /** Convenience equivalent of general()->link(). */
    public function generalLink(string ...$path): ?string { return $this->general()->link(...$path); }

    private function scope(array $values, ?string $id = null): self
    {
        $scope = clone $this; $scope->values = $values; $scope->instanceId = $id;
        return $scope;
    }

    private static function instance(mixed $value): bool
    {
        return is_array($value) && is_string($value['id'] ?? null) && $value['id'] !== '' && is_array($value['elements'] ?? null);
    }
    private static function map(mixed $value): array { return is_array($value) ? $value : []; }
    private static function filled(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
