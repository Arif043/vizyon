<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Contact, Funnel};
use Vizyon\Feature\Funnel\Service\{ConfirmationMails, FunnelAccess, FunnelCounter};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Feature\Sale\Model\Order;

/**
 * Makes a buyer a contact of the funnel. Advertising e-mails need the ticked newsletter box and the confirmed address
 * (double opt-in), exactly as for every other funnel; without the box the contact gets order e-mails only.
 */
final class Buyers
{
    /** Receives persistence, mail readiness, the confirmation e-mail, the queue and counters. */
    public function __construct(private EntityManagerInterface $manager, private FunnelAccess $access, private ConfirmationMails $mails,
        private MailOutbox $outbox, private FunnelCounter $counter) {}

    public function bought(Order $order, DateTimeImmutable $now): void
    {
        $funnel = $this->manager->find(Funnel::class, $order->funnelId());
        if ($funnel === null) return;
        $known = $this->manager->getRepository(Contact::class)->findOneBy(['funnel' => $funnel, 'email' => $order->email()]);
        $contact = $known ?? new Contact($funnel, $order->email());
        $contact->origin(['source' => '', 'campaign' => '', 'entryPath' => '', 'hook' => $order->hook(), 'key' => $order->originKey()]);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $newsletter = ($order->consent()['newsletter'] ?? false) === true;
        if ($known === null || ($newsletter && $contact->confirmedAt() === null)) {
            $contact->request(['consentText' => $order->consent()['privacyText'], 'newsletterText' => $order->consent()['newsletterText']], $newsletter, hash('sha256', $token), null, $now);
        }
        $contact->purchased($now);
        $this->manager->persist($contact);
        $mail = $newsletter && $contact->confirmedAt() === null && $this->access->mailReady()
            ? $this->outbox->queue($this->mails->confirmation($contact, $funnel->title(), $token, 'newsletter.confirm', '')) : null;
        $this->manager->flush();
        if ($known === null) $this->counter->count($funnel->id(), $contact->hook(), 'requests', null, $contact->originKey());
        if ($mail !== null) $this->outbox->deliverNow($mail);
    }
}
