<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use RuntimeException;
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Feature\Funnel\Service\{FunnelCounter, FunnelPages, FunnelSources, VisitorLimiter};
use Vizyon\Feature\Payment\Model\CheckoutRequest;
use Vizyon\Feature\Payment\Service\PaymentGateway;
use Vizyon\Feature\Sale\Model\{Order, Product};
use Vizyon\Shared\Http\ApiException;

/** Stores an order as open and sends the buyer to a hosted payment page: for the order form, upsell and downsell. */
final class Checkouts
{
    /** Receives persistence, the gateway, products, order addresses, abuse limits, counters, sources and the public address. */
    public function __construct(private EntityManagerInterface $manager, private PaymentGateway $gateway, private Catalog $catalog,
        private OrderTokens $tokens, private VisitorLimiter $limiter, private FunnelCounter $counter, private FunnelSources $sources, private FunnelPages $pages, private string $url) {}

    /** The order of the form (OrderForm values); returns the address of the payment page. */
    public function order(Funnel $funnel, array $values, string $address): string
    {
        $product = $this->catalog->product($funnel, 'product');
        if ($product === null || !$this->gateway->ready()) throw new ApiException(503, 'sale_unavailable', 'Bestellen ist gerade nicht möglich.');
        $this->limiter->address($address); $this->limiter->recipient($values['email']);
        $bump = $values['bump'] ? $this->catalog->product($funnel, 'bumpProduct') : null;
        $items = [$product->line('main'), ...($bump === null ? [] : [$bump->line('bump')])];
        $order = $this->record($funnel, ['email' => $values['email'], 'name' => $values['name'], 'kind' => 'main', 'parentId' => null, 'items' => $items,
            'originKey' => $this->sources->match($funnel->id(), $values['origin']), 'hook' => $funnel->hookId($values['origin']['hook']),
            'consent' => $this->consent($funnel, $values)]);
        $token = $this->tokens->of($order);
        $url = $this->pay($order, "{$this->url}/api/v1/orders/{$token}/next", $this->url . $this->pages->localPath($funnel, 'sales'));
        $this->counter->count($funnel->id(), $order->hook(), 'orders', null, $order->originKey());
        return $url;
    }

    /** An accepted upsell or downsell of a paid order. */
    public function extra(Funnel $funnel, Order $root, string $kind, Product $product): string
    {
        $order = $this->record($funnel, ['email' => $root->email(), 'name' => $root->name(), 'kind' => $kind, 'parentId' => $root->id(),
            'items' => [$product->line($kind)], 'originKey' => $root->originKey(), 'hook' => $root->hook(), 'consent' => $root->consent()]);
        $token = $this->tokens->of($root);
        return $this->pay($order, "{$this->url}/api/v1/orders/{$token}/next?after={$kind}", $this->url . $this->pages->localPath($funnel, $kind) . "?o={$token}");
    }

    private function record(Funnel $funnel, array $data): Order
    {
        $order = new Order([...$data, 'funnelId' => $funnel->id(), 'funnelTitle' => $funnel->title(), 'locale' => $funnel->locale(),
            'currency' => Product::CURRENCY, 'test' => $this->gateway->test()], new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $this->manager->persist($order); $this->manager->flush();
        return $order;
    }

    private function pay(Order $order, string $success, string $cancel): string
    {
        $lines = array_map(static fn (array $item) => ['name' => $item['name'], 'cents' => $item['cents']], $order->items());
        try {
            $checkout = $this->gateway->checkout(new CheckoutRequest($order->id(), $lines, $order->currency(), $order->email(), $success, $cancel,
                str_starts_with($order->locale(), 'de') ? 'de' : 'auto'));
        } catch (RuntimeException $error) {
            error_log('Checkout failed: ' . $error->getMessage());
            throw new ApiException(502, 'payment_unavailable', 'Die Bezahlseite ist gerade nicht erreichbar. Bitte gleich noch einmal versuchen.');
        }
        $order->awaits($checkout->reference); $this->manager->flush();
        return $checkout->url;
    }

    /** The texts the buyer saw and what they ticked. */
    private function consent(Funnel $funnel, array $values): array
    {
        $texts = $funnel->consent(); $sale = $funnel->sale();
        $newsletter = $values['newsletter'] && $texts['newsletterText'] !== '';
        return ['newsletter' => $newsletter, 'newsletterText' => $newsletter ? $texts['newsletterText'] : '', 'privacyText' => $texts['consentText'],
            'waiverText' => $sale['waiverText'], 'button' => $sale['orderButton'], 'terms' => $sale['termsUrl'], 'revocation' => $sale['revocationUrl'], 'privacy' => $sale['privacyUrl']];
    }
}
