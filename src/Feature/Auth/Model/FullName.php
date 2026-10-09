<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Model;

use Vizyon\Shared\Http\ApiException;

/** Validates a complete name without imposing culture-specific name formats. */
final readonly class FullName
{
    private function __construct(public string $value)
    {
    }

    /** Requires a nonempty Unicode name of at most 200 characters. */
    public static function fromInput(mixed $input): self
    {
        $value = is_array($input) && is_string($input['fullName'] ?? null) ? trim($input['fullName']) : '';
        if (!preg_match('/\A[^\p{C}]{1,200}\z/u', $value) || !preg_match('/\S/u', $value)) {
            throw new ApiException(422, 'invalid_full_name', 'Bitte den vollständigen Namen angeben (maximal 200 Zeichen).');
        }

        return new self($value);
    }
}
