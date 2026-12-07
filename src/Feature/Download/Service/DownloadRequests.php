<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer, RequestInput};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/** Double opt-in: a request sends an e-mail link; the first download through that link confirms the address. */
final class DownloadRequests
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private PublicDownloads $public, private DownloadAccess $access,
        private DownloadMails $mails, private MailOutbox $outbox, private DownloadRateLimiter $limiter, private ?Closure $clock = null) {}

    /** Validates the form, limits abuse and sends the confirmation e-mail; a repeated requestId sends nothing new. */
    public function request(string $id, mixed $input, string $address): array
    {
        $offer = $this->public->offer($id);
        if (!$offer->requiresEmail()) throw new ApiException(422, 'download_free', 'Diese Datei kann direkt heruntergeladen werden.');
        $values = RequestInput::read($input, $offer->consent()['newsletterText'] !== '', $offer->newsletterExchange());
        if ($values['bot']) return ['sent' => true];
        if (!$this->access->mailReady()) throw new ApiException(503, 'download_mail_unavailable', 'Der Versand per E-Mail ist gerade nicht möglich. Bitte später erneut versuchen.');
        $this->limiter->address($address);
        if ($values['requestId'] !== null && $this->leads()->findOneBy(['requestId' => $values['requestId']]) !== null) return ['sent' => true];
        $this->limiter->recipient($values['email']);
        $mail = $this->manager->wrapInTransaction(fn () => $this->record($offer, $values));
        $this->outbox->deliverNow($mail);
        return ['sent' => true];
    }

    /** Shows what a link leads to without confirming anything. */
    public function view(string $token): array
    {
        $lead = $this->lead($token); $offer = $lead->offer();
        return ['title' => $offer->title(), 'file' => $offer->publicView()['file'], 'expiresAt' => $lead->expiresAt()->format(DATE_ATOM)];
    }

    /** Confirms the address on the first use and returns the file. */
    public function redeem(string $token): array
    {
        $lead = $this->lead($token); $offer = $lead->offer();
        $lead->redeem($this->now()); $offer->countDownload(); $this->manager->flush();
        return $this->public->file($offer->file());
    }

    private function record(DownloadOffer $offer, array $values): mixed
    {
        $lead = $this->leads()->findOneBy(['offer' => $offer, 'email' => $values['email']]) ?? new DownloadLead($offer, $values['email']);
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $lead->request($offer->consent(), $values['newsletter'], hash('sha256', $token), $values['requestId'], $this->now());
        $this->manager->persist($lead);
        $mail = $this->outbox->queue($this->mails->confirmation($lead, $offer->title(), $token));
        $this->manager->flush();
        return $mail;
    }

    private function lead(string $token): DownloadLead
    {
        $lead = preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token) ? $this->leads()->findOneBy(['tokenHash' => hash('sha256', $token)]) : null;
        if ($lead === null || !$lead->usable($this->now())) {
            throw new ApiException(404, 'download_link_invalid', 'Dieser Link ist abgelaufen oder ungültig. Bitte die Datei auf der Website erneut anfordern.');
        }
        return $lead;
    }

    private function leads(): \Doctrine\ORM\EntityRepository { return $this->manager->getRepository(DownloadLead::class); }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
