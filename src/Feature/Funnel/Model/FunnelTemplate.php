<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Vizyon\Feature\Content\Model\ElementDefinitions;

/**
 * A page of config/cms.json with a `funnel` block is a funnel template: its elements are the contents each hook of a
 * funnel fills in when the page is the sign-up page. Elements follow the rules of `blog.elements`, media included.
 */
final class FunnelTemplate
{
    /** `heading` and `intro` are shared with the built-in page and keep its length limits. */
    public const SHARED = ['heading' => 160, 'intro' => 1000];

    /** The checked template of a page, or null when the page has no `funnel` block. @return array{label: string, elements: array}|null */
    public static function forPage(array $page): ?array
    {
        if (!array_key_exists('funnel', $page)) return null;
        $block = $page['funnel'];
        if (!is_array($block) || array_diff(array_keys($block), ['label', 'elements'])
            || !is_string($block['label'] ?? null) || !preg_match('/\A[^<>\p{C}]{1,200}\z/u', $block['label']) || trim($block['label']) === ''
            || !is_array($block['elements'] ?? null) || $block['elements'] === []) {
            throw new FunnelTemplateException('Der Block „funnel“ einer Seite braucht genau „label“ und mindestens ein Element unter „elements“.');
        }
        $elements = ElementDefinitions::map($block['elements']);
        return ['label' => $block['label'], 'elements' => self::limited($elements)];
    }

    /** True when the value of this element lives on the hook itself, as the built-in page reads it. */
    public static function shared(string $key, array $definition): bool
    {
        return isset(self::SHARED[$key]) && $definition['type'] === 'text';
    }

    private static function limited(array $elements): array
    {
        foreach ($elements as $key => &$definition) {
            if (!self::shared($key, $definition)) continue;
            $definition['validation']['maxLength'] = min($definition['validation']['maxLength'] ?? self::SHARED[$key], self::SHARED[$key]);
        }
        unset($definition);
        return $elements;
    }
}
