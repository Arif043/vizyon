<?php

declare(strict_types=1);

namespace Vizyon\Shared\RateLimit;

use RuntimeException;

/** Enforces an atomic per-key request budget for a single application host. */
final class RateLimiter
{
    /** Uses a private deployment-local directory, never the document root. */
    public function __construct(private string $directory, private int $limit)
    {
    }

    /** Records an attempt or throws when the per-key minute budget is exhausted. */
    public function consume(string $key): void
    {
        $file = $this->open($key);
        try {
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException('Could not lock rate-limit storage.');
            }
            $this->recordAttempt($file);
        } finally {
            fclose($file);
        }
    }

    private function recordAttempt($file): void
    {
        $contents = stream_get_contents($file);
        $state = $contents === '' ? [] : json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        $state = ($state['expires'] ?? 0) <= time() ? ['count' => 0, 'expires' => time() + 60] : $state;
        if ($state['count'] >= $this->limit) {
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
