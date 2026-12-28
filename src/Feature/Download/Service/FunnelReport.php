<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\{DownloadFunnelDay, DownloadLead, DownloadOffer, FunnelMath};
use Vizyon\Shared\Http\ApiException;

/** The funnel of every offer for a period: people per step, conversion rates, the weakest step, split test and origins. */
final class FunnelReport
{
    private const PERIODS = [7, 30, 90, 365];
    /** Origins and entry pages listed per offer. */
    private const TOP = 8;

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access, private ?Closure $clock = null) {}

    /** Returns the report of the last `days` UTC days (7, 30, 90 or 365; 30 without a value). */
    public function report(User $actor, array $query): array
    {
        $this->access->require($actor);
        $days = filter_var($query['days'] ?? 30, FILTER_VALIDATE_INT);
        if (!in_array($days, self::PERIODS, true)) throw new ApiException(422, 'invalid_period', 'Bitte 7, 30, 90 oder 365 Tage wählen.');
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $from = $now->setTimezone(new DateTimeZone('UTC'))->modify('-' . ($days - 1) . ' days')->setTime(0, 0);
        $counts = $this->counts($from->format('Y-m-d')); $origins = ['source' => $this->origins('source', $from), 'entryPath' => $this->origins('entryPath', $from)];
        $offers = $this->manager->getRepository(DownloadOffer::class)->findBy([], ['updatedAt' => 'DESC']);
        return ['days' => $days, 'from' => $from->format('Y-m-d'), 'periods' => self::PERIODS, 'benchmarks' => FunnelMath::BENCHMARKS, 'sample' => FunnelMath::SAMPLE,
            'testViews' => FunnelMath::TEST_VIEWS, 'offers' => array_map(fn (DownloadOffer $offer) => $this->offer($offer, $counts[$offer->id()] ?? [], $origins), $offers)];
    }

    /** One offer: totals of all variants, rates, weakest step, the running split test and where contacts came from. */
    private function offer(DownloadOffer $offer, array $rows, array $origins): array
    {
        $view = $offer->view(); $totals = self::sum($rows); $hasNextStep = $offer->nextStep() !== null;
        return ['id' => $offer->id(), 'title' => $offer->title(), 'published' => $offer->published(), 'requiresEmail' => $offer->requiresEmail(),
            'pagePath' => $offer->pagePath(), 'hasNextStep' => $hasNextStep, 'hasSeries' => $offer->series() !== null, 'seriesMails' => count($offer->series()['mails'] ?? []),
            'totals' => $totals, 'rates' => FunnelMath::rates($totals), 'bottleneck' => $offer->requiresEmail() ? FunnelMath::bottleneck($totals, $hasNextStep) : null,
            'test' => $offer->tested() ? $this->test($offer->id(), (string) ($view['page']['testSince'] ?? '')) : null,
            'sources' => $origins['source'][$offer->id()] ?? [], 'entries' => $origins['entryPath'][$offer->id()] ?? []];
    }

    /** The split test since its start day, whatever period the report covers: both variants with their own numbers. */
    private function test(string $offerId, string $since): array
    {
        $rows = $this->counts($since)[$offerId] ?? [];
        $side = static fn (string $variant): array => self::sum(array_filter($rows, static fn (array $row) => $row['variant'] === $variant));
        return ['since' => $since, ...FunnelMath::test($side('a'), $side('b'))];
    }

    /** @return array<string, list<array>> the counter rows since a day, by offer. */
    private function counts(string $from): array
    {
        $rows = $this->manager->createQueryBuilder()->select('d')->from(DownloadFunnelDay::class, 'd')->where('d.day >= :from')
            ->setParameter('from', $from)->getQuery()->getArrayResult();
        $counts = [];
        foreach ($rows as $row) $counts[$row['offerId']][] = $row;
        return $counts;
    }

    /** @return array<string, list<array>> per offer the most frequent values of a contact field with contacts, confirmed and booked. */
    private function origins(string $field, DateTimeImmutable $from): array
    {
        $rows = $this->manager->createQueryBuilder()->from(DownloadLead::class, 'l')
            ->select("IDENTITY(l.offer) AS offer, l.{$field} AS name, COUNT(l.id) AS contacts", 'SUM(CASE WHEN l.confirmedAt IS NOT NULL THEN 1 ELSE 0 END) AS confirmed',
                'SUM(CASE WHEN l.bookedAt IS NOT NULL THEN 1 ELSE 0 END) AS booked')
            ->where('l.requestedAt >= :from')->andWhere('l.offer IS NOT NULL')->groupBy('l.offer')->addGroupBy("l.{$field}")->orderBy('contacts', 'DESC')
            ->setParameter('from', $from, 'datetime_immutable')->getQuery()->getArrayResult();
        $origins = [];
        foreach ($rows as $row) {
            if (count($origins[$row['offer']] ?? []) >= self::TOP) continue;
            $origins[$row['offer']][] = ['name' => $row['name'], 'contacts' => (int) $row['contacts'], 'confirmed' => (int) $row['confirmed'], 'booked' => (int) $row['booked']];
        }
        return $origins;
    }

    private static function sum(array $rows): array
    {
        $totals = array_fill_keys(DownloadFunnelDay::STEPS, 0);
        foreach ($rows as $row) foreach (DownloadFunnelDay::STEPS as $step) $totals[$step] += (int) $row[$step];
        return $totals;
    }
}
