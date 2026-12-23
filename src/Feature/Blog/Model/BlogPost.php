<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Shared\Persistence\JsonDocument;

/** Scoped editable post with an independently published snapshot. */
#[ORM\Entity(repositoryClass: BlogPostRepository::class)]
#[ORM\Table(name: 'cms_blog_posts')]
#[ORM\Index(name: 'cms_blog_posts_scope', columns: ['pageKey', 'topic', 'locale'])]
#[ORM\Index(name: 'cms_blog_posts_published', columns: ['pageKey', 'topic', 'locale', 'publishedAt'])]
#[ORM\UniqueConstraint(name: 'cms_blog_posts_slug', columns: ['pageKey', 'locale', 'publishedSlug'])]
final class BlogPost
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 80)]
    private string $pageKey;
    #[ORM\Column(length: 80)]
    private string $topic;
    #[ORM\Column(length: 12)]
    private string $locale;
    #[ORM\Column(length: 200)]
    private string $title = '';
    #[ORM\Column(type: 'text')]
    private string $excerpt = '';
    #[ORM\Column(type: 'text', length: 16777215)]
    private string $body = '';
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $bodyDelta = null;
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $elements = null;
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $publication = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $publishedAt = null;
    #[ORM\Column(length: 160, nullable: true)]
    private ?string $publishedSlug = null;
    #[ORM\Column(length: 16, options: ['default' => 'moderated'])]
    private string $commentMode = 'moderated';
    /** @var Collection<int, Media> */
    #[ORM\ManyToMany(targetEntity: Media::class)]
    #[ORM\JoinTable(name: 'cms_blog_post_media')]
    #[ORM\JoinColumn(name: 'post_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'media_id', referencedColumnName: 'id')]
    private Collection $media;
    /** @var Collection<int, BlogComment> */
    #[ORM\OneToMany(targetEntity: BlogComment::class, mappedBy: 'post', cascade: ['remove'], fetch: 'EXTRA_LAZY')]
    private Collection $comments;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Server-generated identities cannot be reassigned to another page or locale. */
    public function __construct(string $pageKey, string $topic, string $locale)
    {
        $this->id = bin2hex(random_bytes(16));
        $this->media = new ArrayCollection();
        $this->comments = new ArrayCollection();
        $this->pageKey = $pageKey; $this->topic = $topic; $this->locale = $locale;
        $this->createdAt = $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    /** Replaces validated draft text and its optional formatting document. */
    public function replace(string $title, string $excerpt, string $body, ?array $bodyDelta = null): void
    {
        $this->title = $title; $this->excerpt = $excerpt; $this->body = $body; $this->bodyDelta = $bodyDelta;
        $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    /** Exposes the concurrency token. */
    public function version(): int { return $this->version; }
    /** Maintains the inverse side so deleting a post also removes managed comments. */
    public function addComment(BlogComment $comment): void { if (!$this->comments->contains($comment)) $this->comments->add($comment); }
    /** Detaches a deleted child from the inverse collection before later flushes. */
    public function removeComment(BlogComment $comment): void { $this->comments->removeElement($comment); }
    /** Counts retained comments without loading their text into the editor response. */
    public function commentCount(): int { return $this->comments->count(); }
    /** Returns the immediately effective comment policy, independently of draft publication. */
    public function commentMode(): string { return $this->commentMode; }
    /** Changes acceptance of future comments without altering existing moderation decisions. */
    public function changeCommentMode(string $mode): void
    {
        if (!in_array($mode, ['disabled', 'moderated', 'direct'], true)) throw new \InvalidArgumentException('Invalid comment mode.');
        $this->commentMode = $mode;
    }
    /** Stores configured values and synchronizes reference-safe media ownership. */
    public function content(string $label, string $body, ?array $delta, array $elements, array $media): void
    {
        $changed = !JsonDocument::same([$this->title, $this->body, $this->bodyDelta, $this->elements], [$label, $body, $delta, $elements]);
        $this->title = $label; $this->body = $body; $this->bodyDelta = $delta; $this->elements = $elements;
        if ($changed) $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->syncMedia($media);
    }
    private function syncMedia(array $media): void
    {
        $published = SectionDefaults::mediaIds($this->publication ?? []);
        foreach ($this->media->toArray() as $item) if (!isset($media[$item->id()]) && !isset($published[$item->id()])) $this->media->removeElement($item);
        foreach ($media as $item) if (!$this->media->contains($item)) $this->media->add($item);
    }
    /** Copies a fully validated draft; later saves cannot change the live snapshot. */
    public function publish(array $elements, ?string $slug = null): void
    {
        $this->elements = $elements; $before = [$this->publication, $this->publishedSlug];
        $this->publishedSlug = $slug ?? PostSlug::fromTitle($this->title);
        $this->publication = $this->document($elements);
        // Unchanged saves keep updatedAt (sitemap lastmod); publishedAt is the first publication and never moves again.
        if (!JsonDocument::same($before, [$this->publication, $this->publishedSlug])) $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->publishedAt ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->retainDraftAndPublishedMedia();
    }
    /** Removes public visibility, preserving the editable draft and the date of the first publication. */
    public function unpublish(): void
    {
        $this->publication = null;
        $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $this->retainDraftAndPublishedMedia();
    }
    private function retainDraftAndPublishedMedia(): void
    {
        $ids = SectionDefaults::mediaIds([$this->elements ?? [], $this->bodyDelta ?? []]); $draft = [];
        foreach ($this->media as $item) if (isset($ids[$item->id()])) $draft[$item->id()] = $item;
        $this->syncMedia($draft);
    }
    private function document(?array $elements = null): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'bodyDelta' => $this->bodyDelta, 'elements' => $elements ?? $this->elements ?? []];
    }
    /** Time of the first publication (UTC), or null while hidden. */
    public function publishedAt(): ?DateTimeImmutable { return $this->publication === null ? null : $this->publishedAt; }
    /** Exposes only the immutable public document, never newer draft fields. */
    public function publication(): ?array { return $this->publication; }
    /** Returns persisted custom values; null identifies legacy metadata not yet adopted. */
    public function elements(): ?array { return $this->elements; }
    /** Returns only media owned by this post. */
    public function media(): array { return array_values($this->media->toArray()); }
    /** Returns administrative content, never automatically published HTML. */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'excerpt' => $this->excerpt, 'body' => $this->body,
            'bodyDelta' => $this->bodyDelta,
            'status' => $this->publication === null ? 'draft' : 'published', 'publishedAt' => $this->publishedAt()?->format(DATE_ATOM),
            'slug' => $this->publishedSlug,
            'hasUnpublishedChanges' => $this->publication !== null && $this->publication !== $this->document(),
            'version' => $this->version, 'createdAt' => $this->createdAt->format(DATE_ATOM), 'updatedAt' => $this->updatedAt->format(DATE_ATOM)];
    }
}
