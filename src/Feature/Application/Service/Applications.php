<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Service\PublicAppointments;
use Vizyon\Feature\Application\Model\{Application, ApplicationInput};
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer};
use Vizyon\Feature\Download\Service\{DownloadRateLimiter, FunnelCounter, PublicDownloads};
use Vizyon\Feature\Funnel\Service\{FunnelPages, FunnelSources};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/**
 * The application form of visitors: what it asks and what happens with it. An application is an inquiry of its own,
 * so it needs no newsletter consent and no confirmed address; it ends the follow-up e-mails of that contact.
 */
final class Applications
{
    /** Receives persistence, the published offers, abuse limits, counters, sources, pages, e-mails and appointments. */
    public function __construct(private EntityManagerInterface $manager, private PublicDownloads $public, private DownloadRateLimiter $limiter,
        private FunnelCounter $counter, private FunnelSources $sources, private FunnelPages $pages, private ApplicationMails $mails,
        private MailOutbox $outbox, private PublicAppointments $appointments) {}

    /** What the form shows: title, privacy notice and questions without their rules. */
    public function form(string $id): array
    {
        $offer = $this->offer($id);
        $questions = array_map(static fn (array $question): array => array_intersect_key($question, array_flip(['id', 'label', 'kind', 'required', 'options'])), $offer->application()['questions']);
        return ['id' => $offer->id(), 'title' => $offer->title(), 'consentText' => $offer->consent()['consentText'], 'questions' => $questions];
    }

    /** Stores an application, tells the operator and returns what comes next for the applicant. */
    public function submit(string $id, mixed $input, string $address): array
    {
        $offer = $this->offer($id);
        $values = ApplicationInput::read($input, $offer->application()['questions']);
        if ($values['bot']) return $this->outcome($offer, true);
        $this->limiter->address($address);
        $repeated = $values['requestId'] === null ? null : $this->manager->getRepository(Application::class)->findOneBy(['requestId' => $values['requestId'], 'offerId' => $id]);
        if ($repeated !== null) return $this->outcome($offer, $repeated->view()['fit']);
        $this->limiter->recipient($values['email']);
        $application = $this->record($offer, $values);
        $hook = $application->hook(); $origin = $application->originKey();
        $this->counter->count($id, $hook, 'applications', null, $origin);
        if ($values['fit']) $this->counter->count($id, $hook, 'qualified', null, $origin);
        return $this->outcome($offer, $values['fit']);
    }

    private function record(DownloadOffer $offer, array $values): Application
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $application = new Application(['offerId' => $offer->id(), 'offerTitle' => $offer->title(), 'locale' => $offer->locale(),
            'consentText' => $offer->consent()['consentText'], 'originKey' => $this->sources->match($offer->id(), $values['origin']),
            'hook' => $offer->hookId($values['origin']['hook']), ...array_intersect_key($values, array_flip(['email', 'name', 'phone', 'answers', 'fit', 'requestId']))], $now);
        $mail = $this->manager->wrapInTransaction(function () use ($offer, $application, $now) {
            $this->manager->persist($application);
            $this->manager->getRepository(DownloadLead::class)->findOneBy(['offer' => $offer, 'email' => $application->email()])?->applied($now);
            $message = $this->mails->notification($application);
            $queued = $message === null ? null : $this->outbox->queue($message);
            $this->manager->flush();
            return $queued;
        });
        if ($mail !== null) $this->outbox->deliverNow($mail);
        return $application;
    }

    /** The preparation for those who may book, or the friendly refusal. */
    private function outcome(DownloadOffer $offer, bool $fit): array
    {
        $settings = $offer->application();
        if (!$fit && !$settings['unfitBooks']) return ['outcome' => 'rejected', 'heading' => $settings['rejectHeading'], 'text' => $settings['rejectText']];
        $redirect = $this->pages->stepPath($offer, 'prepare');
        return ['outcome' => 'prepare', 'heading' => $settings['prepareHeading'], 'text' => $settings['prepareText'], 'booking' => $this->appointments->enabled(),
            'service' => $settings['service'], ...($redirect === '' ? [] : ['redirect' => $redirect])];
    }

    private function offer(string $id): DownloadOffer
    {
        $offer = $this->public->offer($id);
        if (!$offer->isApplication()) throw new ApiException(404, 'application_not_found', 'Diese Bewerbung gibt es nicht.');
        return $offer;
    }
}
