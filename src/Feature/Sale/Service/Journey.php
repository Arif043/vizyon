<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Download\Service\FunnelCounter;
use Vizyon\Feature\Sale\Model\{Order, Product};
use Vizyon\Shared\Http\ApiException;

/** The way of a buyer after the payment: upsell, downsell only after declining it, then the thank-you page. */
final class Journey
{
    /** Receives persistence, products, order addresses, checkouts and counters. */
    public function __construct(private EntityManagerInterface $manager, private Catalog $catalog, private OrderTokens $tokens,
        private Checkouts $checkouts, private FunnelCounter $counter) {}

    /**
     * Where the buyer goes after returning from the payment page: "upsell", "downsell", "thanks", or "wait" while
     * the gateway has not confirmed the payment yet. Returning alone never marks anything paid.
     */
    public function next(string $token, string $after = ''): string
    {
        $root = $this->tokens->order($token);
        if (!$root->paid()) return 'wait';
        if ($after !== '') return $this->bought($root, $after) ? 'thanks' : 'wait';
        $step = $root->upsellDeclined() ? 'downsell' : 'upsell';
        return $this->offered($root, $step) === null ? 'thanks' : $step;
    }

    /** The product and texts of an upsell or downsell page, or null when it is not (or no longer) offered. */
    public function page(string $token, string $step, bool $count = true): ?array
    {
        $root = $this->tokens->order($token);
        $product = $this->offered($root, $step);
        if ($product === null) return null;
        $offer = $this->offer($root);
        if ($count) $this->counter->count($offer->id(), $root->hook(), "{$step}Views", null, $root->originKey());
        return ['heading' => $offer->sale()["{$step}Heading"], 'text' => $offer->sale()["{$step}Text"], 'product' => $product->view(),
            'button' => $offer->sale()['orderButton'], 'offer' => $offer, 'test' => $root->test()];
    }

    /** Accepts (returns the payment address) or declines (returns null) an upsell or downsell. */
    public function answer(string $token, string $step, bool $yes): ?string
    {
        $root = $this->tokens->order($token);
        $product = $this->offered($root, $step);
        if ($product === null) return null;
        if ($yes) return $this->checkouts->extra($this->offer($root), $root, $step, $product);
        if ($step === 'upsell') { $root->declineUpsell(); $this->manager->flush(); }
        return null;
    }

    /** Where "No thank you" leads. */
    public function afterNo(string $token, string $step): string
    {
        return $step === 'upsell' && $this->offered($this->tokens->order($token), 'downsell') !== null ? 'downsell' : 'thanks';
    }

    private function offered(Order $root, string $step): ?Product
    {
        if (!$root->paid() || $root->kind() !== 'main' || $this->bought($root, $step)) return null;
        if ($step === 'downsell' ? !$root->upsellDeclined() : $root->upsellDeclined()) return null;
        return $this->catalog->product($this->offer($root), "{$step}Product");
    }

    private function bought(Order $root, string $kind): bool
    {
        return $this->manager->getRepository(Order::class)->findOneBy(['parentId' => $root->id(), 'kind' => $kind, 'status' => 'paid']) !== null;
    }

    private function offer(Order $order): DownloadOffer
    {
        $offer = $this->manager->find(DownloadOffer::class, $order->offerId());
        if ($offer === null || !$offer->isSale()) throw new ApiException(404, 'sale_not_found', 'Dieses Angebot gibt es nicht mehr.');
        return $offer;
    }
}
