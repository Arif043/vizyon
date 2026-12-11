<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Shared\Persistence\JsonDocument;
use DateTimeImmutable;
use DateTimeZone;

/** Language-specific page metadata draft; it is never implicitly published to the website. */
#[ORM\Entity(repositoryClass: PageDraftRepository::class)]
#[ORM\Table(name: 'cms_page_drafts')]
#[ORM\Index(name: 'cms_page_drafts_locale', columns: ['locale'])]
final class PageDraft
{
    #[ORM\Id, ORM\Column(length: 96)]
    private string $id;
    #[ORM\Column(length: 80)]
    private string $pageKey;
    #[ORM\Column(length: 12)]
    private string $locale;
    #[ORM\Column(type: 'text')]
    private string $title = '';
    #[ORM\Column(type: 'json')]
    private array $seo = [];
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $sections = null;
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $publication = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $publishedAt = null;
    /** @var Collection<int, Media> */
    #[ORM\ManyToMany(targetEntity: Media::class)]
    #[ORM\JoinTable(name: 'cms_page_draft_media')]
    #[ORM\JoinColumn(name: 'draft_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'media_id', referencedColumnName: 'id')]
    private Collection $media;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Creates a stable page/language identity without copying configuration into the DB. */
    public function __construct(string $pageKey, string $locale)
    {
        $this->id = self::identity($pageKey, $locale);
        $this->pageKey = $pageKey;
        $this->locale = $locale;
        $this->media = new ArrayCollection();
    }
    /** Returns the unique page/language identity. */
    public static function identity(string $key, string $locale): string { return $key . '@' . $locale; }
    /** Identifies the matching config entry. */
    public function pageKey(): string { return $this->pageKey; }
    /** Names the content language. */
    public function locale(): string { return $this->locale; }
    /** Exposes the concurrency version. */
    public function version(): int { return $this->version; }
    /** Stores only server-validated page metadata. */
    public function replace(string $title, array $seo): void { $this->title = $title; $this->seo = $seo; }
    /** Makes only the explicitly saved metadata live, preserving other public sections. */
    public function saveMetadata(string $title, array $seo): void
    {
        $this->replace($title, $seo); $before = $this->publication;
        $this->publication ??= ['title' => '', 'seo' => [], 'sections' => []];
        $this->publication['title'] = $title; $this->publication['seo'] = $seo;
        $this->touch($before);
    }
    /** Makes one saved section live without publishing unrelated legacy editing values. */
    public function saveSection(string $key, array $values, array $media): void
    {
        $this->section($key, $values, $media); $before = $this->publication;
        $this->publication ??= ['title' => '', 'seo' => [], 'sections' => []];
        $this->publication['sections'][$key] = $values;
        $this->touch($before);
        $this->retainMedia();
    }
    /** Stores sections cleaned of config-removed elements; the public timestamp stays, as visitors see no change. */
    public function prune(array $sections, array $published): void
    {
        $this->sections = $sections;
        if ($this->publication !== null) $this->publication['sections'] = $published;
    }
    /** Returns persisted draft values, never public content. */
    public function values(): array { return ['title' => $this->title, 'seo' => $this->seo, 'version' => $this->version]; }
    /** Returns section values without inventing persisted defaults. */
    public function sections(): array { return $this->sections ?? []; }
    /** Replaces one section and maintains relational media references for safe cleanup. */
    public function section(string $key, array $values, array $media): void
    {
        $this->sections ??= [];
        $this->sections[$key] = $values;
        $published = SectionDefaults::mediaIds($this->publication['sections'] ?? []);
        foreach ($this->media->toArray() as $item) if (!isset($media[$item->id()]) && !isset($published[$item->id()])) $this->media->removeElement($item);
        foreach ($media as $item) if (!$this->media->contains($item)) $this->media->add($item);
    }
    /** Provides existing references, not an arbitrary public media library. */
    public function media(): array { return $this->media->toArray(); }
    /** Publishes one complete language-specific snapshot without exposing future edits. */
    public function publish(array $sections): void
    {
        $this->sections = $sections; $before = $this->publication;
        $this->publication = $this->document();
        $this->touch($before);
        $this->retainMedia();
    }
    /** Withdraws public content while preserving the draft. */
    public function unpublish(): void { $this->publication = null; $this->publishedAt = null; $this->retainMedia(); }
    /** Time of the last save that changed the public document (UTC), or null if never public. */
    public function publishedAt(): ?DateTimeImmutable { return $this->publishedAt; }
    /** Returns only the explicitly approved document. */
    public function publication(): ?array { return $this->publication; }
    /** Exposes publication state without disclosing snapshot content to the editor. */
    public function publicationStatus(): array
    {
        return ['status' => $this->publication === null ? 'draft' : 'published', 'publishedAt' => $this->publishedAt?->format(DATE_ATOM),
            'hasUnpublishedChanges' => $this->publication !== null && $this->publication !== $this->document()];
    }
    /** Moves the public timestamp (sitemap lastmod) only when the public document really changed. */
    private function touch(?array $before): void
    {
        if (!JsonDocument::same($before, $this->publication) || $this->publishedAt === null) $this->publishedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    private function document(): array { return ['title' => $this->title, 'seo' => $this->seo, 'sections' => $this->sections()]; }
    private function retainMedia(): void
    {
        $ids = SectionDefaults::mediaIds($this->sections()) + SectionDefaults::mediaIds($this->publication['sections'] ?? []);
        foreach ($this->media->toArray() as $item) if (!isset($ids[$item->id()])) $this->media->removeElement($item);
    }
}
