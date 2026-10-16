<?php

declare(strict_types=1);

namespace Vizyon\Feature\Popup\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Media\Model\Media;

/** A locale-scoped campaign with a draft and an independently scheduled public snapshot. */
#[ORM\Entity(repositoryClass: PopupCampaignRepository::class)]
#[ORM\Table(name: 'cms_popup_campaigns')]
#[ORM\Index(name: 'cms_popup_locale', columns: ['locale'])]
#[ORM\Index(name: 'cms_popup_delivery', columns: ['locale', 'published', 'startsAt', 'endsAt'])]
final class PopupCampaign
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 12)]
    private string $locale;
    #[ORM\Column(length: 80)]
    private string $template;
    #[ORM\Column(type: 'json')]
    private array $settings = [];
    #[ORM\Column(type: 'json')]
    private array $elements = [];
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $publication = null;
    #[ORM\Column(type: 'boolean')]
    private bool $published = false;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $startsAt = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $endsAt = null;
    #[ORM\Column(type: 'integer')]
    private int $priority = 0;
    /** @var Collection<int, Media> */
    #[ORM\ManyToMany(targetEntity: Media::class)]
    #[ORM\JoinTable(name: 'cms_popup_campaign_media')]
    #[ORM\JoinColumn(name: 'campaign_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'media_id', referencedColumnName: 'id')]
    private Collection $media;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Stable IDs and locale/template ownership are assigned only on creation. */
    public function __construct(string $locale, string $template)
    {
        $this->id = bin2hex(random_bytes(16)); $this->locale = $locale; $this->template = $template;
        $this->media = new ArrayCollection(); $this->touch();
    }
    /** Returns the immutable definition key. */
    public function template(): string { return $this->template; }
    /** Returns the optimistic concurrency token. */
    public function version(): int { return $this->version; }
    /** Returns the editable values without changing the published snapshot. */
    public function elements(): array { return $this->elements; }
    /** Returns media retained by either draft or publication. */
    public function media(): array { return array_values($this->media->toArray()); }
    /** Returns only explicitly approved content and campaign settings. */
    public function publication(): ?array { return $this->publication; }
    /** Replaces a validated draft; the existing public period remains unchanged. */
    public function replace(array $settings, array $elements, array $references): void
    {
        $this->settings = $settings; $this->elements = $elements;
        foreach ($references as $item) if (!$this->media->contains($item)) $this->media->add($item);
        $this->retain(); $this->touch();
    }
    /** Approves a snapshot whose window is evaluated at delivery time. */
    public function publish(array $definitions, string $label): void
    {
        $this->publication = [...$this->settings, 'elements' => $this->elements, 'definitions' => $definitions, 'label' => $label];
        $this->published = true; $this->priority = $this->settings['priority'];
        $this->startsAt = CampaignWindow::instant($this->settings['startsAt'], 'startsAt');
        $this->endsAt = CampaignWindow::instant($this->settings['endsAt'], 'endsAt');
        $this->retain(); $this->touch();
    }
    /** Immediately withdraws a live or scheduled campaign, retaining its draft. */
    public function withdraw(): void
    {
        $this->published = false; $this->publication = null; $this->startsAt = $this->endsAt = null;
        $this->retain(); $this->touch();
    }
    private function retain(): void
    {
        $ids = SectionDefaults::mediaIds($this->elements) + SectionDefaults::mediaIds($this->publication['elements'] ?? []);
        foreach ($this->media->toArray() as $item) if (!isset($ids[$item->id()])) $this->media->removeElement($item);
    }
    private function touch(): void { $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC')); }
    /** Exposes management status separately from unsaved draft changes. */
    public function view(DateTimeImmutable $now): array
    {
        $snapshot = $this->publication === null ? null : array_intersect_key($this->publication, $this->settings + ['elements' => true]);
        return ['id' => $this->id, 'template' => $this->template, 'locale' => $this->locale, ...$this->settings,
            'elements' => (object) $this->elements, 'version' => $this->version, 'status' => CampaignWindow::status($this->publication, $now),
            'published' => $this->published, 'hasUnpublishedChanges' => $snapshot !== null && $snapshot !== [...$this->settings, 'elements' => $this->elements],
            'publishedWindow' => $this->publication === null ? null : array_intersect_key($this->publication, array_flip(['startsAt', 'endsAt'])),
            'updatedAt' => $this->updatedAt->format(DATE_ATOM)];
    }
}
