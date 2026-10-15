<?php

declare(strict_types=1);

namespace Vizyon\Feature\Statistics\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** One measured page view; cumulative updates are idempotent and contain no visitor profiles. */
#[ORM\Entity(repositoryClass: PageViewRepository::class)]
#[ORM\Table(name: 'cms_statistics_views')]
#[ORM\Index(name: 'cms_statistics_date', columns: ['day', 'path'])]
#[ORM\Index(name: 'cms_statistics_visit', columns: ['visitKey'])]
final class PageView
{
    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 64)]
    private string $visitKey;
    #[ORM\Column(length: 512)]
    private string $path;
    #[ORM\Column(length: 10)]
    private string $day;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'integer')]
    private int $activeMs = 0;
    #[ORM\Column(type: 'integer')]
    private int $scrollDepth = 0;
    #[ORM\Version, ORM\Column(type: 'integer')]
    private int $version = 1;

    /** Stores only the signed canonical path and a scoped pseudonymous visit key. */
    public function __construct(string $id, string $visitKey, string $path, DateTimeImmutable $now)
    {
        $this->id = $id; $this->visitKey = $visitKey; $this->path = $path;
        $this->createdAt = $now; $this->day = $now->format('Y-m-d');
    }
    /** Prevents a page identity from being reused for another visit or page. */
    public function matches(string $visitKey, string $path): bool { return $this->visitKey === $visitKey && $this->path === $path; }
    /** Retries and out-of-order beacons cannot double-count time or lower scroll depth. */
    public function measure(int $activeMs, int $scrollDepth, DateTimeImmutable $now): void
    {
        $elapsed = max(0, ($now->getTimestamp() - $this->createdAt->getTimestamp()) * 1000);
        $this->activeMs = max($this->activeMs, min($activeMs, $elapsed, 86400000));
        $this->scrollDepth = max($this->scrollDepth, $scrollDepth);
    }
}
