<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use RuntimeException;

/** Provides cookie-based PHP sessions with secure defaults. */
final class NativeSession implements SessionStore
{
    /** Receives cookie security and application base-path settings. */
    public function __construct(private array $settings)
    {
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $settings['session_name'] ?? 'vizyon_session')) {
            throw new RuntimeException('Invalid session cookie name.');
        }
    }

    /** Opens a session with strict IDs and HTTP-only same-site cookies. */
    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name($this->settings['session_name'] ?? 'vizyon_session');
        if (!session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'use_trans_sid' => 0,
            'cookie_httponly' => true,
            'cookie_secure' => $this->settings['cookie_secure'],
            'cookie_samesite' => 'Lax',
            'cookie_path' => $this->settings['base_path'] ?: '/',
        ])) {
            throw new RuntimeException('Could not start session.');
        }
    }

    /** Retrieves a current session value. */
    public function get(string $key): mixed
    {
        return $_SESSION[$key] ?? null;
    }

    /** Sets a current session value. */
    public function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    /** Invalidates the previous session identifier. */
    public function regenerate(): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Could not rotate session.');
        }
    }

    /** Clears authentication and rotates the anonymous session. */
    public function clear(): void
    {
        $_SESSION = [];
        $this->regenerate();
    }

    /** Releases the native session lock after request handling. */
    public function close(): void
    {
        session_write_close();
    }
}
