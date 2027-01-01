<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

/**
 * Turns what funnels stored before they had pages (own page texts, hook texts, sale texts, chosen content pages) into
 * the pages of each funnel. Used by the migration only; pure, so it can run again after an interrupted run.
 */
final class LegacyPages
{
    private const SALE_TEXTS = ['salesHeading', 'salesText', 'upsellHeading', 'upsellText', 'downsellHeading', 'downsellText', 'thanksText'];

    /** @param array{title: string, description: string, page: array, pagePath: string, pages: array, hooks: array, application: ?array, sale: ?array} $funnel */
    public static function of(array $funnel): array
    {
        $hooks = $funnel['hooks'] ?: [['id' => '00000000', 'name' => 'Standard']];
        $pages = [$funnel['sale'] !== null ? 'sales' : 'optin' => self::entry($funnel, $hooks), 'thanks' => self::thanks($funnel)];
        if ($funnel['application'] !== null) $pages['apply'] = self::page('apply', ['heading' => "Bewerbung: {$funnel['title']}"]);
        foreach (['upsell', 'downsell'] as $role) {
            if (($funnel['sale']["{$role}Product"] ?? 0) === 0) continue;
            $pages[$role] = self::page('offer', ['heading' => $funnel['sale']["{$role}Heading"] ?? '', 'text' => $funnel['sale']["{$role}Text"] ?? '']);
        }
        if (array_filter(array_column($hooks, 'bridge')) !== []) $pages['bridge'] = self::page('bridge', ['heading' => $funnel['title'], 'button' => 'Weiter']);
        return $pages;
    }

    /** Hooks without their texts and with a plain yes or no for the bridge page. */
    public static function hooks(array $hooks): array
    {
        return array_map(static fn (array $hook): array => ['id' => $hook['id'], 'name' => $hook['name'], 'channelText' => $hook['channelText'] ?? '',
            'temperature' => $hook['temperature'] ?? '', 'bridge' => ($hook['bridge'] ?? '') !== '' && ($hook['bridge'] ?? false) !== false], $hooks);
    }

    /** The sale settings without the page texts. */
    public static function sale(array $sale): array
    {
        return array_diff_key($sale, array_flip(self::SALE_TEXTS));
    }

    /**
     * The way back: the texts of the entry page and its deviations return to the hooks, the sale texts to the sale.
     * @param array<string, array{template: string, values: array, variants: array}> $pages by role
     * @return array{hooks: array, sale: ?array, pages: array}
     */
    public static function restore(array $hooks, ?array $sale, array $pages): array
    {
        $role = $sale === null ? 'optin' : 'sales'; $entry = $pages[$role] ?? null;
        if ($entry !== null) $hooks = array_map(static fn (int $index, array $hook): array => self::restoreHook($hook,
            $index === 0 ? $entry['values'] : $entry['variants'][$hook['id']] ?? [], $entry['template'], $role), array_keys($hooks), $hooks);
        if ($sale !== null) {
            $sale += ['salesHeading' => $entry['values']['heading'] ?? '', 'salesText' => $entry['values']['text'] ?? '',
                'thanksText' => $pages['thanks']['values']['text'] ?? ''];
            foreach (['upsell', 'downsell'] as $offer) $sale += ["{$offer}Heading" => $pages[$offer]['values']['heading'] ?? '',
                "{$offer}Text" => $pages[$offer]['values']['text'] ?? ''];
        }
        $chosen = $entry !== null && $entry['template'] !== $role ? ['optin' => $entry['template']] : [];
        return ['hooks' => $hooks, 'sale' => $sale, 'pages' => $chosen];
    }

    private static function restoreHook(array $hook, array $values, string $template, string $role): array
    {
        $texts = array_intersect_key($values, ['heading' => 1, 'intro' => 1]);
        $content = array_diff_key($values, $texts);
        $hook = [...$hook, 'heading' => '', 'intro' => '', 'bridge' => '', ...$texts];
        return $template === $role || $content === [] ? $hook : [...$hook, 'content' => [$template => $content]];
    }

    private static function page(string $template, array $values, array $more = []): array
    {
        return ['template' => $template, 'values' => $values, 'variants' => [], 'path' => '', 'seoTitle' => '', 'seoDescription' => '', ...$more];
    }

    private static function thanks(array $funnel): array
    {
        if ($funnel['sale'] === null) return self::page('thanks', []);
        return self::page('thanks', ['heading' => 'Danke für deine Bestellung', 'text' => $funnel['sale']['thanksText'] ?? '']);
    }

    /** The form or sales page: the contents of the first hook are the page, what other hooks change are deviations. */
    private static function entry(array $funnel, array $hooks): array
    {
        $chosen = (string) ($funnel['pages']['optin'] ?? '');
        $template = $chosen !== '' && array_filter($hooks, static fn (array $hook): bool => isset($hook['content'][$chosen])) !== [] ? $chosen : '';
        $old = $funnel['page']; $first = self::contents($hooks[0], $template);
        $values = $template !== '' ? $first : ($funnel['sale'] !== null
            ? ['heading' => $first['heading'] ?? ($funnel['sale']['salesHeading'] ?? ''), 'intro' => $first['intro'] ?? '', 'text' => $funnel['sale']['salesText'] ?? '']
            : ['eyebrow' => $old['eyebrow'] ?? '', 'heading' => $first['heading'] ?? (($old['heading'] ?? '') ?: $funnel['title']),
                'intro' => $first['intro'] ?? (($old['intro'] ?? '') ?: $funnel['description']),
                'contents' => implode("\n", $old['contents'] ?? []), 'facts' => $old['facts'] ?? '']);
        $variants = [];
        foreach (array_slice($hooks, 1) as $hook) {
            $changes = self::contents($hook, $template);
            if ($changes !== []) $variants[$hook['id']] = $changes;
        }
        $path = $funnel['pagePath'] !== '' ? $funnel['pagePath'] : ($template !== '' ? '/' . str_replace('_', '-', $template) : '');
        return self::page($template !== '' ? $template : ($funnel['sale'] !== null ? 'sales' : 'optin'), $values,
            ['variants' => $variants, 'path' => $path, 'seoTitle' => $old['title'] ?? '', 'seoDescription' => $old['description'] ?? '']);
    }

    /** The filled contents of one hook. */
    private static function contents(array $hook, string $template): array
    {
        $values = ['heading' => $hook['heading'] ?? '', 'intro' => $hook['intro'] ?? '', ...($template === '' ? [] : $hook['content'][$template] ?? [])];
        return array_filter($values, static fn (mixed $value): bool => !FieldValue::isEmpty($value));
    }
}
