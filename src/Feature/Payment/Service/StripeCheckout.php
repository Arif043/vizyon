<?php

declare(strict_types=1);

namespace Vizyon\Feature\Payment\Service;

use Closure;
use RuntimeException;
use Vizyon\Feature\Payment\Model\{Checkout, CheckoutRequest, PaymentEvent};
use Vizyon\Shared\Http\ApiException;

/** Stripe Checkout: a hosted payment page per order and the signed webhook that confirms it. */
final class StripeCheckout implements PaymentGateway
{
    /** Largest accepted age of a signed event in seconds. */
    private const TOLERANCE = 300;

    /** @param Closure(string, array, string): array{int, string} $http @param Closure(): int|null $clock */
    public function __construct(private string $secretKey, private string $webhookSecret, private Closure $http, private ?Closure $clock = null) {}

    public function ready(): bool { return $this->secretKey !== '' && $this->webhookSecret !== ''; }

    public function test(): bool { return str_starts_with($this->secretKey, 'sk_test_') || str_starts_with($this->secretKey, 'rk_test_'); }

    public function checkout(CheckoutRequest $request): Checkout
    {
        [$status, $body] = ($this->http)('/v1/checkout/sessions', $this->fields($request), 'vizyon-order-' . $request->orderId . '-' . bin2hex(random_bytes(8)));
        $data = json_decode($body, true);
        if ($status !== 200 || !is_string($data['id'] ?? null) || !str_starts_with((string) ($data['url'] ?? ''), 'https://')) {
            throw new RuntimeException('Stripe refused the checkout: ' . mb_substr((string) ($data['error']['message'] ?? "status $status"), 0, 200));
        }
        return new Checkout($data['id'], $data['url']);
    }

    public function event(string $body, string $signature): ?PaymentEvent
    {
        $this->verify($body, $signature);
        $event = json_decode($body, true);
        $object = $event['data']['object'] ?? null;
        if (!is_array($object)) return null;
        return match ($event['type'] ?? '') {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => ($object['payment_status'] ?? '') === 'paid'
                ? new PaymentEvent(PaymentEvent::PAID, (string) ($object['id'] ?? ''), (string) ($object['payment_intent'] ?? ''), (int) ($object['amount_total'] ?? 0), strtoupper((string) ($object['currency'] ?? ''))) : null,
            'charge.refunded' => new PaymentEvent(PaymentEvent::REFUNDED, '', (string) ($object['payment_intent'] ?? ''), (int) ($object['amount_refunded'] ?? 0), strtoupper((string) ($object['currency'] ?? ''))),
            default => null,
        };
    }

    /** Stripe-Signature: "t=<time>,v1=<HMAC-SHA256 of time.body with the endpoint secret>"; several v1 are possible. */
    private function verify(string $body, string $header): void
    {
        $time = 0; $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$name, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($name === 't') $time = (int) $value;
            if ($name === 'v1') $signatures[] = $value;
        }
        $now = $this->clock !== null ? ($this->clock)() : time();
        $expected = hash_hmac('sha256', "{$time}.{$body}", $this->webhookSecret);
        $valid = $this->webhookSecret !== '' && abs($now - $time) <= self::TOLERANCE
            && array_filter($signatures, static fn (string $given) => hash_equals($expected, $given)) !== [];
        if (!$valid) throw new ApiException(400, 'invalid_signature', 'Die Signatur ist ungültig.');
    }

    private function fields(CheckoutRequest $request): array
    {
        $items = array_map(static fn (array $line) => ['quantity' => 1, 'price_data' => ['currency' => strtolower($request->currency),
            'unit_amount' => $line['cents'], 'product_data' => ['name' => $line['name']]]], $request->lines);
        return ['mode' => 'payment', 'line_items' => $items, 'success_url' => $request->successUrl, 'cancel_url' => $request->cancelUrl,
            'customer_email' => $request->email, 'locale' => $request->locale, 'client_reference_id' => (string) $request->orderId,
            'metadata' => ['order' => (string) $request->orderId]];
    }
}
