<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/** A bookable kind of appointment (Terminart) with duration, buffers and booking limits. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_type')]
#[ORM\Index(name: 'appointment_type_order', columns: ['position'])]
class AppointmentType
{
    /** Settings stored as integer columns, in the order of the API fields. */
    public const NUMBERS = ['duration', 'bufferBefore', 'bufferAfter', 'slotInterval', 'leadMinutes', 'windowDays', 'position'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    /** @var array<string, array{name: string, description: string}> */
    #[ORM\Column(type: 'json')]
    private array $texts = [];
    #[ORM\Column(type: 'integer')]
    private int $duration = 30;
    #[ORM\Column(type: 'integer')]
    private int $bufferBefore = 0;
    #[ORM\Column(type: 'integer')]
    private int $bufferAfter = 0;
    #[ORM\Column(type: 'integer')]
    private int $slotInterval = 15;
    #[ORM\Column(type: 'integer')]
    private int $leadMinutes = 0;
    #[ORM\Column(type: 'integer')]
    private int $windowDays = 60;
    #[ORM\Column(length: 120)]
    private string $location = '';
    #[ORM\Column(type: 'boolean')]
    private bool $active = true;
    #[ORM\Column(type: 'integer')]
    private int $position = 0;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Creates a type from values validated by TypeInput. */
    public function __construct(array $values)
    {
        $this->apply($values);
    }

    /** Replaces all settings with validated values. */
    public function apply(array $values): void
    {
        $this->texts = $values['texts'];
        foreach (self::NUMBERS as $field) $this->{$field} = $values[$field];
        $this->location = $values['location'];
        $this->active = $values['active'];
        $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** Returns the generated id; null before the first flush. */
    public function id(): ?int { return $this->id; }

    /** Returns the optimistic concurrency token. */
    public function version(): int { return $this->version; }

    /** Returns name and description in the locale, falling back to the default locale. */
    public function text(string $locale, ?string $defaultLocale): array
    {
        $text = $this->texts[$locale] ?? $this->texts[$defaultLocale ?? ''] ?? reset($this->texts) ?: ['name' => '', 'description' => ''];
        return ['name' => $text['name'], 'description' => $text['description'], 'location' => $this->location];
    }

    /** Returns the management view; staff assignments are added by the caller. */
    public function view(): array
    {
        $numbers = []; foreach (self::NUMBERS as $field) $numbers[$field] = $this->{$field};
        return ['id' => $this->id, 'version' => $this->version, 'texts' => (object) $this->texts, ...$numbers,
            'location' => $this->location, 'active' => $this->active];
    }
}
