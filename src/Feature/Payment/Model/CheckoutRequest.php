<?php

declare(strict_types=1);

namespace Vizyon\Feature\Payment\Model;

/** One payment to collect on a hosted page: the order, its lines and where the buyer returns to. */
final readonly class CheckoutRequest
{
    /** @param list<array{name: string, cents: int}> $lines */
    public function __construct(public int $orderId, public array $lines, public string $currency, public string $email,
        public string $successUrl, public string $cancelUrl, public string $locale = 'de') {}
}
