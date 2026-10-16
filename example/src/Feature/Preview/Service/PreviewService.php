<?php

declare(strict_types=1);

namespace Website\Feature\Preview\Service;

use Vizyon\Api\{CmsReader, PreviewReader};

/** Reads drafts for this explicitly local demonstration, never a publishing API. */
final class PreviewService
{
    /** Depends only on CMS contracts and website presentation, never database access. */
    public function __construct(private CmsReader $cms, private PreviewReader $preview, private ElementView $elements) {}

    /** Reads one locale's saved values without creating or changing any content. */
    public function page(string $key, string $locale, ?array $post = null): array
    {
        $page = $this->preview->previewPage($key, $locale);
        if ($post !== null) return $this->post($page, $post);
        $media = $page['media'];
        $sections = [];
        foreach ($page['definitions'] as $id => $section) {
            $sections[$id] = ['label' => $section['label'],
                'elements' => $this->elements->build($section['elements'], $page['values'][$id] ?? [], $media)];
        }
        $blog = $page['blog'];
        $posts = $this->cms->posts($key, $locale);
        return ['title' => $page['title'], 'seo' => $page['seo'],
            'blog' => $blog, 'posts' => array_map(function (array $post) use ($blog): array {
                $media = []; foreach ($post['media'] as $item) $media[$item['id']] = $item;
                return ['title' => $post['title'], 'slug' => $post['slug'], 'fields' => $this->elements->build($blog['elements'], $post['elements'], $media),
                    'bodyHtml' => $post['bodyHtml']];
            }, $posts),
            'pageLabel' => $page['pageLabel'], 'navigation' => $page['navigation'], 'sections' => $sections];
    }
    private function post(array $page, array $post): array
    {
        $blog = $page['blog'];
        $definitions = $blog['elements'];
        if (($definitions['title']['type'] ?? '') === 'text') unset($definitions['title']);
        $media = []; foreach ($post['media'] as $item) $media[$item['id']] = $item;
        return ['pageLabel' => $page['pageLabel'], 'navigation' => $page['navigation'], 'sections' => [], 'posts' => [], 'blog' => null,
            'postFields' => $this->elements->build($definitions, $post['elements'], $media)];
    }
}
