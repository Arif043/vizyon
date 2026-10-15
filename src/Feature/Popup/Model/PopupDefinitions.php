<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Model;

use Vizyon\Feature\Content\Model\ElementDefinitions;

/** Config-owned popup templates reuse the eight existing content types. */
final class PopupDefinitions
{
    /** Validates templates without introducing a ninth element type. */
    public static function map(mixed $value): array
    {
        if (!is_array($value) || count($value) > 50) throw new \InvalidArgumentException('Invalid popup templates.');
        $orders = [];
        foreach ($value as $key => &$definition) {
            if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $key) || !is_array($definition)
                || array_diff(array_keys($definition), ['label', 'order', 'elements']) || !is_string($definition['label'] ?? null)
                || !preg_match('/\A.{1,200}\z/us', $definition['label']) || trim($definition['label']) === ''
                || !is_int($definition['order'] ?? null) || $definition['order'] < 0 || isset($orders[$definition['order']])) throw new \InvalidArgumentException('Invalid popup template.');
            $orders[$definition['order']] = true;
            $definition['elements'] = ElementDefinitions::map($definition['elements'] ?? null);
        }
        unset($definition); uasort($value, static fn (array $a, array $b) => $a['order'] <=> $b['order']);
        return $value;
    }
}
