<?php

declare(strict_types=1);

namespace Vizyon\Shared\Http;

use RuntimeException;

/** Describes an expected API failure without exposing internal details. */
final class ApiException extends RuntimeException
{
    /** Carries an HTTP status and stable machine-readable error code. */
    public function __construct(public readonly int $status, public readonly string $errorCode, string $message,
        public readonly array $fields = [])
    {
        parent::__construct($message);
    }
}
