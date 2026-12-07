<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** One weekly bookable start of the plan, for example "Monday 09:00, consultation"; each date of it takes one booking. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_slot')]
#[ORM\UniqueConstraint(name: 'appointment_slot_unique', columns: ['type_id', 'weekday', 'startMinute'])]
#[ORM\Index(name: 'appointment_slot_day', columns: ['weekday', 'startMinute'])]
#[ORM\Index(name: 'appointment_slot_type_lookup', columns: ['type_id'])]
class AppointmentSlot
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /** Weekday 1 (Monday) to 7 (Sunday); the start counts minutes from local midnight. */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: AppointmentType::class)]
        #[ORM\JoinColumn(name: 'type_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private AppointmentType $type,
        #[ORM\Column(type: 'smallint')]
        private int $weekday,
        #[ORM\Column(type: 'integer')]
        private int $startMinute,
    ) {
        $this->createdAt = Utc::now();
    }

    /** Returns the generated id; null before the first flush. */
    public function id(): ?int { return $this->id; }

    /** Returns the appointment type booked in this slot. */
    public function type(): AppointmentType { return $this->type; }

    /** Returns weekday and start minute. */
    public function when(): array { return [$this->weekday, $this->startMinute]; }

    /** Returns the slot as the CMS shows it. */
    public function view(): array
    {
        return ['id' => $this->id, 'weekday' => $this->weekday, 'start' => LocalTime::clock($this->startMinute), 'typeId' => $this->type->id()];
    }
}
