<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use Doctrine\ORM\Mapping as ORM;

/** The fourth kind of funnel: a sales funnel has no file and stores its products and page texts here. */
trait DownloadOfferSale
{
    /** Settings of the sale (SaleSettings); null for every other kind. Set once at creation. */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $sale = null;

    /** True for a sales funnel. */
    public function isSale(): bool { return $this->sale !== null; }

    /** Returns the settings of the sale, or null. */
    public function sale(): ?array { return $this->sale; }
}
