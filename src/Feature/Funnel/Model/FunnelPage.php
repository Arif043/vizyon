<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Appointment\Model\Utc;

/** One website page of a funnel: its station, template, address, field values and the deviations of hooks (the A/B tests). */
#[ORM\Entity]
#[ORM\Table(name: 'cms_funnel_pages')]
#[ORM\UniqueConstraint(name: 'cms_funnel_page_role', columns: ['funnel_id', 'role'])]
#[ORM\UniqueConstraint(name: 'cms_funnel_page_path', columns: ['locale', 'path'])]
final class FunnelPage
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\ManyToOne(targetEntity: Funnel::class)]
    #[ORM\JoinColumn(name: 'funnel_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Funnel $funnel;
    #[ORM\Column(length: 12)]
    private string $role;
    #[ORM\Column(length: 80)]
    private string $template;
    #[ORM\Column(length: 12)]
    private string $locale;
    /** Prefix-free path; null while no address is chosen. */
    #[ORM\Column(length: 160, nullable: true)]
    private ?string $path = null;
    /** Field values in the shape of blog field values. */
    #[ORM\Column(name: 'field_values', type: 'json')]
    private array $values = [];
    /** Hook id => the fields this hook shows differently. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $variants = null;
    #[ORM\Column(length: 120, options: ['default' => ''])]
    private string $seoTitle = '';
    #[ORM\Column(length: 300, options: ['default' => ''])]
    private string $seoDescription = '';
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;

    public function __construct(Funnel $funnel, string $role, string $template)
    {
        $this->id = bin2hex(random_bytes(16)); $this->funnel = $funnel; $this->role = $role;
        $this->template = $template; $this->locale = $funnel->locale(); $this->updatedAt = self::now();
    }

    /** Applies validated values; a part that is not given stays. */
    public function change(array $changes): void
    {
        foreach (['template', 'locale', 'values', 'variants', 'seoTitle', 'seoDescription'] as $key) if (array_key_exists($key, $changes)) $this->$key = $changes[$key];
        if (array_key_exists('path', $changes)) $this->path = $changes['path'] === '' ? null : $changes['path'];
        $this->updatedAt = self::now();
    }

    public function funnel(): Funnel { return $this->funnel; }
    public function role(): string { return $this->role; }
    public function locale(): string { return $this->locale; }
    public function template(): string { return $this->template; }
    public function path(): string { return $this->path ?? ''; }
    public function values(): array { return $this->values; }
    public function variants(): array { return PageRole::hasVariants($this->role) ? $this->variants ?? [] : []; }
    public function seoTitle(): string { return $this->seoTitle; }
    public function seoDescription(): string { return $this->seoDescription; }
    public function updatedAt(): string { return Utc::of($this->updatedAt)->format(DATE_ATOM); }

    /** The values a hook shows: the page's own, with the hook's deviations on top. */
    public function shown(string $hook): array
    {
        $variant = array_filter($this->variants()[$hook] ?? [], static fn (mixed $value): bool => !FieldValue::isEmpty($value));
        return [...$this->values, ...$variant];
    }

    /** Stored state for the dashboard. */
    public function view(): array
    {
        return ['role' => $this->role, 'template' => $this->template, 'path' => $this->path(), 'values' => $this->values,
            'variants' => $this->variants(), 'seoTitle' => $this->seoTitle, 'seoDescription' => $this->seoDescription, 'updatedAt' => $this->updatedAt()];
    }

    private static function now(): DateTimeImmutable { return new DateTimeImmutable('now', new DateTimeZone('UTC')); }
}
