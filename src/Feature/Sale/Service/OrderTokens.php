<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Service\CancelKey;
use Vizyon\Feature\Sale\Model\Order;
use Vizyon\Shared\Http\ApiException;

/**
 * The address of a buyer's order: "<number>.<signature>". The signature is derived from the order's random seed and
 * the installation's private key, so e-mails can repeat the link without the database holding it.
 */
final class OrderTokens
{
    /** Receives persistence and the private key. */
    public function __construct(private EntityManagerInterface $manager, private CancelKey $key) {}

    public function of(Order $order): string
    {
        return $order->id() . '.' . rtrim(strtr(base64_encode(hash_hmac('sha256', 'sale-order:' . $order->seed(), $this->key->read(), true)), '+/', '-_'), '=');
    }

    /** The order of a token, or 404. */
    public function order(string $token): Order
    {
        $order = preg_match('/\A([1-9][0-9]{0,9})\.[A-Za-z0-9_-]{43}\z/', $token, $match) ? $this->manager->find(Order::class, (int) $match[1]) : null;
        if ($order === null || !hash_equals($this->of($order), $token)) throw new ApiException(404, 'order_not_found', 'Diese Bestellung gibt es nicht.');
        return $order;
    }
}
