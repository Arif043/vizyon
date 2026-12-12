<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Feature\Media\Model\Media;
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
    #[ORM\Column(name: 'social_profiles', type: 'json', nullable: true)]
    private ?array $socialProfiles = null;
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $presentation = null;
    #[ORM\Column(name: 'robots_txt', type: 'text', nullable: true)]
    private ?string $robotsTxt = null;
    #[ORM\Column(name: 'llms_txt', type: 'text', nullable: true)]
    private ?string $llmsTxt = null;
    #[ORM\Column(name: 'mail_texts', type: 'json', nullable: true)]
    private ?array $mailTexts = null;
    #[ORM\ManyToOne(targetEntity: Media::class)]
    #[ORM\JoinColumn(name: 'seo_preview_id', nullable: true)]
    private ?Media $seoPreview = null;
    #[ORM\ManyToOne(targetEntity: Media::class)]
    #[ORM\JoinColumn(name: 'publisher_logo_id', nullable: true)]
    private ?Media $publisherLogo = null;

    /** Returns owned SEO images for safe replacement. */
    public function seoMedia(string $slot): ?Media { return $slot === 'preview' ? $this->seoPreview : $this->publisherLogo; }
    /** Assigns already optimized media; callers coordinate cleanup after commit. */
    public function setSeoMedia(string $slot, ?Media $media): void
    {
        if ($slot === 'preview') $this->seoPreview = $media;
        else $this->publisherLogo = $media;
    }

    /** Replaces only ordered social profiles. */
    public function setSocialProfiles(SocialProfiles $profiles): void { $this->socialProfiles = $profiles->values; }
    /** Returns all saved links incl. `visible` (older rows count as visible) without generating new identities. */
    public function socialProfiles(): array
    {
        return array_map(static fn (array $profile): array => $profile + ['visible' => true], $this->socialProfiles ?? []);
    }
    /** Links the website may show: visible profiles only, in the public shape `id`, `label`, `url`. */
    public function publicSocialProfiles(): array
    {
        $visible = array_filter($this->socialProfiles(), static fn (array $profile): bool => $profile['visible']);
        return array_values(array_map(static fn (array $profile): array => array_diff_key($profile, ['visible' => true]), $visible));
    }
    /** Replaces only website locale and display choices. */
    public function setPresentation(PresentationSettings $settings): void { $this->presentation = $settings->values; }
    /** Preserves unset values on older installations. */
    public function presentation(): array { return WebsiteLanguages::normalize($this->presentation ?? PresentationSettings::emptyValues()); }

    /** Null uses the deployment-aware default; an empty string explicitly allows crawling. */
    public function robotsTxt(): ?string { return $this->robotsTxt; }
    /** Stores validated crawler instructions independently of website metadata. */
    public function setRobotsTxt(?string $content): void { $this->robotsTxt = $content; }

    /** Returns published Markdown or null while the file is absent. */
    public function llmsTxt(): ?string { return $this->llmsTxt; }
    /** Publishes or withdraws the validated document. */
    public function setLlmsTxt(LlmsInput $input): void { $this->llmsTxt = $input->content; }

    /** Returns the stored e-mail text overrides by language, see MailTexts. */
    public function mailTexts(): array { return $this->mailTexts ?? []; }
    /** Replaces the overrides of one language; an empty set removes the language. */
    public function setMailTexts(string $language, array $overrides): void
    {
        $texts = $this->mailTexts ?? [];
        if ($overrides === []) unset($texts[$language]); else $texts[$language] = $overrides;
        $this->mailTexts = $texts === [] ? null : $texts;
    }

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
            'seo' => $this->seo()->values, 'headTags' => $this->seo()->tags(),
            'headLinks' => \Vizyon\Feature\Media\Model\FaviconSet::links($this->favicon?->toArray($basePath)),
            'seoMedia' => ['preview' => $this->seoPreview?->toArray($basePath), 'logo' => $this->publisherLogo?->toArray($basePath)],
            'socialProfiles' => $this->publicSocialProfiles(), 'presentation' => $this->presentation(),
            'routing' => WebsiteLanguages::policy($this->presentation())];
    }

    /** Editor view: like toArray(), but with hidden social profiles and their `visible` flag. */
    public function toAdminArray(string $basePath = ''): array
    {
        return ['socialProfiles' => $this->socialProfiles()] + $this->toArray($basePath);
    }
}
