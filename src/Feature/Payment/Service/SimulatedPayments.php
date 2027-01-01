<?php

declare(strict_types=1);

namespace Vizyon\Feature\Payment\Service;

use Vizyon\Feature\Payment\Model\PaymentEvent;

/** A gateway for tests and development that pays without a provider; Vizyon then offers a clearly marked test page. */
interface SimulatedPayments extends PaymentGateway
{
    /** The event a successful payment of this checkout would send. */
    public function paid(string $reference, int $cents, string $currency): PaymentEvent;
}
