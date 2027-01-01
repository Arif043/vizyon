<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use JsonException;
use Psr\Http\Message\ServerRequestInterface as Request;

/** Reads a request body that is either JSON or multipart with the JSON in `payload` beside the uploaded files. */
final class MultipartPayload
{
    private const LIMIT = 8388608;

    /** Returns the decoded body; `$code` and `$subject` name the problem of a broken payload. */
    public static function body(Request $request, string $code, string $subject): mixed
    {
        $body = $request->getParsedBody();
        if (!is_array($body) || !isset($body['payload'])) return $body;
        if (count($body) !== 1 || !is_string($body['payload']) || strlen($body['payload']) > self::LIMIT) {
            throw new ApiException(422, $code, "Ungültige {$subject}; maximal 8 MiB erlaubt.");
        }
        try { return json_decode($body['payload'], true, 64, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new ApiException(422, $code, "Die {$subject} konnten nicht gelesen werden."); }
    }
}
