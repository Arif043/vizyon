<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Mail\Model\{DeliveryEvent, MailSuppression};

/** The list of reported addresses: records delivery events, tells the features and answers whether an address may still get e-mail. */
final class Suppressions
{
    /**
     * @param iterable<DeliveryListener> $listeners
     * @param Closure(): DateTimeImmutable|null $clock
     */
    public function __construct(private EntityManagerInterface $manager, private iterable $listeners = [], private ?Closure $clock = null) {}

    /** Records the events and lets every listener react, in one flush; returns how many were recorded. */
    public function record(DeliveryEvent ...$events): int
    {
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $entries = [];
        foreach ($events as $event) {
            $hash = MailSuppression::hash($event->email);
            $entries[$hash] ??= $this->manager->find(MailSuppression::class, $hash);
            if ($entries[$hash] === null) $this->manager->persist($entries[$hash] = new MailSuppression($event, $now));
            else $entries[$hash]->report($event, $now);
            foreach ($this->listeners as $listener) $listener->delivery($event, $now);
        }
        $this->manager->flush();
        return count($events);
    }

    /** Takes an entry off the list; false when there is none. */
    public function remove(string $hash): bool
    {
        $entry = $this->manager->find(MailSuppression::class, $hash);
        if ($entry === null) return false;
        $this->manager->remove($entry); $this->manager->flush();
        return true;
    }

    /** True when the address bounced for good, so no e-mail may be sent to it any more. */
    public function blocked(string $email): bool
    {
        return $this->manager->find(MailSuppression::class, MailSuppression::hash($email))?->blocks() === true;
    }
}
