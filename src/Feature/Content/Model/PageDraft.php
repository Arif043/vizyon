<?php

declare(strict_types=1);

namespace Vizyon\Feature\Content\Model;

use Doctrine\ORM\Mapping as ORM;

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
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Creates a stable page/language identity without copying configuration into the DB. */
    public function __construct(string $pageKey, string $locale)
    {
        $this->id = self::identity($pageKey, $locale);
        $this->pageKey = $pageKey;
        $this->locale = $locale;
    }
    /** Returns the unique page/language identity. */
    public static function identity(string $key, string $locale): string { return $key . '@' . $locale; }
    /** Identifies the matching config entry. */
    public function pageKey(): string { return $this->pageKey; }
    /** Exposes the concurrency version. */
    public function version(): int { return $this->version; }
    /** Stores only server-validated page metadata. */
    public function replace(string $title, array $seo): void { $this->title = $title; $this->seo = $seo; }
    /** Returns persisted draft values, never public content. */
    public function values(): array { return ['title' => $this->title, 'seo' => $this->seo, 'version' => $this->version]; }
}
