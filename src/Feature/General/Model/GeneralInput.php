<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Model;

use Vizyon\Shared\Http\ApiException;

/** Validated settings mutation from JSON or multipart form data. */
final readonly class GeneralInput
{
    private function __construct(public string $defaultTitle, public bool $removeFavicon) {}

    /** Requires a real title and an explicit, valid icon-removal flag. */
    public static function fromInput(mixed $input): self
    {
        $title = is_array($input) && is_string($input['defaultTitle'] ?? null) ? trim($input['defaultTitle']) : '';
        if (!preg_match('/\A[^\p{C}]{1,200}\z/u', $title) || !preg_match('/\S/u', $title)) {
            throw new ApiException(422, 'invalid_title', 'Bitte einen Standardtitel mit maximal 200 Zeichen angeben.');
        }
        $remove = $input['removeFavicon'] ?? false;
        if (!in_array($remove, [false, true, '0', '1'], true)) {
            throw new ApiException(422, 'invalid_settings', 'Ungültige Favicon-Einstellung.');
        }
        return new self($title, $remove === true || $remove === '1');
    }
}
