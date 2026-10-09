<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Vizyon\Shared\Http\ApiException;

/** Validated credentials used during account creation and login. */
final readonly class Credentials
{
    /** Holds normalized email and short-lived plaintext password input. */
    private function __construct(public string $email, public string $password, public ?FullName $fullName)
    {
    }

    /** Validates HTTP input without accepting caller-controlled roles. */
    public static function fromInput(#[\SensitiveParameter] mixed $input, bool $creating = false): self
    {
        if (!is_array($input) || !is_string($input['email'] ?? null) || !is_string($input['password'] ?? null)) {
            throw new ApiException(422, 'invalid_credentials', 'E-Mail und Passwort sind erforderlich.');
        }
        $email = htmlentities(strtolower(trim($input['email'])));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ApiException(422, 'invalid_email', 'Bitte eine gültige E-Mail-Adresse angeben.');
        }
        $length = strlen($input['password']);
        if ($length < ($creating ? 12 : 1) || $length > 72 || str_contains($input['password'], "\0")) {
            throw new ApiException(422, 'invalid_password', 'Passwortlänge: 12 bis 72 Bytes bei neuen Konten.');
        }
        $password = htmlentities($input['password']);

        return new self($email, $password, $creating ? FullName::fromInput($input) : null);
    }
}
