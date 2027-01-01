<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Vizyon\Feature\Download\Model\DownloadFunnelDay;

/** Counts funnel steps per offer, UTC day, hook and funnel source with atomic increments; it stores numbers only. */
final class FunnelCounter
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private ?Closure $clock = null) {}

    /** Adds one to a step of DownloadFunnelDay::STEPS, today or on the day of `$at`, for a hook id. `$origin` is the id of a funnel source or "". */
    public function count(string $offerId, string $hook, string $step, ?DateTimeImmutable $at = null, string $origin = ''): void
    {
        if (!in_array($step, DownloadFunnelDay::STEPS, true)) throw new InvalidArgumentException('Unknown funnel step.');
        $now = $at ?? ($this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $key = ['offerId' => $offerId, 'day' => $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d'), 'hook' => $hook, 'origin' => $origin];
        if ($this->increment($step, $key) > 0) return;
        try { $this->manager->getConnection()->insert($this->table(), [...$key, $step => 1]); }
        catch (UniqueConstraintViolationException) { $this->increment($step, $key); } // Another request created the day's row first.
    }

    private function increment(string $step, array $key): int
    {
        $sql = "UPDATE {$this->table()} SET {$step} = {$step} + 1 WHERE offerId = ? AND day = ? AND hook = ? AND origin = ?";
        return (int) $this->manager->getConnection()->executeStatement($sql, array_values($key));
    }

    private function table(): string
    {
        return $this->manager->getClassMetadata(DownloadFunnelDay::class)->getTableName();
    }
}
