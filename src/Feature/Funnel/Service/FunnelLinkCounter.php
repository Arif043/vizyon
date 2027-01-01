<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\FunnelLinkDay;

/** Counts clicks on tracked links per funnel, link and UTC day with atomic increments. */
final class FunnelLinkCounter
{
    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private ?Closure $clock = null) {}

    /** Adds one click today. */
    public function count(string $funnelId, string $linkId): void
    {
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $key = ['funnelId' => $funnelId, 'linkId' => $linkId, 'day' => $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d')];
        if ($this->increment($key) > 0) return;
        try { $this->manager->getConnection()->insert($this->table(), [...$key, 'clicks' => 1]); }
        catch (UniqueConstraintViolationException) { $this->increment($key); } // Another request created the day's row first.
    }

    private function increment(array $key): int
    {
        $sql = "UPDATE {$this->table()} SET clicks = clicks + 1 WHERE funnelId = ? AND linkId = ? AND day = ?";
        return (int) $this->manager->getConnection()->executeStatement($sql, array_values($key));
    }

    private function table(): string
    {
        return $this->manager->getClassMetadata(FunnelLinkDay::class)->getTableName();
    }
}
