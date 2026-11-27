<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Vizyon\Shared\Http\ApiException;

/** Validated credentials used during account creation and login. */
final readonly class Credentials
{
    /** Holds normalized username and short-lived plaintext password input. */
    private function __construct(public string $username, public string $password, public ?FullName $fullName)
    {
    }

    /** Validates HTTP input without accepting caller-controlled roles. */
    public static function fromInput(#[\SensitiveParameter] mixed $input, bool $creating = false): self
    {
        if (!is_array($input) || !is_string($input['username'] ?? null) || !is_string($input['password'] ?? null)) {
            throw new ApiException(422, 'invalid_credentials', 'Benutzername und Passwort sind erforderlich.');
        }
        $username = Username::fromInput($input)->value;
        $length = strlen($input['password']);
        if ($length < ($creating ? 12 : 1) || $length > 72 || str_contains($input['password'], "\0")) {
            throw new ApiException(422, 'invalid_password', 'Passwortlänge: 12 bis 72 Bytes bei neuen Konten.');
        }
        // Passed on unchanged: PasswordHasher still verifies hashes created from the older entity-encoded form.
        return new self($username, $input['password'], $creating ? FullName::fromInput($input) : null);
    }
}
