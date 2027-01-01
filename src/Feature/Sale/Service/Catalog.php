<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Feature\Funnel\Service\PublicFunnels;
use Vizyon\Feature\Sale\Model\Product;
use Vizyon\Shared\Http\ApiException;

/** The published sales funnels and the products of their steps. */
final class Catalog
{
    /** Receives persistence and the published funnels. */
    public function __construct(private EntityManagerInterface $manager, private PublicFunnels $public) {}

    /** A published sales funnel, or 404. */
    public function funnel(string $id): Funnel
    {
        $funnel = $this->public->funnel($id);
        if (!$funnel->isSale()) throw new ApiException(404, 'sale_not_found', 'Dieses Angebot gibt es nicht.');
        return $funnel;
    }

    /** The product of a step ("product", "bumpProduct", "upsellProduct", "downsellProduct"), or null. */
    public function product(Funnel $funnel, string $key): ?Product
    {
        $id = (int) ($funnel->sale()[$key] ?? 0);
        return $id === 0 ? null : $this->manager->find(Product::class, $id);
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_map(static fn (Product $product) => $product->id(), $this->manager->getRepository(Product::class)->findAll());
    }
}
