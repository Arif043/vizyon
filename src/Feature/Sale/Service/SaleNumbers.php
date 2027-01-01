<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Payment\Service\{PaymentGateway, SimulatedPayments};
use Vizyon\Feature\Sale\Model\{Order, Product};

/** Paid orders of a period, and what the funnel view shows about a sales funnel. */
final class SaleNumbers
{
    /** Receives persistence and the gateway. */
    public function __construct(private EntityManagerInterface $manager, private PaymentGateway $gateway) {}

    /** @return list<array{origin: string, hook: string, kind: string, cents: int, refunded: int}> paid between two UTC days, both included. */
    public function paid(string $offerId, string $from, string $to): array
    {
        return $this->manager->createQueryBuilder()->select('o.originKey AS origin, o.hook AS hook, o.kind AS kind, o.cents AS cents, o.refunded AS refunded')
            ->from(Order::class, 'o')->where('o.offerId = :offer')->andWhere('o.paidAt >= :from')->andWhere('o.paidAt < :to')
            ->setParameter('offer', $offerId)->setParameter('from', "$from 00:00:00")
            ->setParameter('to', (new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d 00:00:00'))->getQuery()->getArrayResult();
    }

    /** Settings, products, files to hand out and the state of the payment provider; null for other funnels. */
    public function view(DownloadOffer $offer): ?array
    {
        if (!$offer->isSale()) return null;
        $files = [];
        foreach ($this->manager->getRepository(DownloadOffer::class)->findBy(['newsletterOnly' => false], ['title' => 'ASC']) as $download) {
            $files[] = ['id' => $download->id(), 'name' => $download->title()];
        }
        return [...$offer->sale(), 'products' => array_map(static fn (Product $product) => $product->view(), $this->manager->getRepository(Product::class)->findBy([], ['name' => 'ASC'])),
            'files' => $files, 'payment' => ['ready' => $this->gateway->ready(), 'test' => $this->gateway->test(), 'simulated' => $this->gateway instanceof SimulatedPayments]];
    }
}
