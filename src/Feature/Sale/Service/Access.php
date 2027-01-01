<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadOffer;
use Vizyon\Feature\Download\Service\PublicDownloads;
use Vizyon\Feature\Funnel\Service\FunnelPages;
use Vizyon\Feature\Sale\Model\Order;
use Vizyon\Shared\Http\ApiException;

/** What the thank-you page gives a buyer: the bought lines, their files and the way to the next funnel. */
final class Access
{
    /** Receives persistence, order addresses, the stored files and the funnel pages. */
    public function __construct(private EntityManagerInterface $manager, private OrderTokens $tokens, private PublicDownloads $files, private FunnelPages $pages) {}

    /** The data of the thank-you page; only paid orders have access. */
    public function thanks(string $token): array
    {
        $root = $this->paid($token);
        $offer = $this->manager->find(DownloadOffer::class, $root->offerId());
        return ['title' => $root->offerTitle(), 'number' => $root->id(), 'test' => $root->test(), 'items' => $this->items($root),
            'text' => $offer?->sale()['thanksText'] ?? '', 'next' => $offer === null ? null : $this->pages->thanks($offer)];
    }

    /** Path, name and type of the file of the n-th line of the thank-you page. */
    public function file(string $token, int $index): array
    {
        $item = $this->items($this->paid($token))[$index] ?? null;
        $source = ($item['file'] ?? '') === '' ? null : $this->manager->find(DownloadOffer::class, $item['file']);
        if ($source === null || $source->file()->storageName === '') throw new ApiException(404, 'download_file_missing', 'Diese Datei ist gerade nicht verfügbar. Bitte melde dich bei uns.');
        return $this->files->file($source->file());
    }

    /** All paid lines of the order and its upsell and downsell. */
    private function items(Order $root): array
    {
        $orders = [$root, ...$this->manager->getRepository(Order::class)->findBy(['parentId' => $root->id(), 'status' => 'paid'], ['id' => 'ASC'])];
        return array_merge(...array_map(static fn (Order $order) => $order->items(), $orders));
    }

    private function paid(string $token): Order
    {
        $order = $this->tokens->order($token);
        if (!$order->paid()) throw new ApiException(404, 'order_not_paid', 'Für diese Bestellung gibt es keinen Zugang.');
        return $order;
    }
}
