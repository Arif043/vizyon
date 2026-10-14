<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

/** Describes section navigation without exposing templates or claiming persisted element values. */
final class SectionView
{
    /** Exposes direct elements in configured order for the section overview. */
    public static function summary(string $key, array $section): array
    {
        $elements = $section['elements'];
        uasort($elements, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        $items = [];
        foreach ($elements as $elementKey => $element) {
            $items[] = ['key' => $elementKey, 'label' => $element['label'], 'type' => $element['type'],
                'elementCount' => is_array($element['elements'] ?? null) ? count($element['elements']) : 0,
                'repeatable' => $element['repeatable'] ?? false];
        }
        return ['key' => $key, 'label' => $section['label'], 'elementCount' => count($items), 'elements' => $items,
            'definitions' => (object) $elements];
    }
}
