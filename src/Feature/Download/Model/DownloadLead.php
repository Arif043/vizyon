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
#[ORM\Index(name: 'cms_download_lead_series', columns: ['seriesNextAt'])]
#[ORM\UniqueConstraint(name: 'cms_download_lead_unsubscribe', columns: ['unsubscribeHash'])]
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
    /** Where the contact came from: campaign source or referring site, campaign name, and the page with the form. */
    #[ORM\Column(length: 60, options: ['default' => ''])]
    private string $source = '';
    #[ORM\Column(length: 80, options: ['default' => ''])]
    private string $campaign = '';
    #[ORM\Column(length: 200, options: ['default' => ''])]
    private string $entryPath = '';
    /** Variant of a split test the contact saw: "a", "b" or "" without a test. */
    #[ORM\Column(length: 1, options: ['default' => ''])]
    private string $variant = '';
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $originKey = '';
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $nextStepAt = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $bookedAt = null;
    /** Follow-up series: e-mails sent so far and when the next one is due; null when none is due. */
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $seriesStep = 0;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $seriesNextAt = null;
    /** Seed and hash of the unsubscribe token (UnsubscribeToken); set when the series starts. */
    #[ORM\Column(length: 32, nullable: true)]
    private ?string $unsubscribeSeed = null;
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $unsubscribeHash = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $unsubscribedAt = null;
    #[ORM\Column(options: ['default' => false])]
    private bool $consentRenewed = false;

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
        $this->tokenHash = $tokenHash; $this->requestId = $requestId; $this->consentRenewed = $newsletter && $this->unsubscribedAt !== null;
        $this->requestedAt = $now; $this->expiresAt = $now->modify('+' . self::LINK_DAYS . ' days');
    }

    /** The first download confirms the address (double opt-in); later ones only count. A consent given again after unsubscribing counts from here. */
    public function redeem(DateTimeImmutable $now): void
    {
        $this->confirmedAt ??= $now; $this->lastDownloadAt = $now; $this->downloads++;
        if ($this->consentRenewed) { $this->unsubscribedAt = null; $this->consentRenewed = false; }
    }

    /** Keeps the first known origin (LeadOrigin) and funnel source (`key`); later requests of the same address do not overwrite them. */
    public function origin(array $origin): void
    {
        if ($this->source === '' && $this->campaign === '' && $this->entryPath === '') [$this->source, $this->campaign, $this->entryPath] = [$origin['source'], $origin['campaign'], $origin['entryPath']];
        $this->variant = $this->variant ?: $origin['variant']; $this->originKey = $this->originKey ?: ($origin['key'] ?? '');
    }
    /** Notes the first click on the next step; false when it was counted before. */
    public function takeNextStep(DateTimeImmutable $now): bool
    {
        $first = $this->nextStepAt === null; $this->nextStepAt ??= $now; return $first;
    }
    /** Notes that the contact booked an appointment; a series that stops on bookings ends. */
    public function booked(DateTimeImmutable $now, bool $endSeries): void
    {
        $this->bookedAt = $now; $this->seriesNextAt = $endSeries ? null : $this->seriesNextAt;
    }
    /** True when a series may start: newsletter consent, confirmed, not unsubscribed and never started before. */
    public function awaitsSeries(): bool
    {
        return $this->newsletter && $this->confirmedAt !== null && $this->unsubscribedAt === null && $this->seriesStep === 0 && $this->seriesNextAt === null && $this->unsubscribeSeed === null;
    }
    /** Starts the series: the first e-mail is due at the given moment; seed and hash belong to the unsubscribe link. */
    public function startSeries(DateTimeImmutable $due, string $seed, string $hash): void
    {
        $this->seriesNextAt = $due; $this->unsubscribeSeed = $seed; $this->unsubscribeHash = $hash;
    }
    /** Notes one sent e-mail of the series and when the next is due (null: the series is over). */
    public function seriesSent(?DateTimeImmutable $next): void { $this->seriesStep++; $this->seriesNextAt = $next; }
    /** Ends the series without sending; `$handedOver` (empty seed) also keeps a later click from starting it: the newsletter service sends instead. */
    public function endSeries(bool $handedOver = false): void { $this->seriesNextAt = null; if ($handedOver) $this->unsubscribeSeed ??= ''; }
    /** Withdraws the consent to further e-mails; false when it was withdrawn before. */
    public function unsubscribe(DateTimeImmutable $now): bool
    {
        $first = $this->unsubscribedAt === null; $this->seriesNextAt = null; $this->unsubscribedAt ??= $now; return $first;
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
    /** Returns the moment of the confirmation, or null. */
    public function confirmedAt(): ?DateTimeImmutable { return $this->confirmedAt === null ? null : Utc::of($this->confirmedAt); }
    /** Returns the variant of the split test, or ''. */
    public function variant(): string { return $this->variant; }
    /** Returns the id of the funnel source the contact came through, or ''. */
    public function originKey(): string { return $this->originKey; }
    /** Returns the number of series e-mails sent and the seed of the unsubscribe token. */
    public function series(): array { return ['step' => $this->seriesStep, 'seed' => $this->unsubscribeSeed]; }
    /** Returns the moment the link stops working. */
    public function expiresAt(): DateTimeImmutable { return Utc::of($this->expiresAt); }

    /** Management and export view; the token hash and request identity never leave the server. */
    public function view(): array
    {
        // Stored as UTC wall times; Doctrine reads them in PHP's default zone, so they are reinterpreted as UTC.
        $date = static fn (?DateTimeImmutable $value): ?string => $value === null ? null : Utc::of($value)->format(DATE_ATOM);
        return ['id' => $this->id, 'email' => $this->email, 'offerId' => $this->offer?->id(), 'offerTitle' => $this->offerTitle, 'locale' => $this->locale,
            'confirmed' => $this->confirmedAt !== null, 'newsletter' => $this->newsletter && $this->confirmedAt !== null && $this->unsubscribedAt === null, 'newsletterRequested' => $this->newsletter,
            'consentText' => $this->consentText, 'newsletterText' => $this->newsletterText, 'requestedAt' => $date($this->requestedAt),
            'confirmedAt' => $date($this->confirmedAt), 'lastDownloadAt' => $date($this->lastDownloadAt), 'downloads' => $this->downloads,
            'reach' => $this->reachState(), 'reachError' => $this->reachError, 'reachSyncedAt' => $date($this->reachSyncedAt),
            'source' => $this->source, 'campaign' => $this->campaign, 'entryPath' => $this->entryPath, 'variant' => $this->variant,
            'nextStepAt' => $date($this->nextStepAt), 'bookedAt' => $date($this->bookedAt), 'unsubscribedAt' => $date($this->unsubscribedAt),
            'series' => ['sent' => $this->seriesStep, 'nextAt' => $date($this->seriesNextAt)]];
    }

    /** synced, rejected, pending (confirmed newsletter contact not yet transferred) or null. */
    private function reachState(): ?string
    {
        if ($this->reachSyncedAt !== null) return 'synced';
        if ($this->reachError !== '') return 'rejected';
        return $this->newsletter && $this->confirmedAt !== null && $this->unsubscribedAt === null ? 'pending' : null;
    }
}
