<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Doctrine\ORM\Mapping as ORM;
use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Vizyon\Feature\Media\Model\Media;

/** Locale-specific custom general values, independent of fixed website settings. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_general_content')]
final class GeneralContent
{
    #[ORM\Id, ORM\Column(length: 12)]
    private string $id;
    #[ORM\Column(type: 'json')]
    private array $elements = [];
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;
    /** @var Collection<int, Media> */
    #[ORM\ManyToMany(targetEntity: Media::class)]
    #[ORM\JoinTable(name: 'cms_general_content_media')]
    #[ORM\JoinColumn(name: 'content_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'media_id', referencedColumnName: 'id')]
    private Collection $media;
    /** Uses the active content locale as its stable identity. */
    public function __construct(string $locale) { $this->id = $locale; $this->media = new ArrayCollection(); }
    /** Returns saved content without copying configuration into persistence. */
    public function elements(): array { return $this->elements; }
    /** Exposes the optimistic concurrency token. */
    public function version(): int { return $this->version; }
    /** Returns owned references for isolated upload validation and cleanup. */
    public function media(): array { return array_values($this->media->toArray()); }
    /** Replaces validated values and synchronizes reference-safe media ownership. */
    public function replace(array $elements, array $media): void
    {
        $this->elements = $elements;
        foreach ($this->media->toArray() as $item) if (!isset($media[$item->id()])) $this->media->removeElement($item);
        foreach ($media as $item) if (!$this->media->contains($item)) $this->media->add($item);
    }
}
