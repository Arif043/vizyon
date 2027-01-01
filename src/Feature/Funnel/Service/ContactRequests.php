<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Contact, Funnel, RequestInput};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/**
 * Double opt-in: a request sends an e-mail link; the first download through that link confirms the address. Each step
 * is counted for the funnel, and the confirmation starts the funnel's follow-up series for contacts who agreed to it.
 */
final class ContactRequests
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private PublicFunnels $public, private FunnelAccess $access,
        private ConfirmationMails $mails, private MailOutbox $outbox, private VisitorLimiter $limiter, private FunnelCounter $counter,
        private SeriesPlan $series, private FunnelSources $sources, private FunnelPages $pages, private ?Closure $clock = null) {}

    /** Validates the form, limits abuse and sends the confirmation e-mail; a repeated requestId sends nothing new. */
    public function request(string $id, mixed $input, string $address): array
    {
        $funnel = $this->public->funnel($id);
        if ($funnel->isSale()) throw new ApiException(404, 'funnel_not_found', 'Dieses Angebot gibt es nur zu kaufen.');
        if (!$funnel->requiresEmail()) throw new ApiException(422, 'funnel_without_email', 'Diese Datei kann direkt heruntergeladen werden.');
        $values = RequestInput::read($input, $funnel->consent()['newsletterText'] !== '', $funnel->newsletterExchange(), $funnel->newsletterOnly() && !$funnel->isApplication());
        $welcome = $this->pages->welcome($funnel);
        $sent = ['sent' => true, ...($welcome === null ? [] : ['welcome' => $welcome])];
        $next = $this->pages->stepPath($funnel, 'welcome');
        if ($next !== '') $sent['redirect'] = $next;
        if ($values['bot']) return $sent;
        if (!$this->access->mailReady()) throw new ApiException(503, 'funnel_mail_unavailable', 'Der Versand per E-Mail ist gerade nicht möglich. Bitte später erneut versuchen.');
        $this->limiter->address($address);
        if ($values['requestId'] !== null && $this->contacts()->findOneBy(['requestId' => $values['requestId']]) !== null) return $sent;
        $this->limiter->recipient($values['email']);
        [$mail, $new, $contact] = $this->manager->wrapInTransaction(fn () => $this->record($funnel, $values));
        if ($new) $this->counter->count($funnel->id(), $contact->hook(), 'requests', null, $contact->originKey());
        $this->outbox->deliverNow($mail);
        return $sent;
    }

    /** Shows what a link contacts to without confirming anything. */
    public function view(string $token): array
    {
        $contact = $this->contact($token); $funnel = $contact->funnel();
        return ['title' => $funnel->title(), 'newsletterOnly' => $funnel->newsletterOnly(), 'file' => $funnel->publicView()['file'], 'expiresAt' => $contact->expiresAt()->format(DATE_ATOM), 'nextStep' => $this->pages->thanks($funnel), 'application' => $funnel->isApplication()];
    }

    /** Confirms the address on the first use and returns the file, or null for a sign-up without one. */
    public function redeem(string $token): ?array
    {
        $contact = $this->contact($token); $funnel = $contact->funnel(); $first = $contact->confirmedAt() === null;
        $contact->redeem($this->now()); if ($first || !$funnel->newsletterOnly()) $funnel->countDownload();
        $this->series->start($contact, $funnel, $this->now()); $this->manager->flush();
        if ($first) $this->counter->count($funnel->id(), $contact->hook(), 'confirmations', null, $contact->originKey());
        return $funnel->newsletterOnly() ? null : $this->public->file($funnel->file());
    }
    /** Counts the first click on the funnel's next step (thank-you page) for the funnel. */
    public function nextStep(string $token): array
    {
        $contact = $this->contact($token); $funnel = $contact->funnel();
        if ($this->pages->thanks($funnel) === null || !$contact->takeNextStep($this->now())) return ['counted' => false];
        $this->manager->flush(); $this->counter->count($funnel->id(), $contact->hook(), 'nextSteps', null, $contact->originKey());
        return ['counted' => true];
    }

    /** Returns the queued e-mail, whether the contact is new and the contact with its hook and funnel source. */
    private function record(Funnel $funnel, array $values): array
    {
        $known = $this->contacts()->findOneBy(['funnel' => $funnel, 'email' => $values['email']]);
        $contact = $known ?? new Contact($funnel, $values['email']);
        $contact->origin([...$values['origin'], 'hook' => $funnel->hookId($values['origin']['hook']), 'key' => $this->sources->match($funnel->id(), $values['origin'])]);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $contact->request($funnel->consent(), $values['newsletter'], hash('sha256', $token), $values['requestId'], $this->now());
        $this->manager->persist($contact);
        $mail = $this->outbox->queue($this->mails->confirmation($contact, $funnel->title(), $token, $funnel->isApplication() ? 'application.confirm' : ($funnel->newsletterOnly() ? 'newsletter.confirm' : 'funnel.confirm'), $this->pages->stepPath($funnel, 'thanks')));
        $this->manager->flush();
        return [$mail, $known === null, $contact];
    }

    private function contact(string $token): Contact
    {
        $contact = preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token) ? $this->contacts()->findOneBy(['tokenHash' => hash('sha256', $token)]) : null;
        if ($contact === null || !$contact->usable($this->now())) {
            throw new ApiException(404, 'funnel_link_invalid', 'Dieser Link ist abgelaufen oder ungültig. Bitte auf der Website erneut anfordern.');
        }
        return $contact;
    }

    private function contacts(): \Doctrine\ORM\EntityRepository { return $this->manager->getRepository(Contact::class); }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
