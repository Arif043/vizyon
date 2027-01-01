<?php

declare(strict_types=1);

namespace Vizyon\Feature\Application\Service;

use Vizyon\Feature\Application\Model\ApplicationSettings;
use Vizyon\Feature\Funnel\Model\Funnel;
use Vizyon\Feature\Funnel\Service\FunnelKind;

/** Tells the funnel feature about application funnels. */
final class ApplicationKind implements FunnelKind
{
    /** Receives the numbers of the application step. */
    public function __construct(private ApplicationStats $stats) {}

    public function key(): string { return 'application'; }

    public function covers(Funnel $funnel): bool { return $funnel->isApplication(); }

    public function defaults(): array { return ApplicationSettings::defaults(); }

    public function read(array $input, array &$errors): array { return ApplicationSettings::read($input, $errors); }

    public function view(Funnel $funnel, array $loaded, array $sourceIds): array { return $this->stats->view($funnel, $loaded, $sourceIds); }
}
