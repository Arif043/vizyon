<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** A blocked date: the whole day, or one slot of the weekly plan on that day (holiday, vacation). */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_closure')]
#[ORM\Index(name: 'appointment_closure_day', columns: ['day'])]
#[ORM\Index(name: 'appointment_closure_slot_lookup', columns: ['slot_id'])]
class AppointmentClosure
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Receives values validated by PlanInput::closure(); a null slot blocks the whole day. */
    public function __construct(
        #[ORM\Column(type: 'date_immutable')]
        private DateTimeImmutable $day,
        #[ORM\ManyToOne(targetEntity: AppointmentSlot::class)]
        #[ORM\JoinColumn(name: 'slot_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
        private ?AppointmentSlot $slot,
        #[ORM\Column(length: 120)]
        private string $note,
    ) {}

    /** Returns the local date and the blocked slot id, null for the whole day. */
    public function blocks(): array { return [$this->day->format('Y-m-d'), $this->slot?->id()]; }

    /** Returns the closure as the CMS shows it. */
    public function view(): array
    {
        return ['id' => $this->id, 'date' => $this->day->format('Y-m-d'), 'slotId' => $this->slot?->id(), 'note' => $this->note];
    }
}
