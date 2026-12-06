<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Random cancel tokens; only their SHA-256 hash is stored, so a database copy cannot cancel bookings. */
final class CancelToken
{
    /** Returns [token, hash]; the token is 43 URL-safe characters. */
    public static function create(): array
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        return [$token, self::hash($token)];
    }

    /** Hashes a token for lookup; null for anything that cannot be a token. */
    public static function hash(string $token): ?string
    {
        return preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token) === 1 ? hash('sha256', $token) : null;
    }
}
