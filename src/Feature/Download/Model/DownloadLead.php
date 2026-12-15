<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Vizyon\Feature\Appointment\Model\Utc;

/** A visitor's request for one offer with the consent texts they saw; confirmed by the first download from the e-mail link. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_download_leads')]
#[ORM\UniqueConstraint(name: 'cms_download_lead_token', columns: ['tokenHash'])]
#[ORM\UniqueConstraint(name: 'cms_download_lead_request', columns: ['requestId'])]
#[ORM\Index(name: 'cms_download_lead_email', columns: ['email'])]
#[ORM\Index(name: 'cms_download_lead_requested', columns: ['requestedAt'])]
#[ORM\Index(name: 'cms_download_lead_offer', columns: ['offer_id'])]
final class DownloadLead
{
    /** How long an e-mail link works. */
    public const LINK_DAYS = 7;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\ManyToOne(targetEntity: DownloadOffer::class)]
    #[ORM\JoinColumn(name: 'offer_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?DownloadOffer $offer;
    #[ORM\Column(length: 120)]
    private string $offerTitle;
    #[ORM\Column(length: 254)]
    private string $email;
    #[ORM\Column(length: 12)]
    private string $locale;
    #[ORM\Column(type: 'text')]
    private string $consentText = '';
    #[ORM\Column(type: 'boolean')]
    private bool $newsletter = false;
    #[ORM\Column(type: 'text')]
    private string $newsletterText = '';
    #[ORM\Column(length: 64)]
    private string $tokenHash = '';
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $requestId = null;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $requestedAt;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $expiresAt;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $confirmedAt = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $lastDownloadAt = null;
    #[ORM\Column(type: 'integer')]
    private int $downloads = 0;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $reachSyncedAt = null;
    #[ORM\Column(length: 200, options: ['default' => ''])]
    private string $reachError = '';

    /** Starts a lead for an offer and an address; request() sets the consent and the link. */
    public function __construct(DownloadOffer $offer, string $email)
    {
        $this->offer = $offer; $this->offerTitle = $offer->title(); $this->email = $email; $this->locale = $offer->locale();
    }

    /** Records a (repeated) request: the texts shown now, a fresh link and the request identity; an earlier newsletter consent stays. */
    public function request(array $consent, bool $newsletter, string $tokenHash, ?string $requestId, DateTimeImmutable $now): void
    {
        $this->consentText = $consent['consentText'];
        if ($newsletter) { $this->newsletter = true; $this->newsletterText = $consent['newsletterText']; $this->reachError = ''; }
        $this->offerTitle = $this->offer?->title() ?? $this->offerTitle;
        $this->tokenHash = $tokenHash; $this->requestId = $requestId;
        $this->requestedAt = $now; $this->expiresAt = $now->modify('+' . self::LINK_DAYS . ' days');
    }

    /** The first download confirms the address (double opt-in); later ones only count. */
    public function redeem(DateTimeImmutable $now): void
    {
        $this->confirmedAt ??= $now; $this->lastDownloadAt = $now; $this->downloads++;
    }

    /** Notes that Hostinger Reach accepted the contact. */
    public function reachSynced(DateTimeImmutable $now): void { $this->reachSyncedAt = $now; $this->reachError = ''; }

    /** Notes why Reach refused the address; it is not tried again until a new newsletter request. */
    public function reachRejected(string $reason): void { $this->reachError = mb_substr($reason, 0, 200); }

    /** Keeps the contact when its offer is deleted; the title stays for the export. */
    public function forgetOffer(): void { $this->offer = null; }

    /** True while the e-mail link works. */
    public function usable(DateTimeImmutable $now): bool { return $now < $this->expiresAt() && $this->offer?->published() === true; }
    /** Returns the offer, or null after it was deleted. */
    public function offer(): ?DownloadOffer { return $this->offer; }
    /** Returns the recipient address. */
    public function email(): string { return $this->email; }
    /** Returns the offer title, kept after the offer was deleted. */
    public function offerTitle(): string { return $this->offerTitle; }
    /** Returns the language of the e-mail. */
    public function locale(): string { return $this->locale; }
    /** Returns the moment the link stops working. */
    public function expiresAt(): DateTimeImmutable { return Utc::of($this->expiresAt); }

    /** Management and export view; the token hash and request identity never leave the server. */
    public function view(): array
    {
        // Stored as UTC wall times; Doctrine reads them in PHP's default zone, so they are reinterpreted as UTC.
        $date = static fn (?DateTimeImmutable $value): ?string => $value === null ? null : Utc::of($value)->format(DATE_ATOM);
        return ['id' => $this->id, 'email' => $this->email, 'offerId' => $this->offer?->id(), 'offerTitle' => $this->offerTitle, 'locale' => $this->locale,
            'confirmed' => $this->confirmedAt !== null, 'newsletter' => $this->newsletter && $this->confirmedAt !== null, 'newsletterRequested' => $this->newsletter,
            'consentText' => $this->consentText, 'newsletterText' => $this->newsletterText, 'requestedAt' => $date($this->requestedAt),
            'confirmedAt' => $date($this->confirmedAt), 'lastDownloadAt' => $date($this->lastDownloadAt), 'downloads' => $this->downloads,
            'reach' => $this->reachState(), 'reachError' => $this->reachError, 'reachSyncedAt' => $date($this->reachSyncedAt)];
    }

    /** synced, rejected, pending (confirmed newsletter contact not yet transferred) or null. */
    private function reachState(): ?string
    {
        if ($this->reachSyncedAt !== null) return 'synced';
        if ($this->reachError !== '') return 'rejected';
        return $this->newsletter && $this->confirmedAt !== null ? 'pending' : null;
    }
}
