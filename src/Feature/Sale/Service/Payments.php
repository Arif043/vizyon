<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Service\FunnelCounter;
use Vizyon\Feature\Payment\Model\PaymentEvent;
use Vizyon\Feature\Sale\Model\Order;

/** Applies verified events of the gateway to the orders; repeated events change nothing. */
final class Payments
{
    private const COUNTED = ['main' => 'sales', 'upsell' => 'upsells', 'downsell' => 'downsells'];

    /** Receives persistence, counters, buyer contacts and the order e-mails. */
    public function __construct(private EntityManagerInterface $manager, private FunnelCounter $counter, private Buyers $buyers, private SaleMails $mails) {}

    /** True when an order changed. */
    public function apply(PaymentEvent $event): bool
    {
        return $event->type === PaymentEvent::PAID ? $this->paid($event) : $this->refunded($event);
    }

    private function paid(PaymentEvent $event): bool
    {
        $order = $event->reference === '' ? null : $this->manager->getRepository(Order::class)->findOneBy(['reference' => $event->reference]);
        if ($order === null) return false;
        if ($event->cents !== $order->cents() || $event->currency !== $order->currency()) {
            error_log("Payment of order {$order->id()} does not match its amount; it stays open.");
            return false;
        }
        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        // The conditional update lets exactly one of two parallel events settle the order.
        if (!$this->settle($order, $event->paymentId, $now)) return false;
        $this->count($order);
        if ($order->kind() === 'main') $this->buyers->bought($order, $now);
        $this->mails->paid($order);
        return true;
    }

    /** Claim and status change are one transaction, so a failure leaves the order open for the gateway's retry. */
    private function settle(Order $order, string $paymentId, DateTimeImmutable $now): bool
    {
        return $this->manager->wrapInTransaction(function () use ($order, $paymentId, $now): bool {
            if (!$this->claim($order->id()) || !$order->pay($paymentId, $now)) return false;
            $this->manager->flush();
            return true;
        });
    }

    private function claim(int $id): bool
    {
        return $this->manager->createQueryBuilder()->update(Order::class, 'o')->set('o.paymentId', ':claim')->where('o.id = :id')
            ->andWhere('o.status = :open')->andWhere("o.paymentId = ''")->setParameter('claim', 'settling')->setParameter('id', $id)
            ->setParameter('open', 'open')->getQuery()->execute() === 1;
    }

    private function count(Order $order): void
    {
        $steps = [self::COUNTED[$order->kind()]];
        if (in_array('bump', array_column($order->items(), 'kind'), true)) $steps[] = 'bumps';
        foreach ($steps as $step) $this->counter->count($order->offerId(), $order->hook(), $step, null, $order->originKey());
    }

    private function refunded(PaymentEvent $event): bool
    {
        $order = $event->paymentId === '' ? null : $this->manager->getRepository(Order::class)->findOneBy(['paymentId' => $event->paymentId]);
        if ($order === null) return false;
        $order->refund($event->cents); $this->manager->flush();
        return true;
    }
}
