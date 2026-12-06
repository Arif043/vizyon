<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** A dated exception to the weekly hours: closed all day, closed for a period or open for an extra period. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_exception')]
#[ORM\Index(name: 'appointment_exception_day', columns: ['day'])]
class OpeningOverride
{
    public const CLOSED = 'closed';
    public const OPEN = 'open';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Receives values validated by ScheduleInput::override(). */
    public function __construct(
        #[ORM\Column(type: 'date_immutable')]
        private DateTimeImmutable $day,
        #[ORM\Column(length: 6)]
        private string $kind,
        #[ORM\Column(type: 'integer', nullable: true)]
        private ?int $startMinute,
        #[ORM\Column(type: 'integer', nullable: true)]
        private ?int $endMinute,
        #[ORM\Column(length: 120)]
        private string $note,
    ) {}

    /** Returns the exception as the API presents it; a closed day without times has null start and end. */
    public function view(): array
    {
        return ['id' => $this->id, 'date' => $this->day->format('Y-m-d'), 'kind' => $this->kind,
            'start' => $this->startMinute === null ? null : LocalTime::clock($this->startMinute),
            'end' => $this->endMinute === null ? null : LocalTime::clock($this->endMinute), 'note' => $this->note];
    }
}
