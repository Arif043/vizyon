<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/** A private post draft scoped to one configured page, topic and content language. */
#[ORM\Entity(repositoryClass: BlogPostRepository::class)]
#[ORM\Table(name: 'cms_blog_posts')]
#[ORM\Index(name: 'cms_blog_posts_scope', columns: ['pageKey', 'topic', 'locale'])]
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
        $this->pageKey = $pageKey; $this->topic = $topic; $this->locale = $locale;
        $this->createdAt = $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    /** Replaces validated plain-text draft values. */
    public function replace(string $title, string $excerpt, string $body): void
    {
        $this->title = $title; $this->excerpt = $excerpt; $this->body = $body;
        $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    /** Exposes the concurrency token. */
    public function version(): int { return $this->version; }
    /** Returns administrative content, never automatically published HTML. */
    public function toArray(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'excerpt' => $this->excerpt, 'body' => $this->body,
            'version' => $this->version, 'createdAt' => $this->createdAt->format(DATE_ATOM), 'updatedAt' => $this->updatedAt->format(DATE_ATOM)];
    }
}
