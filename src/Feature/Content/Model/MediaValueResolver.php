<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

/** Resolves references within one public document, never by querying or constructing media paths. */
final class MediaValueResolver
{
    private array $byId = [];

    /** Normalizes the list/map forms emitted by the public CMS readers once per document. */
    public function __construct(array $documents)
    {
        foreach ($documents as $key => $document) {
            if (!is_array($document)) continue;
            $id = $document['id'] ?? (is_string($key) ? $key : null);
            if (is_string($id) && $id !== '') $this->byId[$id] = $document;
        }
    }

    /** @return array{src: string, alt: string, mobile: array{src: string, alt: string}|null}|null */
    public function image(mixed $value): ?array
    {
        $desktop = $this->source($value, 'image');
        if ($desktop === null) return null;
        $mobile = $this->source($value['mobile'] ?? null, 'image');
        return [...$desktop, 'alt' => $this->alt($value),
            'mobile' => $mobile === null ? null : [...$mobile, 'alt' => $this->alt($value['mobile'])]];
    }

    /** @return array{src: string, mobile: array{src: string}|null}|null */
    public function video(mixed $value): ?array
    {
        $desktop = $this->source($value, 'video');
        return $desktop === null ? null : [...$desktop, 'mobile' => $this->source($value['mobile'] ?? null, 'video')];
    }

    /** @return array{src: string}|null */
    private function source(mixed $value, string $kind): ?array
    {
        if (!is_array($value) || !is_string($value['mediaId'] ?? null)) return null;
        $document = $this->byId[$value['mediaId']] ?? null;
        if ($document === null || ($document['kind'] ?? $kind) !== $kind || ($document['status'] ?? 'ready') !== 'ready') return null;
        $url = $document['url'] ?? null;
        return is_string($url) && trim($url) !== '' ? ['src' => trim($url)] : null;
    }

    private function alt(array $value): string { return is_string($value['alt'] ?? null) ? trim($value['alt']) : ''; }
}
