<?php

declare(strict_types=1);

namespace Website\Feature\Preview\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Blog\Model\{BlogDefinition, BlogPost, PostFields};
use Vizyon\Feature\Blog\Service\RichTextRenderer;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Content\Service\ContentCatalog;

/** Reads drafts for this explicitly local demonstration, never a publishing API. */
final class PreviewService
{
    /** Keeps persistence and schema interpretation out of templates. */
    public function __construct(private EntityManagerInterface $manager, private ContentCatalog $catalog,
        private ElementView $elements, private array $settings) {}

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
        $posts = $blog === null ? [] : $this->manager->getRepository(BlogPost::class)->findBy(
            ['pageKey' => $key, 'topic' => $blog['topic'], 'locale' => $locale], ['updatedAt' => 'DESC', 'id' => 'ASC'], 50);
        return ['title' => $draft?->values()['title'] ?? '', 'seo' => $draft?->values()['seo'] ?? [],
            'blog' => $blog, 'posts' => array_map(function (BlogPost $post) use ($blog): array {
                $values = $post->toArray();
                $media = []; foreach ($post->media() as $item) $media[$item->id()] = $item->toArray($this->settings['base_path']);
                return ['fields' => $this->elements->build($blog['elements'], PostFields::values($post, $blog['elements'], $values['id']), $media),
                    'bodyHtml' => RichTextRenderer::render($values['bodyDelta'], $values['body'])];
            }, $posts),
            'pageLabel' => $pages[$key]['label'], 'navigation' => $pages, 'sections' => $sections];
    }
}
