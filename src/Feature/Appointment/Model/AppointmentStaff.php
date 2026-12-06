<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\Common\Collections\{ArrayCollection, Collection};
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Auth\Model\User;

/** A staff member; while active and not absent they provide one place during the opening hours. */
#[ORM\Entity]
#[ORM\Table(name: 'appointment_staff')]
#[ORM\Index(name: 'appointment_staff_user', columns: ['user_id'])]
class AppointmentStaff
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 100)]
    private string $name = '';
    #[ORM\Column(length: 254)]
    private string $email = '';
    #[ORM\Column(type: 'boolean')]
    private bool $active = true;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $user = null;
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $dailyLimit = null;
    /** @var Collection<int, AppointmentType> */
    #[ORM\ManyToMany(targetEntity: AppointmentType::class)]
    #[ORM\JoinTable(name: 'appointment_staff_type')]
    #[ORM\JoinColumn(name: 'staff_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'type_id', referencedColumnName: 'id', onDelete: 'CASCADE')]
    private Collection $types;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $updatedAt;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Creates a staff member from values validated by StaffInput. */
    public function __construct(array $values, array $types, ?User $user)
    {
        $this->types = new ArrayCollection();
        $this->apply($values, $types, $user);
    }

    /** Replaces contact data, offered types and the optional CMS account link. */
    public function apply(array $values, array $types, ?User $user): void
    {
        $this->name = $values['name']; $this->email = $values['email'];
        $this->active = $values['active']; $this->dailyLimit = $values['dailyLimit'];
        $this->user = $user;
        $this->types->clear();
        foreach ($types as $type) $this->types->add($type);
        $this->updatedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** Stops offering a type that is being deleted. */
    public function drop(AppointmentType $type): void { $this->types->removeElement($type); }

    /** Returns the generated id; null before the first flush. */
    public function id(): ?int { return $this->id; }

    /** Returns the optimistic concurrency token. */
    public function version(): int { return $this->version; }

    /** Returns the display name that bookings copy. */
    public function name(): string { return $this->name; }

    /** Returns the address that receives booking notifications; never shown publicly. */
    public function email(): string { return $this->email; }

    /** Returns the most bookings per local day, or null for no limit. */
    public function dailyLimit(): ?int { return $this->dailyLimit; }

    /** Returns the linked CMS account, if any. */
    public function user(): ?User { return $this->user; }

    /** Returns the ids of offered appointment types in ascending order. */
    public function typeIds(): array
    {
        $ids = array_map(static fn (AppointmentType $type) => $type->id(), $this->types->toArray());
        sort($ids);
        return $ids;
    }

    /** Returns the management view; absences are added by the caller. */
    public function view(): array
    {
        $account = $this->user?->toArray();
        $user = $account === null ? null : ['id' => $account['id'], 'label' => $account['fullName'] ?: $account['username']];
        return ['id' => $this->id, 'version' => $this->version, 'name' => $this->name, 'email' => $this->email, 'active' => $this->active,
            'user' => $user, 'dailyLimit' => $this->dailyLimit, 'typeIds' => $this->typeIds()];
    }
}
