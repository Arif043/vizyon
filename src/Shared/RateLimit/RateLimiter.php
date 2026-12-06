<?php

declare(strict_types=1);

namespace Vizyon\Shared\RateLimit;

use RuntimeException;

/** Enforces an atomic per-key request budget for a single application host. */
final class RateLimiter
{
    /** One in this many attempts also removes expired counters, so storage stays bounded. */
    private const PRUNE_EVERY = 50;
    private const PRUNE_BATCH = 5000;

    /** Uses a private deployment-local directory, never the document root; the window is in seconds. */
    public function __construct(private string $directory, private int $limit, private int $window = 60)
    {
    }

    /** Records an attempt or throws when the per-key budget of the window (optionally a stricter one) is exhausted. */
    public function consume(string $key, ?int $limit = null): void
    {
        $file = $this->open($key);
        try {
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException('Could not lock rate-limit storage.');
            }
            $this->recordAttempt($file, $limit ?? $this->limit);
        } finally {
            fclose($file);
        }
        if (random_int(1, self::PRUNE_EVERY) === 1) $this->prune();
    }

    /** Deletes counters whose window ended long ago; their next attempt simply starts a new window. */
    public function prune(): void
    {
        $expired = time() - 2 * $this->window; $seen = 0;
        foreach (new \FilesystemIterator($this->directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (++$seen > self::PRUNE_BATCH) break;
            if (!$entry->isFile() || $entry->isLink() || !preg_match('/\A[a-f0-9]{64}\z/', $entry->getFilename())) continue;
            if ((int) @filemtime($entry->getPathname()) < $expired) @unlink($entry->getPathname());
        }
    }

    private function recordAttempt($file, int $limit): void
    {
        $contents = stream_get_contents($file);
        $state = $contents === '' ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $state = ($state['expires'] ?? 0) <= time() ? ['count' => 0, 'expires' => time() + $this->window] : $state;
        if ($state['count'] >= $limit) {
            throw new RateLimitExceeded();
        }
        $state['count']++;
        $encoded = json_encode($state, JSON_THROW_ON_ERROR);
        rewind($file);
        if (!ftruncate($file, 0) || fwrite($file, $encoded) !== strlen($encoded)) {
            throw new RuntimeException('Could not persist rate-limit storage.');
        }
    }

    private function open(string $key)
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0700, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Could not create rate-limit storage.');
        }
        $file = fopen($this->directory . '/' . hash('sha256', $key), 'c+');
        if ($file === false) {
            throw new RuntimeException('Could not open rate-limit storage.');
        }

        return $file;
    }
}
