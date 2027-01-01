<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer};
use Vizyon\Feature\Download\Service\{DownloadAccess, DownloadMails, FunnelCounter};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Feature\Sale\Model\Order;

/**
 * Makes a buyer a contact of the funnel. Advertising e-mails need the ticked newsletter box and the confirmed address
 * (double opt-in), exactly as for every other funnel; without the box the contact gets order e-mails only.
 */
final class Buyers
{
    /** Receives persistence, mail readiness, the confirmation e-mail, the queue and counters. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private DownloadMails $mails,
        private MailOutbox $outbox, private FunnelCounter $counter) {}

    public function bought(Order $order, DateTimeImmutable $now): void
    {
        $offer = $this->manager->find(DownloadOffer::class, $order->offerId());
        if ($offer === null) return;
        $known = $this->manager->getRepository(DownloadLead::class)->findOneBy(['offer' => $offer, 'email' => $order->email()]);
        $lead = $known ?? new DownloadLead($offer, $order->email());
        $lead->origin(['source' => '', 'campaign' => '', 'entryPath' => '', 'hook' => $order->hook(), 'key' => $order->originKey()]);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $newsletter = ($order->consent()['newsletter'] ?? false) === true;
        if ($known === null || ($newsletter && $lead->confirmedAt() === null)) {
            $lead->request(['consentText' => $order->consent()['privacyText'], 'newsletterText' => $order->consent()['newsletterText']], $newsletter, hash('sha256', $token), null, $now);
        }
        $lead->purchased($now);
        $this->manager->persist($lead);
        $mail = $newsletter && $lead->confirmedAt() === null && $this->access->mailReady()
            ? $this->outbox->queue($this->mails->confirmation($lead, $offer->title(), $token, 'newsletter.confirm', '')) : null;
        $this->manager->flush();
        if ($known === null) $this->counter->count($offer->id(), $lead->hook(), 'requests', null, $lead->originKey());
        if ($mail !== null) $this->outbox->deliverNow($mail);
    }
}
