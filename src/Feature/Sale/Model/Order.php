<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/**
 * One payment of a sales funnel: the order of the form, or an accepted upsell or downsell that belongs to it
 * (`parentId`). Only a verified event of the payment gateway makes it paid.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_orders')]
#[ORM\Index(name: 'cms_order_funnel', columns: ['funnelId', 'createdAt'])]
#[ORM\Index(name: 'cms_order_reference', columns: ['reference'])]
#[ORM\Index(name: 'cms_order_payment', columns: ['paymentId'])]
#[ORM\Index(name: 'cms_order_parent', columns: ['parentId'])]
#[ORM\UniqueConstraint(name: 'cms_order_seed', columns: ['seed'])]
final class Order
{
    use OrderViews;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 32)]
    private string $funnelId;
    #[ORM\Column(length: 120)]
    private string $funnelTitle;
    #[ORM\Column(length: 12)]
    private string $locale;
    #[ORM\Column(length: 254)]
    private string $email;
    #[ORM\Column(length: 100)]
    private string $name;
    #[ORM\Column(length: 8)]
    private string $kind;
    #[ORM\Column(type: 'integer', nullable: true)]
    private ?int $parentId;
    #[ORM\Column(type: 'json')]
    private array $items;
    #[ORM\Column(type: 'integer')]
    private int $cents;
    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $refunded = 0;
    #[ORM\Column(length: 3)]
    private string $currency;
    #[ORM\Column(length: 8, options: ['default' => 'open'])]
    private string $status = 'open';
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $originKey;
    #[ORM\Column(length: 8, options: ['default' => ''])]
    private string $hook;
    #[ORM\Column(length: 100, options: ['default' => ''])]
    private string $reference = '';
    #[ORM\Column(length: 100, options: ['default' => ''])]
    private string $paymentId = '';
    #[ORM\Column(length: 32)]
    private string $seed;
    /** Newsletter consent, the texts the buyer agreed to, and whether no real money moved. */
    #[ORM\Column(type: 'json')]
    private array $consent;
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $test;
    /** True once the buyer declined the upsell; only then the downsell is offered. */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $upsellDeclined = false;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    /** @param array $data funnelId, funnelTitle, locale, email, name, kind, parentId, items, currency, originKey, hook, consent, test */
    public function __construct(array $data, DateTimeImmutable $now)
    {
        foreach (['funnelId', 'funnelTitle', 'locale', 'email', 'name', 'kind', 'parentId', 'items', 'currency', 'originKey', 'hook', 'consent', 'test'] as $key) $this->$key = $data[$key];
        $this->cents = array_sum(array_column($this->items, 'cents'));
        $this->seed = bin2hex(random_bytes(16)); $this->createdAt = $now;
    }

    /** Notes the checkout that collects this order. */
    public function awaits(string $reference): void { $this->reference = $reference; }

    /** Marks an open order paid; false when it was settled before. */
    public function pay(string $paymentId, DateTimeImmutable $now): bool
    {
        if ($this->status !== 'open') return false;
        $this->status = 'paid'; $this->paymentId = $paymentId; $this->paidAt = $now;
        return true;
    }

    /** Notes the refunded total the provider reports; a full refund changes the status. */
    public function refund(int $cents): void
    {
        $this->refunded = min($this->cents, max($this->refunded, $cents));
        if ($this->refunded >= $this->cents) $this->status = 'refunded';
    }

    public function declineUpsell(): void { $this->upsellDeclined = true; }
}
