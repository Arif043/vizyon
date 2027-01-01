<?php

declare(strict_types=1);

use Vizyon\Feature\Payment\Model\CheckoutRequest;
use Vizyon\Feature\Payment\Service\StripeCheckout;
use Vizyon\Shared\Http\ApiException;

/** The Stripe adapter without network: request fields, refusals and the webhook signature. */
require dirname(__DIR__) . '/vendor/autoload.php';

$check = static function (bool $condition, string $message): void { if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); } };
$calls = []; $answer = [200, '{"id":"cs_test_1","url":"https://checkout.stripe.com/c/pay/cs_test_1"}'];
$http = static function (string $path, array $fields, string $key) use (&$calls, &$answer): array { $calls[] = [$path, $fields, $key]; return $answer; };
$stripe = new StripeCheckout('sk_test_example', 'whsec_example', $http, static fn (): int => 1000);

$request = new CheckoutRequest(7, [['name' => 'Audit', 'cents' => 4900]], 'EUR', 'anna@example.org', 'https://shop.example/ok', 'https://shop.example/no');
$checkout = $stripe->checkout($request);
[$path, $fields, $key] = $calls[0];
$check($path === '/v1/checkout/sessions' && $fields['mode'] === 'payment' && $fields['line_items'][0]['price_data']['unit_amount'] === 4900, 'The session has the lines.');
$check($fields['line_items'][0]['price_data']['currency'] === 'eur' && $fields['success_url'] === 'https://shop.example/ok' && str_starts_with($key, 'vizyon-order-7-'), 'Currency, return address and idempotency key.');
$check($checkout->reference === 'cs_test_1' && $stripe->test() && $stripe->ready(), 'The reference is kept.');
$check(!(new StripeCheckout('', '', $http))->ready(), 'Without keys nothing is sold.');
$answer = [401, '{"error":{"message":"Invalid API Key"}}'];
try { $stripe->checkout($request); $check(false, 'A refusal must fail.'); } catch (RuntimeException) {}

$body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_test_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1', 'amount_total' => 4900, 'currency' => 'eur']]]);
$sign = static fn (string $body, int $time): string => "t=$time,v1=" . hash_hmac('sha256', "$time.$body", 'whsec_example');
$event = $stripe->event($body, $sign($body, 1000));
$check($event?->type === 'paid' && $event->cents === 4900 && $event->currency === 'EUR' && $event->paymentId === 'pi_1', 'A paid session is read.');
$unpaid = str_replace('"paid"', '"unpaid"', $body);
$check($stripe->event($unpaid, $sign($unpaid, 1000)) === null, 'An unpaid session confirms nothing.');
foreach ([[$body, $sign($body, 1000) . 'x'], [$body . ' ', $sign($body, 1000)], [$body, $sign($body, 100)], [$body, '']] as [$payload, $header]) {
    try { $stripe->event($payload, $header); $check(false, 'A bad signature must fail.'); } catch (ApiException) {}
}
$refund = json_encode(['type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => 'pi_1', 'amount_refunded' => 4900, 'currency' => 'eur']]]);
$check($stripe->event($refund, $sign($refund, 1000))?->type === 'refunded', 'Refunds are read.');
echo "stripe-checkout: OK\n";
