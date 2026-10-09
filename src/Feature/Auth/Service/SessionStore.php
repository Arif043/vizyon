<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

/** Abstracts session persistence from authentication business rules. */
interface SessionStore
{
    /** Opens the current request's session. */
    public function start(): void;

    /** Retrieves a session value. */
    public function get(string $key): mixed;

    /** Writes a session value. */
    public function set(string $key, mixed $value): void;

    /** Rotates the identifier to prevent session fixation. */
    public function regenerate(): void;

    /** Removes all authenticated state. */
    public function clear(): void;

    /** Persists values and releases the session lock. */
    public function close(): void;
}
