<?php

declare(strict_types=1);

namespace Vizyon\Feature\Visual\Service;

use Closure;
use DateTimeImmutable;
use Dom\{Element, HTMLDocument};

/**
 * Finds the element of a number or date field, which cannot carry an invisible marker: the page is
 * rendered again with only that value changed, and the elements whose own text or attributes differ
 * show it. Elements that differ between two unchanged renders (random tokens) are ignored. A changed
 * page structure (conditions on the value) leaves the field reachable through the section list only.
 */
final class FieldProbe
{
    private const LIMIT = 30;
    private const MAX_ELEMENTS = 5;

    /**
     * @param array<string, array{trail: list<string>, value: int|float|string, kind: string}> $probes
     * @param Closure(array $content): HTMLDocument $render renders the page with another content document
     * @return array<string, list<Element>> field name => elements of the base document
     */
    public function locate(HTMLDocument $base, array $probes, array $content, Closure $render): array
    {
        if ($probes === []) return [];
        $noise = self::changes($base, $render($content));
        if ($noise === null) return [];
        $found = [];
        foreach (array_slice($probes, 0, self::LIMIT, true) as $field => $probe) {
            $sections = self::replace($content['sections'] ?? [], $probe['trail'], self::changed($probe['value'], $probe['kind']));
            $changes = $sections === null ? null : self::changes($base, $render([...$content, 'sections' => $sections]));
            $elements = array_values(array_diff_key($changes ?? [], $noise));
            if ($elements !== [] && count($elements) <= self::MAX_ELEMENTS) $found[$field] = $elements;
        }
        return $found;
    }

    /** A different value that every reasonable format shows differently (day, month and year all move). */
    public static function changed(int|float|string $value, string $kind): int|float|string
    {
        if ($kind === 'date' && is_string($value)) return (new DateTimeImmutable($value))->modify('+398 days')->format('Y-m-d');
        return is_int($value) ? $value + 1 : (float) $value + 1.25;
    }

    /** Sets one value along an editor trail (section, keys, instance IDs); null when the path is gone. */
    public static function replace(mixed $node, array $trail, mixed $value): mixed
    {
        if ($trail === []) return $value;
        $key = array_shift($trail);
        if (!is_array($node)) return null;
        if (array_is_list($node)) {
            foreach ($node as $index => $item) if (is_array($item) && ($item['id'] ?? null) === $key) return self::put($node, $index, self::replace($item, $trail, $value));
            return null;
        }
        if (($node['id'] ?? null) === $key && is_array($node['elements'] ?? null) && !array_key_exists($key, $node)) return self::replace($node, $trail, $value);
        return array_key_exists($key, $node) ? self::put($node, $key, self::replace($node[$key], $trail, $value)) : null;
    }

    private static function put(array $node, int|string $key, mixed $child): ?array
    {
        if ($child === null) return null;
        $node[$key] = $child;
        return $node;
    }

    /** @return array<int, Element>|null base elements by document position; null when the structure differs */
    private static function changes(HTMLDocument $base, HTMLDocument $probe): ?array
    {
        $left = $base->getElementsByTagName('*'); $right = $probe->getElementsByTagName('*');
        if ($left->length !== $right->length) return null;
        $changed = [];
        for ($index = 0; $index < $left->length; $index++) {
            if (self::signature($left->item($index)) !== self::signature($right->item($index))) $changed[$index] = $left->item($index);
        }
        return $changed;
    }

    private static function signature(Element $element): string
    {
        $parts = [$element->localName];
        foreach ($element->attributes as $attribute) if ($attribute->name !== VisualAnnotator::ATTRIBUTE) $parts[] = $attribute->name . '=' . $attribute->value;
        foreach ($element->childNodes as $child) if ($child->nodeType === XML_TEXT_NODE) $parts[] = $child->textContent;
        return implode("\0", $parts);
    }
}
