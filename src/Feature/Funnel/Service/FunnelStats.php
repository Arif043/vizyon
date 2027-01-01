<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadFunnelDay, DownloadLead};
use Vizyon\Feature\Funnel\Model\FunnelLinkDay;

/**
 * The numbers of the funnels for a period: how many people of each source reached each step. Views and the steps
 * up to the goal come from the daily counters, e-mails from the contacts. Numbers of a source that no longer
 * exists count as "other".
 */
final class FunnelStats
{
    private const STEPS = ['optin' => 'views', 'welcome' => 'welcomeClicks', 'confirm' => 'requests', 'thanks' => 'confirmations', 'goal' => 'nextSteps'];

    /** Views of content pages; only reported once there are any. */
    private const PAGE_STEPS = ['welcomePage' => 'welcomeViews', 'thanksPage' => 'thanksViews',
        'apply' => 'applicationViews', 'applied' => 'applications', 'qualified' => 'qualified', 'prepare' => 'prepareViews',
        'order' => 'orderViews', 'ordered' => 'orders', 'sale' => 'sales', 'bump' => 'bumps', 'upsellView' => 'upsellViews', 'upsell' => 'upsells',
        'downsellView' => 'downsellViews', 'downsell' => 'downsells'];

    private const HOOK_STEPS = ['views', 'requests', 'confirmations', 'nextSteps', 'bridgeViews', 'bridgeClicks'];

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private ?Closure $clock = null) {}

    /** Loads the counters and e-mail states since the first of `days` UTC days, for all offers at once. */
    public function load(int $days): array
    {
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $from = $now->setTimezone(new DateTimeZone('UTC'))->modify('-' . ($days - 1) . ' days')->setTime(0, 0);
        return ['from' => $from->format('Y-m-d'), 'to' => $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d'), 'days' => $this->days($from->format('Y-m-d')), 'mails' => $this->mails($from), 'clicks' => $this->linkDays($from->format('Y-m-d'))];
    }

    /** Returns stats per source ({source: {step: people}}) and bookings per source for one offer. */
    public function of(array $loaded, string $offerId, array $sourceIds, int $mails): array
    {
        $stats = []; $booked = []; $key = static fn (string $origin): string => in_array($origin, $sourceIds, true) ? $origin : 'other';
        foreach ($loaded['days'][$offerId] ?? [] as $row) {
            $source = $key($row['origin']);
            $stats[$source][$source] = ($stats[$source][$source] ?? 0) + (int) $row['views'];
            foreach (self::STEPS as $step => $column) $stats[$source][$step] = ($stats[$source][$step] ?? 0) + (int) $row[$column];
            foreach (self::PAGE_STEPS as $step => $column) if ($row[$column] > 0) $stats[$source][$step] = ($stats[$source][$step] ?? 0) + (int) $row[$column];
            $booked[$source] = ($booked[$source] ?? 0) + (int) $row['bookings'];
        }
        foreach ($loaded['mails'][$offerId] ?? [] as $row) {
            for ($index = 0; $index < min($mails, (int) $row['step']); $index++) $stats[$key($row['origin'])]["m{$index}"] = ($stats[$key($row['origin'])]["m{$index}"] ?? 0) + (int) $row['contacts'];
        }
        return ['stats' => $stats, 'booked' => array_filter($booked)];
    }

    /** Clicks on the measured links of the e-mails of one offer, by e-mail id. @param list<string> $emailIds */
    public function mailClicks(array $loaded, string $offerId, array $emailIds): array
    {
        $clicks = [];
        foreach ($emailIds as $id) $clicks[$id] = $loaded['clicks'][$offerId][substr($id, 0, 12)] ?? 0;
        return $clicks;
    }

    /** Returns the clicks of the period per link step of one offer. */
    public function clicks(array $loaded, string $offerId, array $linkIds): array
    {
        $clicks = [];
        foreach ($linkIds as $id) $clicks["l{$id}"] = $loaded['clicks'][$offerId][$id] ?? 0;
        return $clicks;
    }

    /**
     * Numbers per source and hook ({source: {hook: {views, requests, confirmations, nextSteps, bridgeViews, bridgeClicks}}}). Rows of a hook
     * that no longer exists count for the standard hook, the first of `$hookIds`.
     */
    public function hooks(array $loaded, string $offerId, array $sourceIds, array $hookIds): array
    {
        $stats = [];
        foreach ($loaded['days'][$offerId] ?? [] as $row) {
            $source = in_array($row['origin'], $sourceIds, true) ? $row['origin'] : 'other';
            $hook = in_array($row['hook'], $hookIds, true) ? $row['hook'] : $hookIds[0];
            foreach (self::HOOK_STEPS as $column) $stats[$source][$hook][$column] = ($stats[$source][$hook][$column] ?? 0) + (int) $row[$column];
        }
        return $stats;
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
