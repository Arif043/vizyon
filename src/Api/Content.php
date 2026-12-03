<?php

declare(strict_types=1);

namespace Vizyon\Api;

use Vizyon\Feature\Content\Model\MediaValueResolver;
use Vizyon\Feature\Visual\Model\FieldMarks;

/** Read-only convenience view of CMS documents; never queries persistence or renders HTML. */
final class Content
{
    private const DATE = '/\A(\d{4})-(\d{2})-(\d{2})\z/D';
    private MediaValueResolver $media;
    private ?string $instanceId = null;
    private ?self $generalView = null;
    private ?FieldMarks $marks = null;
    /** @var list<string> section key, element keys and instance IDs leading to this scope */
    private array $trail = [];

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

    /** Internal: the visual editor's render marks every text, link and medium with its field. */
    public function withMarks(FieldMarks $marks): self
    {
        $view = clone $this; $view->marks = $marks; $view->trail = [];
        return $view;
    }

    /** Resolves path segments while transparently unwrapping single container instances. */
    public function value(string ...$path): mixed
    {
        [$value, $trail] = $this->resolve($path);
        return $this->marks === null ? $value : $this->marks->raw($value, $trail);
    }

    /** Returns trimmed text or null, leaving escaping and website fallbacks to the caller. */
    public function text(string ...$path): ?string
    {
        [$value, $trail] = $this->resolve($path);
        return $this->mark(self::filled($value), $trail);
    }

    /** Returns finite numeric values without coercing strings or losing zero. */
    public function number(string ...$path): int|float|null
    {
        [$value, $trail] = $this->resolve($path);
        if (!is_int($value) && !(is_float($value) && is_finite($value))) return null;
        $this->marks?->probe($trail, $value, 'number');
        return $value;
    }

    /** Returns a valid ISO calendar date; formatting remains a website concern. */
    public function date(string ...$path): ?string
    {
        [$value, $trail] = $this->resolve($path); $value = self::filled($value);
        if ($value === null || !preg_match(self::DATE, $value, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) return null;
        $this->marks?->probe($trail, $value, 'date');
        return $value;
    }

    /** Returns the URL of a CMS link value; labels remain accessible through value(). */
    public function link(string ...$path): ?string
    {
        [$value, $trail] = $this->resolve($path);
        return is_array($value) ? $this->mark(self::filled($value['url'] ?? null), $trail, true) : null;
    }

    /** @return array{src: string, alt: string, mobile: array{src: string, alt: string}|null}|null */
    public function image(string ...$path): ?array
    {
        [$value, $trail] = $this->resolve($path);
        return $this->marks?->medium($this->media->image($value), $trail) ?? $this->media->image($value);
    }

    /** @return array{src: string, mobile: array{src: string}|null}|null */
    public function video(string ...$path): ?array
    {
        [$value, $trail] = $this->resolve($path);
        return $this->marks?->medium($this->media->video($value), $trail) ?? $this->media->video($value);
    }

    /** @return list<array{src: string, alt: string, mobile: array{src: string, alt: string}|null}> */
    public function images(string ...$path): array
    {
        [$items, $trail] = $this->resolve($path);
        if (!is_array($items) || !array_is_list($items)) return [];
        $images = [];
        foreach ($items as $item) if (($image = $this->media->image($item)) !== null) $images[] = $this->marks?->medium($image, $trail) ?? $image;
        return $images;
    }

    /** Scopes a section or a single container, without changing the parent view. */
    public function container(string ...$path): ?self
    {
        [$value, $trail] = $this->resolve($path);
        if (self::instance($value)) return $this->scope($value['elements'], $value['id'], self::extend($trail, $value['id'], 'elements'));
        if (!is_array($value) || array_is_list($value)) return null;
        if (array_key_exists('id', $value) && array_key_exists('elements', $value)) return null;
        return $this->scope($value, null, $trail);
    }

    /** @return list<self> Saved order and stable instance IDs are preserved. */
    public function containers(string ...$path): array
    {
        [$items, $trail] = $this->resolve($path);
        if (!is_array($items) || !array_is_list($items)) return [];
        $scopes = [];
        foreach ($items as $item) if (self::instance($item)) $scopes[] = $this->scope($item['elements'], $item['id'], self::extend($trail, $item['id'], 'elements'));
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

    private function scope(array $values, ?string $id, ?array $trail): self
    {
        $scope = clone $this; $scope->values = $values; $scope->instanceId = $id; $scope->trail = $trail ?? [];
        if ($trail === null) $scope->marks = null;
        return $scope;
    }

    /** @return array{mixed, ?list<string>} the value and its editor trail; list positions are skipped */
    private function resolve(array $path): array
    {
        $value = $this->values; $trail = $this->trail;
        foreach ($path as $key) {
            if (self::instance($value)) { $trail = self::extend($trail, $value['id'], 'elements'); $value = $value['elements']; }
            if (!is_array($value) || !array_key_exists($key, $value)) return [null, null];
            if (!array_is_list($value)) $trail = self::extend($trail, (string) $key);
            $value = $value[$key];
        }
        return [$value, $trail];
    }

    private static function extend(?array $trail, string ...$parts): ?array { return $trail === null ? null : [...$trail, ...$parts]; }

    private function mark(?string $value, ?array $trail, bool $after = false): ?string
    {
        return $value === null || $this->marks === null ? $value : $this->marks->mark($value, $trail, $after);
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
