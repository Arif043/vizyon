<?php

declare(strict_types=1);

namespace Website\Feature\Preview\Service;

/** Converts configured, nested values into safe presentation data for the example. */
final class ElementView
{
    /** Omits unset values and obsolete fields; preserves saved container/gallery order. */
    public function build(array $definitions, array $values, array $media): array
    {
        $items = [];
        foreach ($definitions as $key => $definition) {
            $value = $values[$key] ?? null;
            if ($value === null || $value === '' || $value === []) continue;
            $item = $this->item($definition, $value, $media);
            if ($item !== null) $items[] = ['label' => $definition['label'], 'type' => $definition['type'], ...$item];
        }
        return $items;
    }

    private function item(array $definition, mixed $value, array $media): ?array
    {
        return match ($definition['type']) {
            'container' => $this->containers($definition, $value, $media),
            'image', 'video' => $this->medium($definition['type'], $value, $media),
            'image_series' => $this->gallery($value, $media),
            'link' => $this->link($value),
            default => is_scalar($value) ? ['text' => (string) $value] : null,
        };
    }

    private function containers(array $definition, array $value, array $media): ?array
    {
        $children = [];
        foreach (($definition['repeatable'] ?? false) ? $value : [$value] as $instance) {
            $items = $this->build($definition['elements'], $instance['elements'] ?? [], $media);
            if ($items !== []) $children[] = $items;
        }
        return $children === [] ? null : ['children' => $children];
    }

    private function medium(string $kind, array $value, array $media): ?array
    {
        $item = $media[$value['mediaId'] ?? ''] ?? null;
        if (!$item || $item['status'] !== 'ready' || $item['kind'] !== $kind || !$item['url']) return null;
        $mobile = $media[$value['mobile']['mediaId'] ?? ''] ?? null;
        $mobileUrl = $mobile && $mobile['status'] === 'ready' && $mobile['kind'] === $kind ? $mobile['url'] : null;
        return ['url' => $item['url'], 'alt' => $value['alt'] ?? '', 'mobileUrl' => $mobileUrl];
    }

    private function gallery(array $values, array $media): ?array
    {
        $images = [];
        foreach ($values as $value) if ($image = $this->medium('image', $value, $media)) $images[] = $image;
        return $images === [] ? null : ['images' => $images];
    }

    private function link(array $value): ?array
    {
        $url = $value['url'] ?? '';
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) return null;
        $relative = str_starts_with($url, '/') || str_starts_with($url, '#');
        if (!$relative && !in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?: ''), ['https', 'http', 'mailto', 'tel'], true)) return null;
        return ['url' => $url, 'text' => trim($value['label'] ?? '') ?: $url];
    }
}
