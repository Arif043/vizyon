<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Service\PublicAppointments;
use Vizyon\Feature\Application\Model\{Application, ApplicationInput};
use Vizyon\Feature\Funnel\Model\{Contact, Funnel};
use Vizyon\Feature\Funnel\Service\{FunnelCounter, FunnelPages, FunnelSources, PublicFunnels, VisitorLimiter};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\Http\ApiException;

/**
 * The application form of visitors: what it asks and what happens with it. An application is an inquiry of its own,
 * so it needs no newsletter consent and no confirmed address; it ends the follow-up e-mails of that contact.
 */
final class Applications
{
    /** Receives persistence, the published funnels, abuse limits, counters, sources, pages, e-mails and appointments. */
    public function __construct(private EntityManagerInterface $manager, private PublicFunnels $public, private VisitorLimiter $limiter,
        private FunnelCounter $counter, private FunnelSources $sources, private FunnelPages $pages, private ApplicationMails $mails,
        private MailOutbox $outbox, private PublicAppointments $appointments) {}

    /** What the form shows: title, privacy notice and questions without their rules. */
    public function form(string $id): array
    {
        $funnel = $this->funnel($id);
        $questions = array_map(static fn (array $question): array => array_intersect_key($question, array_flip(['id', 'label', 'kind', 'required', 'options'])), $funnel->application()['questions']);
        return ['id' => $funnel->id(), 'title' => $funnel->title(), 'consentText' => $funnel->consent()['consentText'], 'questions' => $questions];
    }

    /** Stores an application, tells the operator and returns what comes next for the applicant. */
    public function submit(string $id, mixed $input, string $address): array
    {
        $funnel = $this->funnel($id);
        $values = ApplicationInput::read($input, $funnel->application()['questions']);
        if ($values['bot']) return $this->outcome($funnel, true);
        $this->limiter->address($address);
        $repeated = $values['requestId'] === null ? null : $this->manager->getRepository(Application::class)->findOneBy(['requestId' => $values['requestId'], 'funnelId' => $id]);
        if ($repeated !== null) return $this->outcome($funnel, $repeated->view()['fit']);
        $this->limiter->recipient($values['email']);
        $application = $this->record($funnel, $values);
        $hook = $application->hook(); $origin = $application->originKey();
        $this->counter->count($id, $hook, 'applications', null, $origin);
        if ($values['fit']) $this->counter->count($id, $hook, 'qualified', null, $origin);
        return $this->outcome($funnel, $values['fit']);
    }

    private function record(Funnel $funnel, array $values): Application
    {
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $application = new Application(['funnelId' => $funnel->id(), 'funnelTitle' => $funnel->title(), 'locale' => $funnel->locale(),
            'consentText' => $funnel->consent()['consentText'], 'originKey' => $this->sources->match($funnel->id(), $values['origin']),
            'hook' => $funnel->hookId($values['origin']['hook']), ...array_intersect_key($values, array_flip(['email', 'name', 'phone', 'answers', 'fit', 'requestId']))], $now);
        $mail = $this->manager->wrapInTransaction(function () use ($funnel, $application, $now) {
            $this->manager->persist($application);
            $this->manager->getRepository(Contact::class)->findOneBy(['funnel' => $funnel, 'email' => $application->email()])?->applied($now);
            $message = $this->mails->notification($application);
            $queued = $message === null ? null : $this->outbox->queue($message);
            $this->manager->flush();
            return $queued;
        });
        if ($mail !== null) $this->outbox->deliverNow($mail);
        return $application;
    }

    /** The preparation for those who may book, or the friendly refusal. */
    private function outcome(Funnel $funnel, bool $fit): array
    {
        $settings = $funnel->application();
        if (!$fit && !$settings['unfitBooks']) return ['outcome' => 'rejected', 'heading' => $settings['rejectHeading'], 'text' => $settings['rejectText']];
        $redirect = $this->pages->stepPath($funnel, 'prepare');
        return ['outcome' => 'prepare', 'heading' => $settings['prepareHeading'], 'text' => $settings['prepareText'], 'booking' => $this->appointments->enabled(),
            'service' => $settings['service'], ...($redirect === '' ? [] : ['redirect' => $redirect])];
    }

    private function funnel(string $id): Funnel
    {
        $funnel = $this->public->funnel($id);
        if (!$funnel->isApplication()) throw new ApiException(404, 'application_not_found', 'Diese Bewerbung gibt es nicht.');
        return $funnel;
    }
}
