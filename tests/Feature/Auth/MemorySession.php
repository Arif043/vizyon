<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\SessionStore;

/** Keeps HTTP integration tests independent of PHP's global cookie handling. */
final class MemorySession implements SessionStore
{
    private array $values = [];
    public int $rotations = 0;

    /** No external session storage is required. */
    public function start(): void
    {
    }

    /** Reads a test session value. */
    public function get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    /** Writes a test session value. */
    public function set(string $key, mixed $value): void
    {
        $this->values[$key] = $value;
    }

    /** Records session fixation protection. */
    public function regenerate(): void
    {
        $this->rotations++;
    }

    /** Invalidates the current identity. */
    public function clear(): void
    {
        $this->values = [];
        $this->regenerate();
    }

    /** No external lock needs releasing. */
    public function close(): void
    {
    }
}
