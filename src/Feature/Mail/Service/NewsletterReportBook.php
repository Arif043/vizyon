<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use DateTimeInterface;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Mail\Model\NewsletterSnapshot;

/** Reads the fetched numbers of the newsletter service from the database; it never calls the service. */
final class NewsletterReportBook
{
    /** Receives the entity manager and the service, only to tell whether it is set up. */
    public function __construct(private EntityManagerInterface $manager, private NewsletterReports $reports) {}

    /** @return array{configured: bool, fetchedAt: ?string, automations: list<array>, mails: list<array>, tags: list<string>} */
    public function view(): array
    {
        $fetched = $this->manager->find(NewsletterSnapshot::class, ['kind' => NewsletterSnapshot::FETCH, 'externalId' => 'last']);
        return ['configured' => $this->reports->configured(), 'fetchedAt' => $fetched?->fetchedAt()->format(DateTimeInterface::ATOM),
            'automations' => $this->automations(), 'mails' => $this->mails(), 'tags' => array_column($this->rows(NewsletterSnapshot::TAG), 'name')];
    }

    /** Returns the automations of the last fetch. @return list<array> */
    public function automations(): array { return $this->rows(NewsletterSnapshot::AUTOMATION); }

    /** Returns the automation e-mails of the last fetch, the newest first; `subject` is their name. @return list<array> */
    public function mails(): array
    {
        $mails = array_map(static fn (array $row) => ['subject' => $row['name'], ...$row], $this->rows(NewsletterSnapshot::MAIL));
        usort($mails, static fn (array $a, array $b) => [$b['sentAt'], $a['id']] <=> [$a['sentAt'], $b['id']]);
        return $mails;
    }

    private function rows(string $kind): array
    {
        $rows = $this->manager->getRepository(NewsletterSnapshot::class)->findBy(['kind' => $kind], ['name' => 'ASC', 'externalId' => 'ASC']);
        return array_map(static fn (NewsletterSnapshot $row) => $row->view(), $rows);
    }
}
