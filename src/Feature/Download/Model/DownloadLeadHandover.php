<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** What happens to a contact after its series: it moves to another funnel or gets a tag for ongoing e-mails. */
trait DownloadLeadHandover
{
    /** Offer id of the funnel this contact was moved from without a form; '' for an own request. */
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $handedFrom = '';
    /** Tag for ongoing e-mails in the newsletter service, transferred after the series; '' without one. */
    #[ORM\Column(length: 50, options: ['default' => ''])]
    private string $afterTag = '';

    /**
     * The contact of `$source` as a contact of `$offer`: same address, same consent and confirmation, no new
     * e-mail link. Its origin is the funnel it came from.
     */
    public static function movedTo(DownloadOffer $offer, self $source, DateTimeImmutable $now): self
    {
        $lead = new self($offer, $source->email);
        $lead->consentText = $source->consentText; $lead->newsletterText = $source->newsletterText; $lead->newsletter = true;
        $lead->tokenHash = bin2hex(random_bytes(32)); $lead->requestedAt = $now; $lead->expiresAt = $now; $lead->confirmedAt = $now;
        $lead->handedFrom = $source->offer?->id() ?? ''; $lead->originKey = $lead->handedFrom;
        return $lead;
    }

    /** Puts the contact in line for the newsletter service again, this time with a tag. */
    public function tagForOngoing(string $tag): void { $this->afterTag = $tag; $this->reachSyncedAt = null; $this->reachError = ''; }
    /** Returns the tag for ongoing e-mails, or ''. */
    public function afterTag(): string { return $this->afterTag; }
    /** True when the contact was moved here from another funnel. */
    public function moved(): bool { return $this->handedFrom !== ''; }
}
