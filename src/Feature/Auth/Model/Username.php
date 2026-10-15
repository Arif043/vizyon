<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Vizyon\Shared\Http\ApiException;

/** Canonical, case-insensitive account identifier; never an email address. */
final readonly class Username
{
    private function __construct(public string $value) {}

    /** Accepts 3–64 ASCII letters, digits, dots, underscores and hyphens. */
    public static function fromInput(mixed $input): self
    {
        $value = is_array($input) && is_string($input['username'] ?? null) ? strtolower(trim($input['username'], ' ')) : '';
        if (!preg_match('/\A[a-z0-9][a-z0-9._-]{2,63}\z/', $value)) {
            throw new ApiException(422, 'invalid_username', 'Benutzername: 3–64 Zeichen (a–z, 0–9, Punkt, Unterstrich oder Bindestrich); Beginn mit Buchstabe oder Zahl.');
        }
        return new self($value);
    }
}
