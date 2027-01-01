<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use DateTimeImmutable;
use Vizyon\Feature\Appointment\Service\CancelKey;
use Vizyon\Feature\Funnel\Model\{Contact, Funnel, UnsubscribeToken};

/** Decides when the e-mails of a follow-up series are due and builds the unsubscribe token of a contact. */
final class SeriesPlan
{
    /** Receives the installation's private key, shared with the appointment cancel links. */
    public function __construct(private CancelKey $key) {}

    /** Starts the funnel's series now for a confirmed contact with consent to further e-mails; true when it started. When the newsletter service sends, the contact is marked as left to it. */
    public function start(Contact $contact, Funnel $funnel, DateTimeImmutable $now): bool
    {
        if ($funnel->newsletterFollowUp() && $contact->awaitsSeries()) $contact->endSeries(true);
        $series = $funnel->series();
        if ($series === null || !$contact->awaitsSeries()) return false;
        [, $hash, $seed] = UnsubscribeToken::create($this->key->read());
        $contact->startSeries($now->modify('+' . $series['mails'][0]['day'] . ' days'), $seed, $hash);
        return true;
    }

    /**
     * The moment e-mail number `$index` is due once the one before it went out at `$now`: the days between the two.
     * So a late start or a paused cron never sends several e-mails at once. Null after the last e-mail.
     */
    public function next(array $series, int $index, DateTimeImmutable $now): ?DateTimeImmutable
    {
        $mail = $series['mails'][$index] ?? null; $before = $series['mails'][$index - 1]['day'] ?? 0;
        return $mail === null ? null : $now->modify('+' . max(1, $mail['day'] - $before) . ' days');
    }

    /** Rebuilds the unsubscribe token of a contact; null before a series started. */
    public function token(Contact $contact): ?string
    {
        $seed = $contact->series()['seed'];
        return $seed === null ? null : UnsubscribeToken::derive($this->key->read(), $seed);
    }
}
