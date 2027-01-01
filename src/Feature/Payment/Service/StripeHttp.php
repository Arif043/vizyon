<?php

declare(strict_types=1);

namespace Vizyon\Feature\Payment\Service;

use RuntimeException;

/** Sends one form-encoded request to the Stripe API; no SDK and no card data. */
final class StripeHttp
{
    private const BASE = 'https://api.stripe.com';

    /** Receives the secret key from the environment. */
    public function __construct(private string $key) {}

    /** @return array{int, string} status and body */
    public function __invoke(string $path, array $fields, string $idempotencyKey): array
    {
        $context = stream_context_create(['http' => ['method' => 'POST', 'timeout' => 20, 'ignore_errors' => true,
            'header' => "Authorization: Bearer {$this->key}\r\nContent-Type: application/x-www-form-urlencoded\r\nIdempotency-Key: {$idempotencyKey}\r\n",
            'content' => http_build_query($fields, '', '&')]]);
        $body = @file_get_contents(self::BASE . $path, false, $context);
        $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : [];
        if ($body === false || !preg_match('/\AHTTP\/\S+ (\d{3})/', $headers[0] ?? '', $match)) throw new RuntimeException('Stripe cannot be reached.');
        return [(int) $match[1], $body];
    }
}
