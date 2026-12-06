<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** A period in local wall-clock time in which a staff member provides no place. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_absence')]
#[ORM\Index(name: 'appointment_absence_period', columns: ['staff_id', 'startsAt'])]
class StaffAbsence
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Receives values validated by ScheduleInput::absence(); times carry no zone. */
    public function __construct(
        #[ORM\ManyToOne(targetEntity: AppointmentStaff::class)]
        #[ORM\JoinColumn(name: 'staff_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private AppointmentStaff $staff,
        #[ORM\Column(type: 'datetime_immutable')]
        private DateTimeImmutable $startsAt,
        #[ORM\Column(type: 'datetime_immutable')]
        private DateTimeImmutable $endsAt,
        #[ORM\Column(length: 120)]
        private string $note,
    ) {}

    /** Returns the staff member this absence belongs to. */
    public function staff(): AppointmentStaff { return $this->staff; }

    /** Returns the absence as the API presents it. */
    public function view(): array
    {
        return ['id' => $this->id, 'start' => $this->startsAt->format(LocalTime::MOMENT),
            'end' => $this->endsAt->format(LocalTime::MOMENT), 'note' => $this->note];
    }
}
