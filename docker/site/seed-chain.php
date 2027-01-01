<?php

declare(strict_types=1);

/**
 * Chains the sample funnels: a second step on the value ladder, "Danach" and a button to another funnel.
 * Returns a function ($request, $first, $second) with the ids of the offers.
 */
return static function (Closure $request, string $first, string $second): void {
    $save = static function (string $id, array $plan) use ($request): void {
        foreach ($request('GET', '/api/v1/admin/funnels?days=30')['funnels'] as $funnel) {
            if ($funnel['id'] !== $id) continue;
            $request('POST', "/api/v1/admin/funnels/$id?days=30", ['version' => $funnel['version'], 'nodes' => $funnel['nodes'], 'edges' => $funnel['edges'], ...$plan]);
        }
    };
    $save($first, ['after' => ['kind' => 'funnel', 'funnel' => $second]]);
    $save($second, ['ladder' => ['stage' => 'entry', 'price' => 49], 'after' => ['kind' => 'broadcast', 'tag' => 'Newsletter']]);
    echo "Funnels verkettet: Wertleiter mit zwei Stufen und Anschluss nach dem Follow-up.\n";
};
