<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Funnel\Service\FunnelPages;
use Vizyon\Feature\Payment\Service\PaymentGateway;
use Vizyon\Feature\Sale\Model\OrderForm;

/** The sales page and the order form of a published sales funnel. */
final class PublicSale
{
    /** Receives the published funnels, the checkouts, the gateway and the funnel pages. */
    public function __construct(private Catalog $catalog, private Checkouts $checkouts, private PaymentGateway $gateway, private FunnelPages $pages) {}

    /** What the built-in sales page shows; `$query` keeps hook and campaign for the order. */
    public function sales(string $id, array $query): array
    {
        $offer = $this->catalog->offer($id);
        $hook = $offer->hook(is_string($query['h'] ?? null) ? $query['h'] : '');
        $product = $this->catalog->product($offer, 'product');
        $kept = array_filter($query, static fn ($value, $key) => is_string($value) && in_array($key, ['h', 'utm_source', 'utm_campaign'], true), ARRAY_FILTER_USE_BOTH);
        return ['offer' => $offer, 'hook' => $hook, 'heading' => $offer->sale()['salesHeading'], 'text' => $offer->sale()['salesText'],
            'product' => $product?->view(), 'orderPath' => "/order/{$id}" . ($kept === [] ? '' : '?' . http_build_query($kept))];
    }

    /** What the order form shows; `$input` and `$errors` repeat a refused submission. */
    public function form(string $id, array $query, array $input = [], array $errors = []): array
    {
        $offer = $this->catalog->offer($id);
        $product = $this->catalog->product($offer, 'product');
        $hidden = [];
        foreach (['h', 'utm_source', 'utm_campaign', 'entry'] as $key) {
            $value = $input[$key] ?? $query[$key] ?? '';
            $hidden[$key] = is_string($value) ? $value : '';
        }
        return ['offer' => $offer, 'sale' => $offer->sale(), 'product' => $product?->view(), 'bump' => $this->catalog->product($offer, 'bumpProduct')?->view(),
            'newsletterText' => $offer->consent()['newsletterText'], 'consentText' => $offer->consent()['consentText'], 'hidden' => $hidden,
            'available' => $product !== null && $this->gateway->ready(), 'test' => $this->gateway->test(), 'input' => $input, 'errors' => $errors];
    }

    /** Places the order; returns the payment address, or the form with its errors. @return string|array */
    public function order(string $id, array $input, string $address): string|array
    {
        $offer = $this->catalog->offer($id);
        ['values' => $values, 'errors' => $errors] = OrderForm::read($input, $offer->sale()['waiverText'] !== '');
        if ($values['bot']) return $this->form($id, [], $input);
        return $errors === [] ? $this->checkouts->order($offer, $values, $address) : $this->form($id, [], $input, $errors);
    }

    /** The content page of the sales page, or ''. */
    public function contentPage(DownloadOffer $offer): string
    {
        return $this->pages->stepPath($offer, 'optin');
    }
}
