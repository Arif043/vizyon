<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer, RequestInput};
use Vizyon\Feature\Funnel\Service\{FunnelPages, FunnelSources};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/**
 * Double opt-in: a request sends an e-mail link; the first download through that link confirms the address. Each step
 * is counted for the funnel, and the confirmation starts the offer's follow-up series for contacts who agreed to it.
 */
final class DownloadRequests
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private PublicDownloads $public, private DownloadAccess $access,
        private DownloadMails $mails, private MailOutbox $outbox, private DownloadRateLimiter $limiter, private FunnelCounter $counter,
        private SeriesPlan $series, private FunnelSources $sources, private FunnelPages $pages, private ?Closure $clock = null) {}

    /** Validates the form, limits abuse and sends the confirmation e-mail; a repeated requestId sends nothing new. */
    public function request(string $id, mixed $input, string $address): array
    {
        $offer = $this->public->offer($id);
        if ($offer->isSale()) throw new ApiException(404, 'download_not_found', 'Dieses Angebot gibt es nur zu kaufen.');
        if (!$offer->requiresEmail()) throw new ApiException(422, 'download_free', 'Diese Datei kann direkt heruntergeladen werden.');
        $values = RequestInput::read($input, $offer->consent()['newsletterText'] !== '', $offer->newsletterExchange(), $offer->newsletterOnly() && !$offer->isApplication());
        $welcome = $this->pages->welcome($offer);
        $sent = ['sent' => true, ...($welcome === null ? [] : ['welcome' => $welcome])];
        $next = $this->pages->stepPath($offer, 'welcome');
        if ($next !== '') $sent['redirect'] = $next;
        if ($values['bot']) return $sent;
        if (!$this->access->mailReady()) throw new ApiException(503, 'download_mail_unavailable', 'Der Versand per E-Mail ist gerade nicht möglich. Bitte später erneut versuchen.');
        $this->limiter->address($address);
        if ($values['requestId'] !== null && $this->leads()->findOneBy(['requestId' => $values['requestId']]) !== null) return $sent;
        $this->limiter->recipient($values['email']);
        [$mail, $new, $lead] = $this->manager->wrapInTransaction(fn () => $this->record($offer, $values));
        if ($new) $this->counter->count($offer->id(), $lead->hook(), 'requests', null, $lead->originKey());
        $this->outbox->deliverNow($mail);
        return $sent;
    }

    /** Shows what a link leads to without confirming anything. */
    public function view(string $token): array
    {
        $lead = $this->lead($token); $offer = $lead->offer();
        return ['title' => $offer->title(), 'newsletterOnly' => $offer->newsletterOnly(), 'file' => $offer->publicView()['file'], 'expiresAt' => $lead->expiresAt()->format(DATE_ATOM), 'nextStep' => $this->pages->thanks($offer), 'application' => $offer->isApplication()];
    }

    /** Confirms the address on the first use and returns the file, or null for a sign-up without one. */
    public function redeem(string $token): ?array
    {
        $lead = $this->lead($token); $offer = $lead->offer(); $first = $lead->confirmedAt() === null;
        $lead->redeem($this->now()); if ($first || !$offer->newsletterOnly()) $offer->countDownload();
        $this->series->start($lead, $offer, $this->now()); $this->manager->flush();
        if ($first) $this->counter->count($offer->id(), $lead->hook(), 'confirmations', null, $lead->originKey());
        return $offer->newsletterOnly() ? null : $this->public->file($offer->file());
    }
    /** Counts the first click on the offer's next step (thank-you page) for the funnel. */
    public function nextStep(string $token): array
    {
        $lead = $this->lead($token); $offer = $lead->offer();
        if ($this->pages->thanks($offer) === null || !$lead->takeNextStep($this->now())) return ['counted' => false];
        $this->manager->flush(); $this->counter->count($offer->id(), $lead->hook(), 'nextSteps', null, $lead->originKey());
        return ['counted' => true];
    }

    /** Returns the queued e-mail, whether the contact is new and the contact with its hook and funnel source. */
    private function record(DownloadOffer $offer, array $values): array
    {
        $known = $this->leads()->findOneBy(['offer' => $offer, 'email' => $values['email']]);
        $lead = $known ?? new DownloadLead($offer, $values['email']);
        $lead->origin([...$values['origin'], 'hook' => $offer->hookId($values['origin']['hook']), 'key' => $this->sources->match($offer->id(), $values['origin'])]);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $lead->request($offer->consent(), $values['newsletter'], hash('sha256', $token), $values['requestId'], $this->now());
        $this->manager->persist($lead);
        $mail = $this->outbox->queue($this->mails->confirmation($lead, $offer->title(), $token, $offer->isApplication() ? 'application.confirm' : ($offer->newsletterOnly() ? 'newsletter.confirm' : 'download.confirm'), $this->pages->stepPath($offer, 'thanks')));
        $this->manager->flush();
        return [$mail, $known === null, $lead];
    }

    private function lead(string $token): DownloadLead
    {
        $lead = preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token) ? $this->leads()->findOneBy(['tokenHash' => hash('sha256', $token)]) : null;
        if ($lead === null || !$lead->usable($this->now())) {
            throw new ApiException(404, 'download_link_invalid', 'Dieser Link ist abgelaufen oder ungültig. Bitte auf der Website erneut anfordern.');
        }
        return $lead;
    }

    private function leads(): \Doctrine\ORM\EntityRepository { return $this->manager->getRepository(DownloadLead::class); }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
