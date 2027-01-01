<?php

declare(strict_types=1);

namespace Vizyon\Feature\Sale\Service;

use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Feature\Funnel\Service\FunnelKind;
use Vizyon\Feature\Sale\Model\SaleSettings;

/** Tells the funnel feature about sales funnels. */
final class SaleKind implements FunnelKind
{
    /** Receives the products and the view of a sale. */
    public function __construct(private Catalog $catalog, private SaleNumbers $numbers) {}

    public function key(): string { return 'sale'; }

    public function covers(Funnel $funnel): bool { return $funnel->isSale(); }

    public function defaults(): array { return SaleSettings::defaults(); }

    public function read(array $input, array &$errors): array { return SaleSettings::read($input, $this->catalog->ids(), $errors); }

    public function view(Funnel $funnel, array $loaded, array $sourceIds): array { return (array) $this->numbers->view($funnel); }
}
