<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Contact, UnsubscribeToken};
use Vizyon\Shared\Http\ApiException;

/** The unsubscribe link of follow-up e-mails: shows what it belongs to and ends the contact's e-mails on confirmation. */
final class Unsubscribes
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private FunnelCounter $counter, private ?Closure $clock = null) {}

    /** Shows the funnel and a shortened address without changing anything, so link scanners unsubscribe nobody. */
    public function view(string $token): array
    {
        $contact = $this->contact($token); [$name, $domain] = explode('@', $contact->email(), 2);
        return ['title' => $contact->funnelTitle(), 'email' => mb_substr($name, 0, 1) . '***@' . $domain, 'unsubscribed' => $contact->view()['unsubscribedAt'] !== null];
    }

    /** Ends the series and withdraws the consent to further e-mails; repeating it changes nothing. */
    public function confirm(string $token): array
    {
        $contact = $this->contact($token);
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        // A contact that was moved between funnels gave one consent, so the link of any of them withdraws all.
        $all = $this->manager->getRepository(Contact::class)->findBy(['email' => $contact->email()]);
        foreach (array_filter($all, static fn (Contact $other) => $other->moved()) === [] ? [$contact] : $all as $contact) {
            if (!$contact->unsubscribe($now) || $contact->funnel() === null) continue;
            $this->manager->flush(); $this->counter->count($contact->funnel()->id(), $contact->hook(), 'unsubscribes', null, $contact->originKey());
        }
        $this->manager->flush();
        return ['unsubscribed' => true];
    }

    private function contact(string $token): Contact
    {
        $hash = UnsubscribeToken::hash($token);
        $contact = $hash === null ? null : $this->manager->getRepository(Contact::class)->findOneBy(['unsubscribeHash' => $hash]);
        if ($contact === null) throw new ApiException(404, 'unsubscribe_link_invalid', 'Dieser Link ist ungültig. Vielleicht wurde dein Kontakt schon gelöscht; dann bekommst du keine E-Mails mehr.');
        return $contact;
    }
}
