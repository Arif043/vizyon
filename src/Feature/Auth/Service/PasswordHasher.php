<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

/** Uses PHP's password hashing API and consistent verification cost. */
final class PasswordHasher
{
    private const DUMMY_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    /** Hashes passwords without retaining plaintext. */
    public function hash(#[\SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** Performs verification even when the requested identity does not exist. */
    public function verify(#[\SensitiveParameter] string $password, ?string $hash): bool
    {
        return password_verify($password, $hash ?? self::DUMMY_HASH) && $hash !== null;
    }

    /** Detects hashes that should be upgraded after successful login. */
    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT);
    }
}
