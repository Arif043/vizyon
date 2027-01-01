<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use RuntimeException;
use Vizyon\Feature\Payment\Model\{Checkout, CheckoutRequest, PaymentEvent};
use Vizyon\Feature\Payment\Service\SimulatedPayments;
use Vizyon\Shared\Http\ApiException;

/**
 * Pays without a provider: for tests, and for a development instance without Stripe keys, which then shows a marked
 * test page instead of a payment page. Never active in production.
 */
final class FakePaymentGateway implements SimulatedPayments
{
    /** Not a secret: this gateway moves no money. */
    public const SIGNATURE = 'test-payment';

    /** @var list<CheckoutRequest> */
    public array $requests = [];
    public bool $failing = false;

    /** Receives the origin and base path of the test page. */
    public function __construct(private string $url = '') {}

    public function ready(): bool { return true; }

    public function test(): bool { return true; }

    public function checkout(CheckoutRequest $request): Checkout
    {
        if ($this->failing) throw new RuntimeException('The test gateway refuses.');
        $this->requests[] = $request;
        $reference = 'test_' . bin2hex(random_bytes(12));
        return new Checkout($reference, "{$this->url}/api/v1/payments/test/{$reference}");
    }

    /** Accepts a JSON body {type, reference, paymentId, cents, currency} with the fixed test signature. */
    public function event(string $body, string $signature): ?PaymentEvent
    {
        if ($signature !== self::SIGNATURE) throw new ApiException(400, 'invalid_signature', 'Die Signatur ist ungültig.');
        $data = json_decode($body, true);
        if (!is_array($data) || !in_array($data['type'] ?? '', [PaymentEvent::PAID, PaymentEvent::REFUNDED], true)) return null;
        return new PaymentEvent($data['type'], (string) ($data['reference'] ?? ''), (string) ($data['paymentId'] ?? ''), (int) ($data['cents'] ?? 0), (string) ($data['currency'] ?? 'EUR'));
    }

    public function paid(string $reference, int $cents, string $currency): PaymentEvent
    {
        return new PaymentEvent(PaymentEvent::PAID, $reference, 'pay_' . $reference, $cents, $currency);
    }
}
