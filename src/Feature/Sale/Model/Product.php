<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Model;

use Doctrine\ORM\Mapping as ORM;

/** Something that can be bought: name, price in cents (tax included as the tax note says) and optionally a file. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_products')]
final class Product
{
    public const CURRENCY = 'EUR';

    #[ORM\Id, ORM\GeneratedValue, ORM\Column(type: 'integer')]
    private ?int $id = null;
    #[ORM\Column(length: 120)]
    private string $name = '';
    #[ORM\Column(type: 'text')]
    private string $description = '';
    #[ORM\Column(type: 'integer')]
    private int $cents = 0;
    #[ORM\Column(length: 3)]
    private string $currency = self::CURRENCY;
    #[ORM\Column(length: 160)]
    private string $taxNote = '';
    /** Id of the funnel whose file buyers get, or ''. */
    #[ORM\Column(length: 32, options: ['default' => ''])]
    private string $fileFunnel = '';

    /** Applies values validated by ProductInput. */
    public function update(array $values): void
    {
        foreach (['name', 'description', 'cents', 'taxNote', 'fileFunnel'] as $key) $this->$key = $values[$key];
    }

    public function id(): ?int { return $this->id; }
    public function cents(): int { return $this->cents; }
    public function name(): string { return $this->name; }

    public function view(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'description' => $this->description, 'cents' => $this->cents,
            'currency' => $this->currency, 'taxNote' => $this->taxNote, 'fileFunnel' => $this->fileFunnel];
    }

    /** The line of an order for this product; `$kind` is main, bump, upsell or downsell. */
    public function line(string $kind): array
    {
        return ['productId' => $this->id, 'name' => $this->name, 'cents' => $this->cents, 'kind' => $kind, 'file' => $this->fileFunnel, 'taxNote' => $this->taxNote];
    }
}
