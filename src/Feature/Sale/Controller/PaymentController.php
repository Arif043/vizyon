<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Vizyon\Feature\Payment\Service\{PaymentGateway, SimulatedPayments};
use Vizyon\Feature\Sale\Model\Order;
use Vizyon\Feature\Sale\Service\{Journey, OrderTokens, Payments};
use Vizyon\Shared\Http\{ApiException, JsonResponder};

/** The gateway's webhook, and the marked test payment page of a simulated gateway. */
final class PaymentController
{
    /** Receives the gateway, the order updates, persistence, order addresses, JSON and page rendering. */
    public function __construct(private PaymentGateway $gateway, private Payments $payments, private EntityManagerInterface $manager,
        private OrderTokens $tokens, private JsonResponder $json, private SaleView $view, private Journey $journey) {}

    /** Only a correctly signed body changes anything. */
    public function webhook(Request $request, Response $response): Response
    {
        if (!$this->gateway->ready()) throw new ApiException(404, 'payment_not_configured', 'Zahlungen sind nicht eingerichtet.');
        $body = (string) $request->getBody();
        if (strlen($body) > 500_000) throw new ApiException(413, 'payload_too_large', 'Die Nachricht ist zu groß.');
        $signature = $request->getHeaderLine($this->gateway instanceof SimulatedPayments ? 'Test-Signature' : 'Stripe-Signature');
        $event = $this->gateway->event($body, $signature);
        return $this->json->respond($response, ['data' => ['handled' => $event !== null && $this->payments->apply($event)]]);
    }

    public function testPage(Request $request, Response $response, array $args): Response
    {
        $order = $this->order($args['reference']);
        return $this->view->page($response, 'testpay', 'Testzahlung', ['reference' => $args['reference'], 'order' => $order->view()]);
    }

    /** "Pay" sends the event a real provider would send; "cancel" only goes back. */
    public function testPay(Request $request, Response $response, array $args): Response
    {
        $order = $this->order($args['reference']);
        $root = $order->parentId() === null ? $order : $this->manager->find(Order::class, $order->parentId());
        $token = $this->tokens->of($root);
        if ((((array) $request->getParsedBody())['answer'] ?? '') !== 'pay') {
            $path = $this->journey->path($token, $order->kind() === 'main' ? 'sales' : $order->kind());
            return $response->withStatus(303)->withHeader('Location', $path)->withHeader('Cache-Control', 'no-store');
        }
        if (!$this->gateway instanceof SimulatedPayments) throw new ApiException(404, 'test_payment_not_found', 'Diese Testzahlung gibt es nicht (mehr).');
        $this->payments->apply($this->gateway->paid($args['reference'], $order->cents(), $order->currency()));
        return $this->view->to($response, "/api/v1/orders/{$token}/next" . ($order->kind() === 'main' ? '' : "?after={$order->kind()}"));
    }

    private function order(string $reference): Order
    {
        $order = $this->gateway instanceof SimulatedPayments ? $this->manager->getRepository(Order::class)->findOneBy(['reference' => $reference]) : null;
        if ($order === null || $order->paid()) throw new ApiException(404, 'test_payment_not_found', 'Diese Testzahlung gibt es nicht (mehr).');
        return $order;
    }
}
