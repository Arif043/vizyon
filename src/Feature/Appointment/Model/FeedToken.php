<?php

declare(strict_types=1);

namespace Vizyon\Feature\Appointment\Model;

/** Calendar feed tokens, built like cancel tokens but for a different purpose, so one never works as the other. */
final class FeedToken
{
    /** Returns [token, hash, seed]; the token is 43 URL-safe characters. */
    public static function create(string $key): array
    {
        $seed = bin2hex(random_bytes(16)); $token = self::derive($key, $seed);
        return [$token, CancelToken::hash($token), $seed];
    }

    /** Recomputes the token of a seed. */
    public static function derive(string $key, string $seed): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'appointment-feed:' . $seed, $key, true)), '+/', '-_'), '=');
    }
}
