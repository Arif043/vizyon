<?php

declare(strict_types=1);

namespace Website\Feature\Preview\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Blog\Model\BlogDefinition;
use Vizyon\Feature\Blog\Service\PublishedBlog;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Content\Service\ContentCatalog;

/** Reads drafts for this explicitly local demonstration, never a publishing API. */
final class PreviewService
{
    /** Keeps persistence and schema interpretation out of templates. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog,
        private ElementView $elements, private array $settings, private PublishedBlog $published) {}

    /** Reads one locale's saved values without creating or changing any content. */
    public function page(string $key, string $locale): array
    {
        $pages = $this->catalog->read()['pages'];
        $draft = $this->manager->getRepository(PageDraft::class)->find(PageDraft::identity($key, $locale));
        $media = [];
        foreach ($draft?->media() ?? [] as $item) $media[$item->id()] = $item->toArray($this->settings['base_path']);
        $sections = [];
        foreach ($pages[$key]['sections'] as $id => $section) {
            $sections[$id] = ['label' => $section['label'],
                'elements' => $this->elements->build($section['elements'], $draft?->sections()[$id] ?? [], $media)];
        }
        $blog = BlogDefinition::forPage($key, $pages[$key]);
        $posts = $this->published->posts($key, $locale);
        return ['title' => $draft?->values()['title'] ?? '', 'seo' => $draft?->values()['seo'] ?? [],
            'blog' => $blog, 'posts' => array_map(function (array $post) use ($blog): array {
                $media = []; foreach ($post['media'] as $item) $media[$item['id']] = $item;
                return ['fields' => $this->elements->build($blog['elements'], $post['elements'], $media),
                    'bodyHtml' => $post['bodyHtml']];
            }, $posts),
            'pageLabel' => $pages[$key]['label'], 'navigation' => $pages, 'sections' => $sections];
    }
}
