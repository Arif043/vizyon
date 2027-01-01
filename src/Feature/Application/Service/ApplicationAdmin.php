<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Application\Model\Application;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Service\DownloadAccess;
use Vizyon\Shared\Http\ApiException;

/** The operator's list of applications: read, decide, export and delete. */
final class ApplicationAdmin
{
    /** Most applications of one funnel in the list and the export. */
    private const LIMIT = 500;

    /** Receives persistence, the access rules of downloads and the booking matcher. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private ApplicationMatcher $matcher) {}

    /** Returns the applications of a funnel, newest first, with booked conversations noted. */
    public function listing(User $actor, mixed $offerId): array
    {
        $this->access->require($actor);
        $this->matcher->run();
        $found = $this->manager->getRepository(Application::class)->findBy(['offerId' => is_string($offerId) ? $offerId : ''], ['createdAt' => 'DESC', 'id' => 'DESC'], self::LIMIT);
        return ['applications' => array_map(static fn (Application $application) => $application->view(), $found), 'statuses' => Application::STATUSES];
    }

    /** Stores status and order value of one application. */
    public function decide(User $actor, int $id, mixed $input): array
    {
        $this->access->require($actor);
        $application = $this->find($id);
        $status = is_array($input) ? ($input['status'] ?? null) : null;
        if (!in_array($status, Application::STATUSES, true)) throw new ApiException(422, 'invalid_application', 'Bitte einen Status wählen.', ['status' => 'Bitte einen Status wählen.']);
        $application->decide($status, $this->cents($input['value'] ?? null), new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $this->manager->flush();
        return ['application' => $application->view()];
    }

    /** Deletes one application for good. */
    public function delete(User $actor, int $id): array
    {
        $this->access->require($actor);
        $this->manager->remove($this->find($id)); $this->manager->flush();
        return ['deleted' => true];
    }

    private function cents(mixed $value): ?int
    {
        if ($value === null || $value === '') return null;
        $number = is_string($value) ? str_replace(',', '.', trim($value)) : $value;
        if (!is_numeric($number) || $number < 0 || $number > 10_000_000) {
            throw new ApiException(422, 'invalid_application', 'Bitte einen Auftragswert in Euro eingeben.', ['value' => 'Bitte einen Betrag in Euro eingeben.']);
        }
        return (int) round((float) $number * 100);
    }

    private function find(int $id): Application
    {
        return $this->manager->find(Application::class, $id) ?? throw new ApiException(404, 'application_not_found', 'Diese Bewerbung gibt es nicht mehr. Bitte die Liste neu laden.');
    }
}
