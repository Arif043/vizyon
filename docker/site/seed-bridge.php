<?php

declare(strict_types=1);

/** Gives the second hook of a funnel a bridge page; returns the id of that hook. Used by seed.php. */
return static function (Closure $request, string $funnelId, string $bridge): string {
    foreach ($request('GET', '/api/v1/admin/funnels?days=30')['funnels'] as $funnel) {
        if ($funnel['id'] !== $funnelId) continue;
        $hookId = '';
        foreach ($funnel['nodes'] as &$node) {
            if ($node['type'] !== 'optin') continue;
            $node['settings']['hooks'][1]['bridge'] = $bridge;
            $hookId = $node['settings']['hooks'][1]['id'];
        }
        unset($node);
        $request('POST', "/api/v1/admin/funnels/$funnelId?days=30", ['version' => $funnel['version'], 'nodes' => $funnel['nodes'], 'edges' => $funnel['edges']]);
        echo "Brückenseite für den kalten Aufhänger: ein Beitrag im Ratgeber.\n";
        return $hookId;
    }
    throw new RuntimeException('The funnel for the bridge page is missing.');
};
