<?php

declare(strict_types=1);

namespace Vizyon\Feature\Preview\Service;

use Vizyon\Feature\Content\Model\ElementValue;
use Vizyon\Feature\Preview\Model\PreviewUploads;

/**
 * Media acceptor for SectionInput in previews: saved references must belong to the loaded content,
 * pending uploads resolve to the editor's blob URLs. Nothing is stored, optimized or deleted.
 */
final class PreviewMedia
{
    private array $documents = [];

    /** @param array<string, array> $saved media documents of the loaded content, keyed by id */
    private function __construct(private array $saved, private PreviewUploads $uploads, private string $basePath) {}

    /** Indexes the loaded media list; the base path matches the URLs the public reader would emit. */
    public static function of(array $saved, PreviewUploads $uploads, string $basePath = ''): self
    {
        return new self(array_column($saved, null, 'id'), $uploads, $basePath);
    }

    /** Same contract as SectionMedia::accept(), so field validation stays identical to saving. */
    public function accept(array $definition, mixed $value, string $path): ?array
    {
        if ($value === null) return null;
        if (!is_array($value)) ElementValue::fail($path, 'Bitte eine gültige Datei auswählen.');
        $mobile = $value['mobile'] ?? null; unset($value['mobile']);
        $result = $this->one($definition, $value, $path);
        if ($mobile !== null) $result['mobile'] = $this->one($definition, $mobile, $path . '.mobile');
        return $result;
    }

    /** Media documents referenced by the accepted values, keyed by id. */
    public function documents(): array { return $this->documents; }

    private function one(array $definition, mixed $value, string $path): array
    {
        if (!is_array($value) || array_diff(array_keys($value), ['mediaId', 'upload', 'alt'])
            || isset($value['mediaId']) === isset($value['upload'])) ElementValue::fail($path, 'Bitte eine gültige Datei auswählen.');
        $result = $definition['type'] === 'image' ? ['alt' => ElementValue::text($value['alt'] ?? '', [], $path . '.alt')] : [];
        $id = isset($value['upload']) ? $this->pending($value['upload'], $definition['type'], $path) : $this->stored($value['mediaId'], $path);
        return [...$result, 'mediaId' => $id];
    }

    private function pending(mixed $token, string $kind, string $path): string
    {
        $url = is_string($token) ? $this->uploads->url($token) : null;
        if ($url === null) ElementValue::fail($path, 'Die ausgewählte Datei fehlt in der Vorschau.');
        $id = 'preview-' . $token;
        $this->documents[$id] = ['id' => $id, 'kind' => $kind, 'status' => 'ready', 'url' => $url];
        return $id;
    }

    private function stored(mixed $id, string $path): string
    {
        if (!is_string($id) || !isset($this->saved[$id])) ElementValue::fail($path, 'Dieses Medium gehört nicht zu den geladenen Inhalten.');
        $document = $this->saved[$id];
        if (is_string($document['url'] ?? null) && str_starts_with($document['url'], '/media/')) $document['url'] = $this->basePath . $document['url'];
        $this->documents[$id] = $document;
        return $id;
    }
}
