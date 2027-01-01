<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{FunnelSetup, FunnelTarget};

/** Tells which source of a funnel a visitor came through, from the origin the website sends (ContactOrigin). */
final class FunnelSources
{
    /** Receives the entity manager. */
    public function __construct(private EntityManagerInterface $manager) {}

    /** Returns the id of the matching source, the id of the funnel that sent the visitor, or "" for every other way; a campaign link wins over the page with the form. */
    public function match(string $funnelId, array $origin): string
    {
        $sources = $this->manager->find(FunnelSetup::class, $funnelId)?->sources() ?? [];
        $path = rtrim((string) ($origin['entryPath'] ?? ''), '/') ?: '/';
        foreach (['link' => (string) ($origin['source'] ?? ''), 'page' => ($origin['entryPath'] ?? '') === '' ? '' : $path] as $kind => $value) {
            foreach ($sources as $source) if ($value !== '' && $source['kind'] === $kind && $source['target'] === $value) return $source['id'];
        }
        // Visitors sent on by another funnel count under its id.
        return FunnelTarget::from($origin['source'] ?? '');
    }
}
