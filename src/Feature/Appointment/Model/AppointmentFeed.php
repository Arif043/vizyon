<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** The single secret calendar subscription of all bookings; missing until someone creates an address. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_feed')]
#[ORM\UniqueConstraint(name: 'appointment_feed_hash', columns: ['hash'])]
class AppointmentFeed
{
    /** The id of the only row. */
    public const ID = 1;

    #[ORM\Id, ORM\Column(type: 'integer')]
    private int $id = self::ID;
    #[ORM\Column(length: 32)]
    private string $seed;
    #[ORM\Column(length: 64)]
    private string $hash;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;

    /** Creates the subscription with a token from FeedToken::create(). */
    public function __construct(string $seed, string $hash, DateTimeImmutable $now)
    {
        $this->replace($seed, $hash, $now);
    }

    /** Replaces the address; the previous one stops working at once. */
    public function replace(string $seed, string $hash, DateTimeImmutable $now): void
    {
        [$this->seed, $this->hash, $this->createdAt] = [$seed, $hash, Utc::of($now)];
    }

    /** Returns the seed the token is derived from. */
    public function seed(): string { return $this->seed; }

    /** Returns when the current address was created. */
    public function createdAt(): DateTimeImmutable { return $this->createdAt; }
}
