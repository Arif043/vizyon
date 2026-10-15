<?php

declare(strict_types=1);

namespace Vizyon\Feature\Blog\Model;

use Doctrine\ORM\Mapping as ORM;

/** Reserves both current and historical slugs so old links cannot become another post. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_blog_post_paths')]
final class BlogPostPath
{
    #[ORM\Id, ORM\Column(length: 80)]
    private string $pageKey;
    #[ORM\Id, ORM\Column(length: 12)]
    private string $locale;
    #[ORM\Id, ORM\Column(length: 160)]
    private string $slug;
    #[ORM\ManyToOne(targetEntity: BlogPost::class)]
    #[ORM\JoinColumn(name: 'post_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private BlogPost $post;
    /** Creates a reservation only inside the post publication transaction. */
    public function __construct(string $pageKey, string $locale, string $slug, BlogPost $post)
    {
        $this->pageKey = $pageKey; $this->locale = $locale; $this->slug = $slug; $this->post = $post;
    }
    /** Identifies the owner without exposing draft contents. */
    public function post(): BlogPost { return $this->post; }
}
