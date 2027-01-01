<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadLead, UnsubscribeToken};
use Vizyon\Shared\Http\ApiException;

/** The unsubscribe link of follow-up e-mails: shows what it belongs to and ends the contact's e-mails on confirmation. */
final class Unsubscribes
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private FunnelCounter $counter, private ?Closure $clock = null) {}

    /** Shows the offer and a shortened address without changing anything, so link scanners unsubscribe nobody. */
    public function view(string $token): array
    {
        $lead = $this->lead($token); [$name, $domain] = explode('@', $lead->email(), 2);
        return ['title' => $lead->offerTitle(), 'email' => mb_substr($name, 0, 1) . '***@' . $domain, 'unsubscribed' => $lead->view()['unsubscribedAt'] !== null];
    }

    /** Ends the series and withdraws the consent to further e-mails; repeating it changes nothing. */
    public function confirm(string $token): array
    {
        $lead = $this->lead($token);
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        // A contact that was moved between funnels gave one consent, so the link of any of them withdraws all.
        $all = $this->manager->getRepository(DownloadLead::class)->findBy(['email' => $lead->email()]);
        foreach (array_filter($all, static fn (DownloadLead $other) => $other->moved()) === [] ? [$lead] : $all as $contact) {
            if (!$contact->unsubscribe($now) || $contact->offer() === null) continue;
            $this->manager->flush(); $this->counter->count($contact->offer()->id(), $contact->hook(), 'unsubscribes', null, $contact->originKey());
        }
        $this->manager->flush();
        return ['unsubscribed' => true];
    }

    private function lead(string $token): DownloadLead
    {
        $hash = UnsubscribeToken::hash($token);
        $lead = $hash === null ? null : $this->manager->getRepository(DownloadLead::class)->findOneBy(['unsubscribeHash' => $hash]);
        if ($lead === null) throw new ApiException(404, 'unsubscribe_link_invalid', 'Dieser Link ist ungültig. Vielleicht wurde dein Kontakt schon gelöscht; dann bekommst du keine E-Mails mehr.');
        return $lead;
    }
}
