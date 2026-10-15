<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/** Plain-text visitor comment; only explicit moderation makes it publicly visible. */
#[ORM\Entity(repositoryClass: BlogCommentRepository::class)]
#[ORM\Table(name: 'cms_blog_comments')]
#[ORM\Index(name: 'cms_comments_public', columns: ['post_id', 'status', 'createdAt'])]
#[ORM\UniqueConstraint(name: 'cms_comments_request', columns: ['post_id', 'requestId'])]
final class BlogComment
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\ManyToOne(targetEntity: BlogPost::class, inversedBy: 'comments')]
    #[ORM\JoinColumn(name: 'post_id', nullable: false, onDelete: 'CASCADE')]
    private BlogPost $post;
    #[ORM\Column(length: 100)]
    private string $authorName;
    #[ORM\Column(type: 'text')]
    private string $body;
    #[ORM\Column(length: 32)]
    private string $requestId;
    #[ORM\Column(length: 16)]
    private string $status = 'pending';
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;
    /** Records only validated display data; never stores visitor email or IP addresses. */
    public function __construct(BlogPost $post, CommentInput $input)
    {
        $this->id = bin2hex(random_bytes(16)); $this->post = $post;
        $this->authorName = $input->authorName; $this->body = $input->body; $this->requestId = $input->requestId;
        $this->status = $post->commentMode() === 'direct' ? 'approved' : 'pending';
        $this->createdAt = $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $post->addComment($this);
    }
    /** Checks idempotent retries without exposing stored moderation state to visitors. */
    public function matches(CommentInput $input): bool { return $this->authorName === $input->authorName && $this->body === $input->body; }
    /** Exposes the optimistic-lock token to authorized moderation only. */
    public function version(): int { return $this->version; }
    /** Changes visibility, never the visitor's words or identity. */
    public function moderate(bool $approve): void
    {
        $this->status = $approve ? 'approved' : 'hidden';
        $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
    /** Exposes display fields publicly and adds moderation metadata only when requested. */
    public function toArray(bool $admin = false): array
    {
        return ['id' => $this->id, 'authorName' => $this->authorName, 'body' => $this->body, 'createdAt' => $this->createdAt->format(DATE_ATOM),
            ...($admin ? ['status' => $this->status, 'version' => $this->version] : [])];
    }
}
