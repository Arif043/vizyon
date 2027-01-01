<?php

declare(strict_types=1);

namespace Vizyon\Feature\Payment\Service;

use Vizyon\Feature\Payment\Model\{Checkout, CheckoutRequest, PaymentEvent};

/**
 * Collects payments on a page of the provider, so card data never reaches Vizyon. Only a verified event confirms a
 * payment; the buyer's return to the website never does. Refunds are made at the provider and only reported here.
 */
interface PaymentGateway
{
    /** True when checkouts can be created and their events verified. */
    public function ready(): bool;

    /** True while no real money moves. */
    public function test(): bool;

    /** Creates a hosted checkout. @throws \RuntimeException when the provider refuses or cannot be reached */
    public function checkout(CheckoutRequest $request): Checkout;

    /**
     * Verifies a webhook call and returns what it says, or null for messages Vizyon does not need.
     * @param string $body the unchanged request body
     * @throws \Vizyon\Shared\Http\ApiException for a wrong or missing signature
     */
    public function event(string $body, string $signature): ?PaymentEvent;
}
