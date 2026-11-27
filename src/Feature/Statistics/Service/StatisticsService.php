<?php

declare(strict_types=1);

namespace Vizyon\Feature\Statistics\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\{EntityManagerInterface, OptimisticLockException};
use Vizyon\Feature\Statistics\Model\{Measurement, PageView};
use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\RateLimit\{RateLimitExceeded, RateLimiter};

/** Persists cumulative measurements and computes precisely defined summary metrics. */
final class StatisticsService
{
    /** Receives Doctrine and the project-specific signing boundary. */
    public function __construct(private EntityManagerInterface $manager, private TrackingTokens $tokens, private ?RateLimiter $limiter = null) {}
    /** New page views one client may create per minute; updates of existing views are not affected. */
    public const NEW_VIEWS_PER_MINUTE = 30;
    /** Stores at most one row per page identity, including repeated lifecycle beacons. */
    public function record(mixed $body, ?string $client = null): void
    {
        $input = Measurement::fromInput($body); $path = $this->tokens->path($input->token);
        $visit = $this->tokens->visitKey($input->visitId); $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $view = $this->manager->find(PageView::class, $input->viewId);
        if ($view !== null && !$view->matches($visit, $path)) throw new ApiException(409, 'measurement_conflict', 'Diese Statistikkennung ist bereits vergeben.');
        if ($view === null && $client !== null) $this->allowNewView($client);
        $view ??= new PageView($input->viewId, $visit, $path, $now);
        $view->measure($input->activeMs, $input->scrollDepth, $now);
        try { $this->manager->persist($view); $this->manager->flush(); }
        catch (OptimisticLockException | UniqueConstraintViolationException) { throw new ApiException(409, 'measurement_conflict', 'Bitte die Statistikdaten erneut senden.'); }
    }
    /** Uses UTC cohorts by page-view date; a visit spanning days is counted once in the summary. */
    public function report(?string $from, ?string $to): array
    {
        $end = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $from ??= $end->modify('-29 days')->format('Y-m-d'); $to ??= $end->format('Y-m-d');
        $start = $this->date($from); $finish = $this->date($to);
        if ($start > $finish || $finish > $end || $start->diff($finish)->days > 365) throw new ApiException(422, 'invalid_statistics_range', 'Bitte einen Zeitraum von maximal 366 Tagen ohne zukünftige Tage wählen.');
        $repository = $this->manager->getRepository(PageView::class); $totals = $repository->summary($from, $to);
        $views = (int) $totals['pageViews']; $visits = (int) $totals['visits']; $seconds = (int) $totals['activeMs'] / 1000;
        return ['from' => $from, 'to' => $to, 'timezone' => 'UTC', 'summary' => ['pageViews' => $views, 'visits' => $visits,
            'pagesPerVisit' => $visits ? round($views / $visits, 2) : 0, 'averageVisitSeconds' => $visits ? round($seconds / $visits, 1) : 0,
            'averagePageSeconds' => $views ? round($seconds / $views, 1) : 0, 'scrollDepth' => round((float) $totals['scrollDepth'], 1)],
            'pages' => $repository->pages($from, $to), 'daily' => $repository->daily($from, $to)];
    }
    /** Bounds table growth: one client cannot mint unlimited rows from a single signed page token. */
    private function allowNewView(string $client): void
    {
        try { $this->limiter?->consume('new-view:' . $client, self::NEW_VIEWS_PER_MINUTE); }
        catch (RateLimitExceeded) { throw new ApiException(429, 'statistics_rate_limit', 'Bitte eine Minute warten und erneut versuchen.'); }
    }
    private function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) throw new ApiException(422, 'invalid_statistics_date', 'Bitte ein gültiges Datum wählen.');
        return $date;
    }
}
