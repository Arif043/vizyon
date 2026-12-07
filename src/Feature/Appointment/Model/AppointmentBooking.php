<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/** One booked date of a weekly slot; times are stored in UTC. A slot's date holds at most one confirmed booking. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_booking')]
#[ORM\Index(name: 'appointment_booking_slot', columns: ['slot_id'])]
#[ORM\Index(name: 'appointment_booking_start', columns: ['startsAt'])]
#[ORM\Index(name: 'appointment_booking_email', columns: ['email'])]
#[ORM\Index(name: 'appointment_booking_type_lookup', columns: ['type_id'])]
#[ORM\UniqueConstraint(name: 'appointment_booking_cancel', columns: ['cancelHash'])]
#[ORM\Index(name: 'appointment_booking_retention', columns: ['anonymizedAt', 'endsAt'])]
#[ORM\UniqueConstraint(name: 'appointment_booking_request', columns: ['requestId'])]
class AppointmentBooking
{
    public const CONFIRMED = 'confirmed';
    public const CANCELLED_BY_CUSTOMER = 'cancelled_by_customer';
    public const CANCELLED_BY_STAFF = 'cancelled_by_staff';
    public const NO_SHOW = 'no_show';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: AppointmentType::class)]
    #[ORM\JoinColumn(name: 'type_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?AppointmentType $type;
    #[ORM\ManyToOne(targetEntity: AppointmentSlot::class)]
    #[ORM\JoinColumn(name: 'slot_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?AppointmentSlot $slot;
    #[ORM\Column(length: 120)]
    private string $typeName;
    #[ORM\Column(length: 120)]
    private string $location;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $startsAt;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $endsAt;
    #[ORM\Column(length: 24)]
    private string $status = self::CONFIRMED;
    #[ORM\Column(length: 100)]
    private string $name;
    #[ORM\Column(length: 254)]
    private string $email;
    #[ORM\Column(length: 40)]
    private string $phone;
    #[ORM\Column(type: 'text')]
    private string $message;
    #[ORM\Column(length: 20)]
    private string $locale;
    #[ORM\Column(length: 64)]
    private string $cancelHash;
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $cancelSeed;
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $requestId;
    #[ORM\Column(length: 500, options: ['default' => ''])]
    private string $cancelReason = '';
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $remindedAt = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $anonymizedAt = null;
    #[ORM\Column(type: 'text')]
    private string $note = '';
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Books one date of a weekly slot at $now; $service holds the localized name and location, $contact the values validated by BookingInput, $cancel [hash, seed]. */
    public function __construct(AppointmentSlot $plan, array $service, Slot $slot, array $contact, array $cancel, DateTimeImmutable $now)
    {
        [$this->slot, $this->type, $this->typeName, $this->location] = [$plan, $plan->type(), $service['name'], $service['location']];
        [$this->startsAt, $this->endsAt] = [$slot->startsAt, $slot->endsAt];
        [$this->name, $this->email, $this->phone, $this->message] = [$contact['name'], $contact['email'], $contact['phone'], $contact['message']];
        [$this->locale, $this->requestId, $this->cancelHash, $this->cancelSeed] = [$contact['locale'], $contact['requestId'], $cancel[0], $cancel[1] ?? null];
        $this->createdAt = $this->updatedAt = $now->setTimezone(Utc::zone());
    }

    /** Returns the generated id; null before the first flush. */
    public function id(): ?int { return $this->id; }

    /** Returns the optimistic concurrency token. */
    public function version(): int { return $this->version; }

    /** Returns one of the four status constants. */
    public function status(): string { return $this->status; }

    /** Returns the booked type; null after that type was deleted. */
    public function type(): ?AppointmentType { return $this->type; }

    /** Returns the beginning in UTC. */
    public function startsAt(): DateTimeImmutable { return Utc::of($this->startsAt); }

    /** Returns when the visitor booked, in UTC. */
    public function createdAt(): DateTimeImmutable { return Utc::of($this->createdAt); }

    /** Returns the seed of the cancel token and its hash; the seed is null for bookings before stage 4 or after anonymization. */
    public function cancelSeed(): array { return [$this->cancelSeed, $this->cancelHash]; }

    /** Returns the key of the slot date this booking occupies, or null after its weekly slot was deleted. */
    public function occupies(): ?string
    {
        return $this->slot === null ? null : Slot::key((int) $this->slot->id(), Utc::of($this->startsAt));
    }

    /** Returns contact data and texts the e-mails need. */
    public function details(): array
    {
        return ['id' => $this->id, 'typeName' => $this->typeName, 'location' => $this->location,
            'startsAt' => Utc::of($this->startsAt), 'endsAt' => Utc::of($this->endsAt), 'name' => $this->name, 'email' => $this->email,
            'phone' => $this->phone, 'message' => $this->message, 'locale' => $this->locale, 'version' => $this->version,
            'calendarId' => substr($this->cancelHash, 0, 24), 'cancelReason' => $this->cancelReason];
    }

    /** Changes the status; cancelled bookings free their slot date immediately. Only a cancellation by the operator keeps a reason. */
    public function changeStatus(string $status, string $reason = ''): void
    {
        $this->status = $status; $this->cancelReason = $status === self::CANCELLED_BY_STAFF ? $reason : ''; $this->touch();
    }

    /** Records that the reminder was queued (or deliberately skipped), so it is never sent twice. */
    public function remind(DateTimeImmutable $now): void { $this->remindedAt = $now; }

    /** Forgets a deleted weekly slot or type; time, name and location stay. */
    public function forget(AppointmentSlot|AppointmentType $removed): void
    {
        if ($removed === $this->slot) $this->slot = null;
        if ($removed === $this->type) $this->type = null;
    }

    /** Replaces the internal note that only the CMS shows. */
    public function annotate(string $note): void
    {
        $this->note = $note; $this->touch();
    }

    /** Returns the CMS view in the website time zone. */
    public function view(DateTimeZone $zone): array
    {
        return ['id' => $this->id, 'version' => $this->version, 'status' => $this->status,
            'start' => Utc::of($this->startsAt)->setTimezone($zone)->format(LocalTime::MOMENT),
            'end' => Utc::of($this->endsAt)->setTimezone($zone)->format(LocalTime::MOMENT), 'startsAt' => Utc::of($this->startsAt)->format(DATE_ATOM),
            'type' => ['id' => $this->type?->id(), 'name' => $this->typeName], 'location' => $this->location,
            'name' => $this->name, 'email' => $this->email,
            'phone' => $this->phone, 'message' => $this->message, 'locale' => $this->locale, 'note' => $this->note, 'cancelReason' => $this->cancelReason,
            'createdAt' => Utc::of($this->createdAt)->format(DATE_ATOM), 'remindedAt' => $this->remindedAt === null ? null : Utc::of($this->remindedAt)->format(DATE_ATOM),
            'anonymized' => $this->anonymizedAt !== null];
    }

    /** Returns what the visitor may see: no note, no other booking. */
    public function publicView(DateTimeZone $zone): array
    {
        return ['service' => $this->typeName, 'location' => $this->location, 'status' => $this->status,
            'start' => Utc::of($this->startsAt)->setTimezone($zone)->format(LocalTime::MOMENT),
            'end' => Utc::of($this->endsAt)->setTimezone($zone)->format(LocalTime::MOMENT), 'timezone' => $zone->getName()];
    }

    private function touch(): void { $this->updatedAt = Utc::now(); }
}
