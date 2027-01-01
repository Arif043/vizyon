<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use Vizyon\Feature\Content\Model\ElementDefinitions;

/**
 * The templates of funnel pages: the built-in ones (one per station) and those of `funnelTemplates` in
 * config/cms.json, which follow the rules of `blog.elements`. A website entry replaces a built-in one of the same key.
 */
final class PageTemplates
{
    private const STATIONS = ['optin', 'bridge', 'thanks', 'sales', 'offer', 'apply'];
    /** station => [label, [key => [type, label, multiline, required]]] */
    private const BUILT_IN = [
        'optin' => ['Formularseite', ['eyebrow' => ['Dachzeile'], 'heading' => ['Überschrift', true, true], 'intro' => ['Einleitung', true],
            'contents' => ['Das steckt drin (ein Punkt je Zeile)', true], 'facts' => ['Kurzangaben']]],
        'bridge' => ['Brückenseite', ['heading' => ['Überschrift', true, true], 'intro' => ['Text', true], 'button' => ['Beschriftung des Weiter-Knopfs']]],
        'thanks' => ['Dankeseite', ['heading' => ['Überschrift', true], 'text' => ['Text', true]]],
        'sales' => ['Verkaufsseite', ['heading' => ['Überschrift', true, true], 'intro' => ['Einleitung', true], 'text' => ['Text', true]]],
        'offer' => ['Zusatzangebot', ['heading' => ['Überschrift', true, true], 'text' => ['Text', true]]],
        'apply' => ['Bewerbungsseite', ['heading' => ['Überschrift', true, true], 'intro' => ['Einleitung', true]]],
    ];

    /**
     * Checks the configured templates and returns them in their normal form; throws FunnelTemplateException.
     *
     * @return array<string, array{label: string, for: list<string>, elements: array}>
     */
    public static function read(mixed $configured): array
    {
        if (!is_array($configured) || ($configured !== [] && array_is_list($configured))) self::fail('„funnelTemplates“ ist ein Objekt mit einer Vorlage je Schlüssel.');
        $templates = [];
        foreach ($configured as $key => $block) {
            if (!preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', (string) $key) || !is_array($block) || array_diff(array_keys($block), ['label', 'for', 'elements'])
                || !is_string($block['label'] ?? null) || !preg_match('/\A[^<>\p{C}]{1,200}\z/u', $block['label']) || trim($block['label']) === ''
                || !is_array($block['for'] ?? null) || $block['for'] === [] || array_diff($block['for'], self::STATIONS)
                || !is_array($block['elements'] ?? null) || $block['elements'] === []) {
                self::fail("Die Vorlage „{$key}“ unter „funnelTemplates“ braucht „label“, „for“ (" . implode(', ', self::STATIONS) . ') und „elements“.');
            }
            $templates[$key] = ['label' => $block['label'], 'for' => array_values($block['for']), 'elements' => self::elements($block['elements'])];
        }
        return $templates;
    }

    /** The built-in templates followed by the configured ones. */
    public static function all(array $configured): array
    {
        $builtIn = [];
        foreach (self::BUILT_IN as $station => [$label, $fields]) {
            $elements = [];
            foreach ($fields as $key => $field) {
                $elements[$key] = ['type' => 'text', 'label' => $field[0], 'order' => count($elements),
                    'multiline' => $field[1] ?? false, 'required' => $field[2] ?? false];
            }
            $builtIn[$station] = ['label' => "Standard: {$label}", 'for' => [$station], 'elements' => ElementDefinitions::map($elements)];
        }
        return [...$builtIn, ...$configured];
    }

    /** The templates a station can use. */
    public static function forRole(array $templates, string $role): array
    {
        $station = PageRole::station($role);
        return array_filter($templates, static fn (array $template): bool => in_array($station, $template['for'], true));
    }

    /** `order` may be left out; the elements then keep the order they are written in. */
    private static function elements(array $elements): array
    {
        $order = 0;
        foreach ($elements as &$element) {
            if (is_array($element)) $element += ['order' => $order];
            $order++;
        }
        unset($element);
        return ElementDefinitions::map($elements);
    }

    private static function fail(string $message): never { throw new FunnelTemplateException($message); }
}
