<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use Doctrine\ORM\Mapping as ORM;

/** One weekly opening period in local time, shared by all staff and appointment types. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_opening_hours')]
class OpeningInterval
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;

    /** Weekday 1 (Monday) to 7 (Sunday); minutes count from local midnight, the end may be 1440. */
    public function __construct(
        #[ORM\Column(type: 'smallint')]
        private int $weekday,
        #[ORM\Column(type: 'integer')]
        private int $startMinute,
        #[ORM\Column(type: 'integer')]
        private int $endMinute,
    ) {}

    /** Returns weekday, start and end as the API presents them. */
    public function view(): array
    {
        return ['weekday' => $this->weekday, 'start' => LocalTime::clock($this->startMinute), 'end' => LocalTime::clock($this->endMinute)];
    }
}
