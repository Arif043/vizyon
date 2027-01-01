<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Download\Service\DownloadAccess;
use Vizyon\Feature\Sale\Model\{Order, Product, ProductInput};
use Vizyon\Shared\Http\ApiException;

/** The operator's products and orders. */
final class SaleAdmin
{
    /** Most orders of one funnel in the list and the export. */
    private const LIMIT = 500;

    /** Receives persistence and the access rules of downloads. */
    public function __construct(private EntityManagerInterface $manager, private DownloadAccess $access) {}

    /** Creates a product, or changes the one with the given id. */
    public function save(User $actor, ?int $id, mixed $input): array
    {
        $this->access->require($actor);
        $values = ProductInput::read($input);
        $product = $id === null ? new Product() : $this->product($id);
        $product->update($values);
        $this->manager->persist($product); $this->manager->flush();
        return ['product' => $product->view()];
    }

    /** Deletes a product that no funnel uses; orders keep their own lines. */
    public function delete(User $actor, int $id): array
    {
        $this->access->require($actor);
        $product = $this->product($id);
        foreach ($this->manager->getRepository(DownloadOffer::class)->findBy(['newsletterOnly' => true]) as $offer) {
            foreach (['product', 'bumpProduct', 'upsellProduct', 'downsellProduct'] as $key) {
                if ((int) ($offer->sale()[$key] ?? 0) === $id) throw new ApiException(409, 'product_in_use', "Das Produkt steckt noch im Funnel „{$offer->title()}“.");
            }
        }
        $this->manager->remove($product); $this->manager->flush();
        return ['deleted' => true];
    }

    /** The orders of a funnel, newest first. */
    public function orders(User $actor, mixed $offerId): array
    {
        $this->access->require($actor);
        $found = $this->manager->getRepository(Order::class)->findBy(['offerId' => is_string($offerId) ? $offerId : ''], ['id' => 'DESC'], self::LIMIT);
        return ['orders' => array_map(static fn (Order $order) => $order->view(), $found)];
    }

    /** Semicolon CSV with byte order mark for spreadsheets; cells that would start a formula are escaped. */
    public function export(User $actor, mixed $offerId): string
    {
        $rows = [['Nr', 'Zu Bestellung', 'Datum', 'Status', 'Art', 'Name', 'E-Mail', 'Positionen', 'Summe', 'Erstattet', 'Währung', 'Quelle', 'Aufhänger', 'Test']];
        $money = static fn (int $cents): string => number_format($cents / 100, 2, ',', '');
        foreach ($this->orders($actor, $offerId)['orders'] as $order) {
            $rows[] = [$order['id'], $order['parentId'], $order['createdAt'], $order['status'], $order['kind'], $order['name'], $order['email'],
                implode(', ', array_column($order['items'], 'name')), $money($order['cents']), $money($order['refunded']), $order['currency'], $order['origin'], $order['hook'], $order['test'] ? 'ja' : 'nein'];
        }
        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            fputcsv($stream, array_map(static fn ($cell) => preg_match('/\A[=+\-@\t\r]/', (string) $cell) ? "'" . $cell : (string) $cell, $row), ';', '"', '');
        }
        rewind($stream);
        return "\xEF\xBB\xBF" . stream_get_contents($stream);
    }

    private function product(int $id): Product
    {
        return $this->manager->find(Product::class, $id) ?? throw new ApiException(404, 'product_not_found', 'Dieses Produkt gibt es nicht mehr.');
    }
}
