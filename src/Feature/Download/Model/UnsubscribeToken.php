<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

/**
 * Unsubscribe tokens of follow-up e-mails, derived from a random seed and the installation's private key. The
 * database keeps the seed and the SHA-256 hash only, so every e-mail of a series can repeat the same link.
 */
final class UnsubscribeToken
{
    /** Returns [token, hash, seed]; the token is 43 URL-safe characters. */
    public static function create(string $key): array
    {
        $seed = bin2hex(random_bytes(16)); $token = self::derive($key, $seed);
        return [$token, hash('sha256', $token), $seed];
    }

    /** Recomputes the token of a seed. */
    public static function derive(string $key, string $seed): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'download-unsubscribe:' . $seed, $key, true)), '+/', '-_'), '=');
    }

    /** Hashes a token for lookup; null for anything that cannot be a token. */
    public static function hash(string $token): ?string
    {
        return preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token) === 1 ? hash('sha256', $token) : null;
    }
}
