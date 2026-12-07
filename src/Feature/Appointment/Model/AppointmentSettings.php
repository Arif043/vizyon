<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** The single row of editable booking rules; missing until the first save, then the defaults apply. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_settings')]
class AppointmentSettings
{
    /** The id of the only row. */
    public const ID = 1;

    #[ORM\Id, ORM\Column(type: 'integer')]
    private int $id = self::ID;
    #[ORM\Column(type: 'integer')]
    private int $cancelHours;
    #[ORM\Column(type: 'integer')]
    private int $reminderHours;
    #[ORM\Column(type: 'integer')]
    private int $retentionMonths;
    #[ORM\Column(type: 'integer')]
    private int $openPerEmail;
    #[ORM\Column(length: 254, options: ['default' => ''])]
    private string $notifyEmail = '';
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Starts with the default rules. */
    public function __construct()
    {
        $this->update((new BookingPolicy())->view());
    }

    /** Replaces the rules with values validated by SettingsInput. */
    public function update(array $values): void
    {
        [$this->cancelHours, $this->reminderHours] = [$values['cancelHours'], $values['reminderHours']];
        [$this->retentionMonths, $this->openPerEmail] = [$values['retentionMonths'], $values['openPerEmail']];
        $this->notifyEmail = $values['notifyEmail'] ?? '';
        $this->updatedAt = Utc::now();
    }

    /** Returns the optimistic concurrency token. */
    public function version(): int { return $this->version; }

    /** Returns the address for new bookings and cancellations; empty means the sender address. */
    public function notifyEmail(): string { return $this->notifyEmail; }

    /** Returns the rules as a policy. */
    public function policy(): BookingPolicy
    {
        return new BookingPolicy($this->cancelHours, $this->reminderHours, $this->retentionMonths, $this->openPerEmail);
    }
}
