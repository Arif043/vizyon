<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates password changes using the installation's existing credential encoding. */
final readonly class PasswordChangeInput
{
    private function __construct(public string $password, public ?string $currentPassword) {}

    /** Accepts no identity, role or revocation options from the caller. */
    public static function fromInput(#[\SensitiveParameter] mixed $input, bool $self): self
    {
        if (!is_array($input) || array_diff(array_keys($input), ['password', 'currentPassword'])) {
            throw new ApiException(422, 'invalid_password_change', 'Bitte nur die Passwortfelder übermitteln.');
        }
        return new self(self::password($input['password'] ?? null, 'password', 12),
            $self ? self::password($input['currentPassword'] ?? null, 'currentPassword', 1) : null);
    }

    private static function password(#[\SensitiveParameter] mixed $value, string $field, int $minimum): string
    {
        if (!is_string($value) || strlen($value) < $minimum || strlen($value) > 72
            || str_contains($value, "\0") || !preg_match('//u', $value)) {
            $message = $field === 'password' ? 'Bitte ein neues Passwort mit 12 bis 72 Bytes eingeben.' : 'Bitte das aktuelle Passwort eingeben (maximal 72 Bytes).';
            throw new ApiException(422, 'invalid_password_change', 'Bitte die markierten Passwortfelder prüfen.', [$field => $message]);
        }
        return htmlentities($value);
    }
}
