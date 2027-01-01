<?php

declare(strict_types=1);

namespace Vizyon\Feature\Payment\Model;

/** A verified message of the gateway: a checkout was paid, or a payment was refunded (fully or in part). */
final readonly class PaymentEvent
{
    public const PAID = 'paid';
    public const REFUNDED = 'refunded';

    /** `$reference` is the checkout (paid), `$paymentId` the payment; `$cents` is the paid or refunded total. */
    public function __construct(public string $type, public string $reference, public string $paymentId, public int $cents, public string $currency) {}
}
