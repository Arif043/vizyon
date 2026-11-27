<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

/** Uses PHP's password hashing API and consistent verification cost. */
final class PasswordHasher
{
    /** Current envelope: the exact password bytes are hashed. */
    public const FORMAT = 'vzp2$';
    /** Earlier envelope: passwords were HTML-entity encoded before hashing; upgraded on the next login. */
    private const LEGACY_FORMAT = 'vzp1';
    private const DUMMY_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    /** Requires the installation secret; there is no unpeppered write fallback. */
    public function __construct(private PasswordPepper $pepper) {}

    /** Hashes passwords without retaining plaintext. */
    public function hash(#[\SensitiveParameter] string $password): string
    {
        $key = $this->pepper->forHashing();
        return self::FORMAT . hash('sha256', $key) . '$' . password_hash($this->prepare($password, $key), PASSWORD_DEFAULT);
    }

    /** Performs verification even when the requested identity does not exist. */
    public function verify(#[\SensitiveParameter] string $password, ?string $hash): bool
    {
        if ($hash === null) { password_verify($password, self::DUMMY_HASH); return false; }
        if (!str_starts_with($hash, 'vzp')) return $this->either($password, fn (string $candidate): bool => password_verify($candidate, $hash));
        [$version, $identifier, $inner] = $this->parts($hash);
        $key = $this->pepper->read();
        if (!hash_equals($identifier, hash('sha256', $key))) $this->pepper->unavailable();
        $matches = fn (string $candidate): bool => password_verify($this->prepare($candidate, $key), $inner);
        return $version === self::LEGACY_FORMAT ? $this->either($password, $matches) : $matches($password);
    }

    /** Detects hashes that should be upgraded after successful login, including the entity-encoded envelope. */
    public function needsRehash(string $hash): bool
    {
        if (!str_starts_with($hash, self::FORMAT)) return true;
        [, , $inner] = $this->parts($hash);
        return password_needs_rehash($inner, PASSWORD_DEFAULT);
    }

    /** Base64-encoded HMAC-SHA384 stays below bcrypt's limit and contains no null bytes. */
    private function prepare(#[\SensitiveParameter] string $password, #[\SensitiveParameter] string $key): string
    {
        return base64_encode(hash_hmac('sha384', $password, $key, true));
    }

    /** Older hashes saw the entity-encoded password (HTTP) or the exact one (recovery command). */
    private function either(#[\SensitiveParameter] string $password, \Closure $matches): bool
    {
        $encoded = htmlentities($password);
        return $matches($encoded) || ($encoded !== $password && $matches($password));
    }

    private function parts(string $hash): array
    {
        $parts = explode('$', $hash, 3);
        if (count($parts) !== 3 || !in_array($parts[0], [self::LEGACY_FORMAT, 'vzp2'], true) || !preg_match('/^[a-f0-9]{64}$/D', $parts[1])
            || password_get_info($parts[2])['algo'] === null) $this->pepper->unavailable();
        return $parts;
    }
}
