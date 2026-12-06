<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * The secret calendar subscription of one staff member. It has its own row so that a new address does not change the
 * staff member's version while the staff form is open.
 */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_staff_feed')]
#[ORM\UniqueConstraint(name: 'appointment_staff_feed_member', columns: ['staff_id'])]
#[ORM\UniqueConstraint(name: 'appointment_staff_feed_hash', columns: ['hash'])]
class AppointmentStaffFeed
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 32)]
    private string $seed;
    #[ORM\Column(length: 64)]
    private string $hash;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /** Creates the subscription with a token from FeedToken::create(). */
    public function __construct(
        #[ORM\OneToOne(targetEntity: AppointmentStaff::class)]
        #[ORM\JoinColumn(name: 'staff_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private AppointmentStaff $staff,
        string $seed, string $hash, DateTimeImmutable $now,
    ) {
        $this->replace($seed, $hash, $now);
    }

    /** Replaces the address; the previous one stops working at once. */
    public function replace(string $seed, string $hash, DateTimeImmutable $now): void
    {
        [$this->seed, $this->hash, $this->createdAt] = [$seed, $hash, Utc::of($now)];
    }

    /** Returns the staff member whose bookings the feed lists. */
    public function staff(): AppointmentStaff { return $this->staff; }

    /** Returns the seed the token is derived from. */
    public function seed(): string { return $this->seed; }

    /** Returns when the current address was created. */
    public function createdAt(): DateTimeImmutable { return $this->createdAt; }
}
