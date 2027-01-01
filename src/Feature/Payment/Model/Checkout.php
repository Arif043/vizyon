<?php

declare(strict_types=1);

namespace Vizyon\Feature\Payment\Model;

/** A created hosted checkout: the gateway's reference and the address of the payment page. */
final readonly class Checkout
{
    /** Holds reference and address. */
    public function __construct(public string $reference, public string $url) {}
}
