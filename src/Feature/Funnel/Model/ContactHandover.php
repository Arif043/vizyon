<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** What happens to a contact after its series: it moves to another funnel or gets a tag for ongoing e-mails. */
trait ContactHandover
{
    /** Id of the funnel this contact was moved from without a form; '' for an own request. */
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $handedFrom = '';
    /** Tag for ongoing e-mails in the newsletter service, transferred after the series; '' without one. */
    #[ORM\Column(length: 50, options: ['default' => ''])]
    private string $afterTag = '';

    /**
     * The contact of `$source` as a contact of `$funnel`: same address, same consent and confirmation, no new
     * e-mail link. Its origin is the funnel it came from.
     */
    public static function movedTo(Funnel $funnel, self $source, DateTimeImmutable $now): self
    {
        $contact = new self($funnel, $source->email);
        $contact->consentText = $source->consentText; $contact->newsletterText = $source->newsletterText; $contact->newsletter = true;
        $contact->tokenHash = bin2hex(random_bytes(32)); $contact->requestedAt = $now; $contact->expiresAt = $now; $contact->confirmedAt = $now;
        $contact->handedFrom = $source->funnel?->id() ?? ''; $contact->originKey = $contact->handedFrom;
        return $contact;
    }

    /** Puts the contact in line for the newsletter service again, this time with a tag. */
    public function tagForOngoing(string $tag): void { $this->afterTag = $tag; $this->reachSyncedAt = null; $this->reachError = ''; }
    /** Returns the tag for ongoing e-mails, or ''. */
    public function afterTag(): string { return $this->afterTag; }
    /** True when the contact was moved here from another funnel. */
    public function moved(): bool { return $this->handedFrom !== ''; }
}
