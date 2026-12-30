<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Vizyon\Feature\Auth\Service\SessionStore;

/** Keeps the session in memory, independent of PHP's cookie handling, and counts its use. */
final class MemorySession implements SessionStore
{
    public int $starts = 0;
    public int $closes = 0;
    public int $rotations = 0;
    private array $values = [];

    /** Counts opened sessions; no storage is required. */
    public function start(): void
    {
        $this->starts++;
    }

    /** Reads a session value. */
    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    /** Writes a session value. */
    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    /** Records session fixation protection. */
    public function regenerate(): void
    {
        $this->rotations++;
    }

    /** Invalidates the current identity and rotates, like the real session. */
    public function clear(): void
    {
        $this->values = [];
        $this->regenerate();
    }

    /** Counts released sessions. */
    public function close(): void
    {
        $this->closes++;
    }
}
