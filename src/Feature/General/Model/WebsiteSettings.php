<?php

declare(strict_types=1);

namespace App\Feature\General\Model;

use App\Feature\Media\Model\Media;
use Doctrine\ORM\Mapping as ORM;

/** Singleton website defaults; page-specific titles remain separate overrides. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_website_settings')]
final class WebsiteSettings
{
    #[ORM\Id, ORM\Column(type: 'integer')]
    private int $id = 1;
    #[ORM\Column(length: 200)]
    private string $defaultTitle = '';
    #[ORM\ManyToOne(targetEntity: Media::class)]
    #[ORM\JoinColumn(name: 'favicon_id', nullable: true)]
    private ?Media $favicon = null;
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $seo = null;

    /** Replaces website-wide head metadata without changing title or favicon. */
    public function setSeo(SeoSettings $seo): void { $this->seo = $seo->values; }
    /** Returns honest empty metadata for installations predating SEO configuration. */
    public function seo(): SeoSettings { return SeoSettings::fromInput($this->seo ?? []); }

    /** Sets the validated website-wide fallback. */
    public function title(string $title): void { $this->defaultTitle = $title; }
    /** Replaces or clears the icon without deleting existing media references. */
    public function favicon(?Media $media): void { $this->favicon = $media; }
    /** Returns the current icon for reference-safe replacement and cleanup. */
    public function currentFavicon(): ?Media { return $this->favicon; }
    /** Resolves a page's explicit title before the website-wide fallback. */
    public function titleFor(?string $pageTitle): string
    {
        return trim($pageTitle ?? '') !== '' ? trim($pageTitle) : $this->defaultTitle;
    }

    /** Exposes website data, not administrative or filesystem information. */
    public function toArray(string $basePath = ''): array
    {
        return ['defaultTitle' => $this->defaultTitle, 'favicon' => $this->favicon?->toArray($basePath),
            'seo' => $this->seo()->values, 'headTags' => $this->seo()->tags()];
    }
}
