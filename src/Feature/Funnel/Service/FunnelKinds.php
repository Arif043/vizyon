<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use LogicException;
use Vizyon\Feature\Funnel\Model\Funnel;

/** The registered kinds of funnels (FunnelKind). */
final class FunnelKinds
{
    /** @param list<FunnelKind> $kinds */
    public function __construct(private array $kinds) {}

    /** Settings a new funnel of the kind starts with. */
    public function defaults(string $key): array
    {
        foreach ($this->kinds as $kind) if ($kind->key() === $key) return $kind->defaults();
        throw new LogicException("No funnel kind \"$key\" is registered.");
    }

    /** @return array<string, array> the settings sent for the funnel's kind, by key */
    public function read(Funnel $funnel, mixed $input, array &$errors): array
    {
        $values = [];
        foreach ($this->kinds as $kind) {
            $sent = is_array($input) ? ($input[$kind->key()] ?? null) : null;
            if ($kind->covers($funnel) && is_array($sent)) $values[$kind->key()] = $kind->read($sent, $errors);
        }
        return $values;
    }

    /** @return array{application: ?array, sale: ?array} what the funnel view shows; null for other kinds */
    public function view(Funnel $funnel, array $loaded, array $sourceIds): array
    {
        $views = ['application' => null, 'sale' => null];
        foreach ($this->kinds as $kind) if ($kind->covers($funnel)) $views[$kind->key()] = $kind->view($funnel, $loaded, $sourceIds);
        return $views;
    }
}
