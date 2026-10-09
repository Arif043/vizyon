<?php

declare(strict_types=1);

namespace Vizyon\Feature\Localization\Service;

use Vizyon\Feature\Localization\Model\RoutingSnapshot;
use Vizyon\Shared\Http\ApiException;
use Closure;
use InvalidArgumentException;
use RuntimeException;

/** Coordinates local routing publication with CMS settings commits. */
final class RoutingPublicationService
{
    /** Receives filesystem persistence and a lazy project-local page definition provider. */
    public function __construct(private RoutingSnapshotStore $store, private Closure $pages) {}

    /** Stages first, commits settings second, and publishes last under one writer lock. */
    public function save(array $presentation, Closure $commit): mixed
    {
        return $this->run(fn () => $presentation, $commit);
    }

    /** Rebuilds after deployment/config changes; reads current settings only after locking. */
    public function rebuild(Closure $presentation): void
    {
        $this->run($presentation, static fn () => null);
    }

    private function run(Closure $presentation, Closure $commit): mixed
    {
        $committed = false;
        try {
            return $this->store->locked(function () use ($presentation, $commit, &$committed): mixed {
                $temporary = $this->store->prepare(RoutingSnapshot::fromSettings($presentation(), ($this->pages)()));
                return $this->activateAfterCommit($temporary, $commit, $committed);
            });
        } catch (InvalidArgumentException|RuntimeException $error) {
            if ($error instanceof ApiException) throw $error;
            throw new ApiException(503, 'routing_publication_failed', $committed
                ? 'Die Einstellungen wurden gespeichert, aber das Website-Routing konnte nicht veröffentlicht werden. Der bisherige Stand bleibt aktiv. Bitte erneut versuchen.'
                : 'Das Website-Routing konnte nicht vorbereitet werden. Es wurden keine Einstellungen geändert. Bitte Schreibrechte und Seitenkonfiguration prüfen und erneut versuchen.');
        }
    }

    private function activateAfterCommit(?string $temporary, Closure $commit, bool &$committed): mixed
    {
        try {
            $result = $commit();
            $committed = true;
            $this->store->activate($temporary);
            return $result;
        } finally { $this->store->discard($temporary); }
    }
}
