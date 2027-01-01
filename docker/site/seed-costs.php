<?php

declare(strict_types=1);

/** Records advertising costs and the value of a customer for one funnel. Used by seed.php. */
return static function (Closure $request, string $funnelId): void {
    foreach ($request('GET', '/api/v1/admin/funnels?days=30')['funnels'] as $funnel) {
        if ($funnel['id'] !== $funnelId) continue;
        $source = '';
        foreach ($funnel['nodes'] as $node) if (($node['settings']['target'] ?? '') === 'linkedin') $source = $node['id'];
        $day = static fn (int $back): string => gmdate('Y-m-d', time() - $back * 86400);
        $request('POST', "/api/v1/admin/funnels/$funnelId/economics?days=30", ['revision' => $funnel['economics']['revision'], 'basis' => 'booking', 'value' => 2500, 'rate' => 25,
            'costs' => [['source' => $source, 'hook' => '', 'amount' => 180, 'from' => $day(29), 'to' => $day(0), 'note' => 'Beworbene Beiträge']]]);
        echo "Kosten und Auftragswert für die Checkliste.\n";
        return;
    }
    throw new RuntimeException('The funnel for the costs is missing.');
};
