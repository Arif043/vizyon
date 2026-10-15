<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Feature\Media\Model\FaviconSet;

/** Resolves page overrides and locale fallbacks into escaped-at-render-time head descriptors. */
final class SeoHead
{
    /** Builds metadata without accepting raw HTML or deriving trusted URLs from the Host header. */
    public static function build(array $general, array $page, ?string $locale, string $canonical, array $alternates, string $origin): array
    {
        $defaults = SeoSettings::fromInput($general['seo'] ?? [])->localized($locale)->values;
        $overrides = $page['seo'] ?? [];
        $values = array_replace($defaults, array_intersect_key($overrides, $defaults));
        $name = $values['websiteName'] ?: ($values['ogSiteName'] ?: $general['defaultTitle']);
        $title = trim($page['title'] ?? '') ?: $general['defaultTitle'];
        $title = trim($overrides['title'] ?? '') ?: ($values['titleTemplate'] === '' ? $title
            : str_replace(['{Seitentitel}', '{Website-Name}'], [$title, $name], $values['titleTemplate']));
        $tags = self::tags($general, $values, $overrides, $title, $origin);
        if ($locale !== null) $tags[] = ['property' => 'og:locale', 'content' => str_replace('-', '_', $locale)];
        if ($origin !== '') $tags[] = ['property' => 'og:url', 'content' => self::absolute($canonical, $origin)];
        return ['seoTitle' => $title, 'headTags' => $tags, 'headLinks' => [...self::links($canonical, $alternates, $origin), ...FaviconSet::links($general['favicon'] ?? null)],
            'structuredData' => self::structured($general, $values, $origin, $page['home'] ?? false)];
    }

    private static function tags(array $general, array $values, array $overrides, string $title, string $origin): array
    {
        $tags = SeoSettings::fromInput($values)->tags();
        $tags[] = ['property' => 'og:title', 'content' => $title];
        if ($title !== '') $tags[] = ['name' => 'twitter:title', 'content' => $title];
        if ($values['description'] !== '') {
            $tags[] = ['property' => 'og:description', 'content' => $values['description']];
            $tags[] = ['name' => 'twitter:description', 'content' => $values['description']];
        }
        $image = $overrides['image'] ?? $general['seoMedia']['preview']['url'] ?? null;
        if ($title !== '' || $values['description'] !== '' || ($image && $origin !== '')) {
            $tags[] = ['name' => 'twitter:card', 'content' => $image && $origin !== '' ? 'summary_large_image' : 'summary'];
        }
        return [...$tags, ...self::imageTags($values, $overrides, $image, $origin)];
    }

    private static function imageTags(array $values, array $overrides, ?string $image, string $origin): array
    {
        $tags = [];
        if ($image && $origin !== '') {
            $url = self::absolute($image, $origin);
            $tags[] = ['property' => 'og:image', 'content' => $url];
            $tags[] = ['name' => 'twitter:image', 'content' => $url];
            $alt = $overrides['imageAlt'] ?? $values['previewAlt'];
            if ($alt !== '') {
                $tags[] = ['property' => 'og:image:alt', 'content' => $alt];
                $tags[] = ['name' => 'twitter:image:alt', 'content' => $alt];
            }
        }
        return $tags;
    }

    private static function links(string $canonical, array $alternates, string $origin): array
    {
        if ($origin === '') return [];
        $links = [['rel' => 'canonical', 'href' => self::absolute($canonical, $origin)]];
        foreach ($alternates as $locale => $path) $links[] = ['rel' => 'alternate', 'hreflang' => $locale, 'href' => self::absolute($path, $origin)];
        return $links;
    }

    private static function structured(array $general, array $values, string $origin, bool $home): array
    {
        if (!$home || $origin === '') return [];
        $data = [];
        if ($values['websiteName'] !== '') $data[] = array_filter(['@context' => 'https://schema.org', '@type' => 'WebSite',
            'url' => $origin . '/', 'name' => $values['websiteName'], 'alternateName' => $values['websiteAlternateName']]);
        if ($values['publisherName'] !== '') {
            $organization = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => $values['publisherName'],
                'url' => $origin . '/', 'sameAs' => array_column($general['socialProfiles'] ?? [], 'url')];
            if ($logo = $general['seoMedia']['logo']['url'] ?? null) $organization['logo'] = self::absolute($logo, $origin);
            $data[] = $organization;
        }
        return $data;
    }

    private static function absolute(string $path, string $origin): string
    {
        return str_starts_with($path, '/') ? $origin . $path : $path;
    }
}
