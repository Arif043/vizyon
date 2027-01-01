<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Vizyon\Feature\Funnel\Model\Funnel;

/**
 * A kind of funnel with steps of its own, such as an application or a sale. The feature that owns the kind implements
 * this and registers it with the container tag "funnel.kind", so the funnel feature never depends on it.
 */
interface FunnelKind
{
    /** The key of the settings in the diagram and on the funnel: "application" or "sale". */
    public function key(): string;

    /** True when the funnel is of this kind. */
    public function covers(Funnel $funnel): bool;

    /** The settings of a new funnel of this kind. */
    public function defaults(): array;

    /** Validates what the dashboard sends and returns the stored form; problems are noted in `$errors`. */
    public function read(array $input, array &$errors): array;

    /** Settings and numbers for the funnel view. */
    public function view(Funnel $funnel, array $loaded, array $sourceIds): array;
}
