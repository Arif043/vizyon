<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadFunnelDay, DownloadLead, FunnelMath};
use Vizyon\Feature\Funnel\Model\FunnelLinkDay;

/**
 * The numbers of the funnels for a period: how many people of each source reached each step. Views and the steps
 * up to the goal come from the daily counters, e-mails from the contacts. Numbers of a source that no longer
 * exists count as "other".
 */
final class FunnelStats
{
    private const STEPS = ['optin' => 'views', 'welcome' => 'welcomeClicks', 'confirm' => 'requests', 'thanks' => 'confirmations', 'goal' => 'nextSteps'];

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private ?Closure $clock = null) {}

    /** Loads the counters and e-mail states since the first of `days` UTC days, for all offers at once. */
    public function load(int $days): array
    {
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $from = $now->setTimezone(new DateTimeZone('UTC'))->modify('-' . ($days - 1) . ' days')->setTime(0, 0);
        return ['days' => $this->days($from->format('Y-m-d')), 'mails' => $this->mails($from), 'clicks' => $this->linkDays($from->format('Y-m-d'))];
    }

    /** Returns stats per source ({source: {step: people}}) and bookings per source for one offer. */
    public function of(array $loaded, string $offerId, array $sourceIds, int $mails): array
    {
        $stats = []; $booked = []; $key = static fn (string $origin): string => in_array($origin, $sourceIds, true) ? $origin : 'other';
        foreach ($loaded['days'][$offerId] ?? [] as $row) {
            $source = $key($row['origin']);
            $stats[$source][$source] = ($stats[$source][$source] ?? 0) + (int) $row['views'];
            foreach (self::STEPS as $step => $column) $stats[$source][$step] = ($stats[$source][$step] ?? 0) + (int) $row[$column];
            $booked[$source] = ($booked[$source] ?? 0) + (int) $row['bookings'];
        }
        foreach ($loaded['mails'][$offerId] ?? [] as $row) {
            for ($index = 0; $index < min($mails, (int) $row['step']); $index++) $stats[$key($row['origin'])]["m{$index}"] = ($stats[$key($row['origin'])]["m{$index}"] ?? 0) + (int) $row['contacts'];
        }
        return ['stats' => $stats, 'booked' => array_filter($booked)];
    }

    /** Returns the clicks of the period per link step of one offer. */
    public function clicks(array $loaded, string $offerId, array $linkIds): array
    {
        $clicks = [];
        foreach ($linkIds as $id) $clicks["l{$id}"] = $loaded['clicks'][$offerId][$id] ?? 0;
        return $clicks;
    }

    /** The split test of an offer since its start day, whatever the period: both variants with their own numbers. */
    public function test(string $offerId, string $since): array
    {
        $rows = $this->days($since)[$offerId] ?? [];
        $side = static function (string $variant) use ($rows): array {
            $totals = array_fill_keys(DownloadFunnelDay::STEPS, 0);
            foreach ($rows as $row) if ($row['variant'] === $variant) foreach (DownloadFunnelDay::STEPS as $step) $totals[$step] += (int) $row[$step];
            return $totals;
        };
        return ['since' => $since, ...FunnelMath::test($side('a'), $side('b'))];
    }

    /** @return array<string, list<array>> counter rows since a day, by offer. */
    private function days(string $from): array
    {
        $rows = $this->manager->createQueryBuilder()->select('d')->from(DownloadFunnelDay::class, 'd')->where('d.day >= :from')
            ->setParameter('from', $from)->getQuery()->getArrayResult();
        $days = [];
        foreach ($rows as $row) $days[$row['offerId']][] = $row;
        return $days;
    }

    /** @return array<string, array<string, int>> clicks since a day, by offer and link. */
    private function linkDays(string $from): array
    {
        $rows = $this->manager->createQueryBuilder()->from(FunnelLinkDay::class, 'd')->select('d.offerId AS offer, d.linkId AS link, SUM(d.clicks) AS clicks')
            ->where('d.day >= :from')->groupBy('d.offerId')->addGroupBy('d.linkId')->setParameter('from', $from)->getQuery()->getArrayResult();
        $clicks = [];
        foreach ($rows as $row) $clicks[$row['offer']][$row['link']] = (int) $row['clicks'];
        return $clicks;
    }

    /** @return array<string, list<array>> per offer: contacts by source and number of follow-up e-mails they got. */
    private function mails(DateTimeImmutable $from): array
    {
        $rows = $this->manager->createQueryBuilder()->from(DownloadLead::class, 'l')
            ->select('IDENTITY(l.offer) AS offer, l.originKey AS origin, l.seriesStep AS step, COUNT(l.id) AS contacts')
            ->where('l.requestedAt >= :from')->andWhere('l.offer IS NOT NULL')->andWhere('l.seriesStep > 0')
            ->groupBy('l.offer')->addGroupBy('l.originKey')->addGroupBy('l.seriesStep')->setParameter('from', $from, 'datetime_immutable')->getQuery()->getArrayResult();
        $mails = [];
        foreach ($rows as $row) $mails[$row['offer']][] = $row;
        return $mails;
    }
}
