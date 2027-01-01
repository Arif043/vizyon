<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Appointment\Model\Utc;

/**
 * One application to an application funnel: contact data, the answers as they were asked, whether they fit and where
 * the sales conversation stands. It is an inquiry of the applicant and stays until the operator deletes it.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_applications')]
#[ORM\Index(name: 'cms_application_funnel', columns: ['funnelId', 'createdAt'])]
#[ORM\Index(name: 'cms_application_email', columns: ['email'])]
#[ORM\UniqueConstraint(name: 'cms_application_request', columns: ['requestId'])]
final class Application
{
    public const STATUSES = ['new', 'scheduled', 'won', 'lost'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 32)]
    private string $funnelId;
    #[ORM\Column(length: 120)]
    private string $funnelTitle;
    #[ORM\Column(length: 12)]
    private string $locale;
    #[ORM\Column(length: 254)]
    private string $email;
    #[ORM\Column(length: 100)]
    private string $name;
    #[ORM\Column(length: 40, options: ['default' => ''])]
    private string $phone;
    /** @var list<array{id: string, label: string, value: string, fit: ?bool}> */
    #[ORM\Column(type: 'json')]
    private array $answers;
    #[ORM\Column(type: 'boolean')]
    private bool $fit;
    #[ORM\Column(type: 'text')]
    private string $consentText;
    #[ORM\Column(length: 12, options: ['default' => 'new'])]
    private string $status = 'new';
    /** Order value in cents, once the application was won. */
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $value = null;
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $originKey;
    #[ORM\Column(length: 8, options: ['default' => ''])]
    private string $hook;
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $requestId;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    /** When the applicant booked the conversation. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $bookedAt = null;
    /** When the application was won; revenue counts on this day. */
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $wonAt = null;

    /** @param array $data funnelId, funnelTitle, locale, email, name, phone, answers, fit, consentText, originKey, hook, requestId */
    public function __construct(array $data, DateTimeImmutable $now)
    {
        foreach (['funnelId', 'funnelTitle', 'locale', 'email', 'name', 'phone', 'answers', 'fit', 'consentText', 'originKey', 'hook', 'requestId'] as $key) $this->$key = $data[$key];
        $this->createdAt = $now;
    }

    /** Stores the operator's status and order value; the value only counts for won applications. */
    public function decide(string $status, ?int $value, DateTimeImmutable $now): void
    {
        $this->status = $status; $this->value = $value;
        $this->wonAt = $status === 'won' ? ($this->wonAt ?? $now) : null;
    }

    /** Notes the booked conversation; a new application becomes scheduled. */
    public function booked(DateTimeImmutable $at): void
    {
        $this->bookedAt = $at;
        if ($this->status === 'new') $this->status = 'scheduled';
    }

    public function id(): ?int { return $this->id; }
    public function funnelId(): string { return $this->funnelId; }
    public function email(): string { return $this->email; }
    public function originKey(): string { return $this->originKey; }
    public function hook(): string { return $this->hook; }
    public function createdAt(): DateTimeImmutable { return Utc::of($this->createdAt); }

    /** Management and export view; the request identity stays inside. */
    public function view(): array
    {
        $date = static fn (?DateTimeImmutable $value): ?string => $value === null ? null : Utc::of($value)->format(DATE_ATOM);
        return ['id' => $this->id, 'funnelId' => $this->funnelId, 'funnelTitle' => $this->funnelTitle, 'email' => $this->email, 'name' => $this->name, 'phone' => $this->phone,
            'answers' => $this->answers, 'fit' => $this->fit, 'status' => $this->status, 'value' => $this->value === null ? null : $this->value / 100,
            'createdAt' => $date($this->createdAt), 'bookedAt' => $date($this->bookedAt), 'wonAt' => $date($this->wonAt)];
    }
}
