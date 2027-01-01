<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Feature\Funnel\Service\{FunnelCounter, FunnelPages};
use Vizyon\Feature\Sale\Model\{Order, Product};
use Vizyon\Shared\Http\ApiException;

/** The way of a buyer after the payment: upsell, downsell only after declining it, then the thank-you page. */
final class Journey
{
    /** Receives persistence, products, order addresses, checkouts and counters. */
    public function __construct(private EntityManagerInterface $manager, private Catalog $catalog, private OrderTokens $tokens,
        private Checkouts $checkouts, private FunnelCounter $counter, private FunnelPages $pages) {}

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
        $funnel = $this->funnel($root);
        if ($count) $this->counter->count($funnel->id(), $root->hook(), "{$step}Views", null, $root->originKey());
        return ['product' => $product->view(), 'sale' => $funnel->sale(), 'test' => $root->test()];
    }

    /** Accepts (returns the payment address) or declines (returns null) an upsell or downsell. */
    public function answer(string $token, string $step, bool $yes): ?string
    {
        $root = $this->tokens->order($token);
        $product = $this->offered($root, $step);
        if ($product === null) return null;
        if ($yes) return $this->checkouts->extra($this->funnel($root), $root, $step, $product);
        if ($step === 'upsell') { $root->declineUpsell(); $this->manager->flush(); }
        return null;
    }

    /** Where "No thank you" leads. */
    public function afterNo(string $token, string $step): string
    {
        return $step === 'upsell' && $this->offered($this->tokens->order($token), 'downsell') !== null ? 'downsell' : 'thanks';
    }

    /** The address of the page of a step of a buyer's funnel, with the base path; "" without one. */
    public function path(string $token, string $step): string
    {
        $funnel = $this->manager->find(Funnel::class, $this->tokens->order($token)->funnelId());
        $path = $funnel === null ? '' : $this->pages->publicPath($funnel, $step);
        return $path === '' ? '' : "{$path}?o={$token}";
    }

    private function offered(Order $root, string $step): ?Product
    {
        if (!$root->paid() || $root->kind() !== 'main' || $this->bought($root, $step)) return null;
        if ($step === 'downsell' ? !$root->upsellDeclined() : $root->upsellDeclined()) return null;
        $funnel = $this->funnel($root);
        return $this->pages->localPath($funnel, $step) === '' ? null : $this->catalog->product($funnel, "{$step}Product");
    }

    private function bought(Order $root, string $kind): bool
    {
        return $this->manager->getRepository(Order::class)->findOneBy(['parentId' => $root->id(), 'kind' => $kind, 'status' => 'paid']) !== null;
    }

    private function funnel(Order $order): Funnel
    {
        $funnel = $this->manager->find(Funnel::class, $order->funnelId());
        if ($funnel === null || !$funnel->isSale()) throw new ApiException(404, 'sale_not_found', 'Dieses Angebot gibt es nicht mehr.');
        return $funnel;
    }
}
