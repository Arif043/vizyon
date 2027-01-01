<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Service\PublicAppointments;
use Vizyon\Feature\Application\Model\Application;
use Vizyon\Feature\Download\Model\DownloadOffer;

/** Won applications of a period, and what the funnel view shows about the application step. */
final class ApplicationStats
{
    /** Receives persistence and the bookable appointment types. */
    public function __construct(private EntityManagerInterface $manager, private PublicAppointments $appointments) {}

    /** @return list<array{origin: string, hook: string, value: ?int}> applications won between two UTC days, both included. */
    public function won(string $offerId, string $from, string $to): array
    {
        return $this->manager->createQueryBuilder()->select('a.originKey AS origin, a.hook AS hook, a.value AS value')->from(Application::class, 'a')
            ->where('a.offerId = :offer')->andWhere('a.status = :won')->andWhere('a.wonAt >= :from')->andWhere('a.wonAt < :to')
            ->setParameter('offer', $offerId)->setParameter('won', 'won')->setParameter('from', "$from 00:00:00")
            ->setParameter('to', (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d 00:00:00'))
            ->getQuery()->getArrayResult();
    }

    /** Settings, appointment types and won applications per source for the funnel view; null for other funnels. */
    public function view(DownloadOffer $offer, array $loaded, array $sourceIds): ?array
    {
        if (!$offer->isApplication()) return null;
        $won = [];
        foreach ($this->won($offer->id(), $loaded['from'], $loaded['to']) as $row) {
            $source = in_array($row['origin'], $sourceIds, true) ? $row['origin'] : 'other';
            $won[$source] = ($won[$source] ?? 0) + 1;
        }
        $services = $this->appointments->enabled() ? array_map(static fn (array $type) => ['id' => $type['id'], 'name' => $type['name']], $this->appointments->services($offer->locale())) : [];
        return [...$offer->application(), 'pages' => ['apply' => $offer->stepPage('apply'), 'prepare' => $offer->stepPage('prepare')], 'won' => $won, 'services' => $services, 'appointments' => $this->appointments->enabled()];
    }
}
