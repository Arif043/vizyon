<?php

declare(strict_types=1);

/** A small funnel whose sign-up page is uses the template "Landingpage" (/landing), with two hooks. Used by seed.php. */
return static function (Closure $request, Closure $offer, Closure $pdf, Closure $page): void {
    $id = $offer(['title' => 'Leitfaden Landingpage', 'description' => 'Wie eine Seite mit einem Ziel aufgebaut ist.'],
        $pdf('leitfaden-landingpage.pdf', 'Leitfaden Landingpage', ['1. Ein Ziel je Seite', '2. Eine Ueberschrift mit Nutzen', '3. Ein Formular']));
    $current = array_column($request('GET', '/api/v1/admin/funnels?days=30')['funnels'], null, 'id')[$id]
        ?? throw new RuntimeException('The funnel for the landing page is missing.');
    // A drawn cover, so the repository needs no binary file.
    $cover = sys_get_temp_dir() . '/leitfaden-titelbild.png'; $image = imagecreatetruecolor(960, 540);
    imagefill($image, 0, 0, imagecolorallocate($image, 232, 240, 254));
    imagefilledrectangle($image, 120, 120, 840, 180, imagecolorallocate($image, 36, 87, 166));
    foreach ([240, 300, 360] as $top) imagefilledrectangle($image, 120, $top, 640, $top + 24, imagecolorallocate($image, 140, 160, 190));
    imagepng($image, $cover);
    $nodes = [];
    foreach ($current['nodes'] as $node) {
        if ($node['type'] === 'optin') $node['settings'] = [...$node['settings'], 'hooks' => [
            [...$node['settings']['hooks'][0], 'name' => 'Ein Ziel'], ['name' => 'Zu viele Wege']]];
        $nodes[] = array_diff_key($node, ['fixed' => true]);
    }
    $saved = $request('POST', "/api/v1/admin/funnels/$id?days=30", ['version' => $current['version'], 'nodes' => $nodes, 'edges' => $current['edges']]);
    $hooks = array_column($saved['funnel']['nodes'], null, 'id')['optin']['settings']['hooks'];
    $page($id, 'optin', ['template' => 'landing', 'path' => '/landing',
        'values' => ['heading' => 'Eine Seite, ein Ziel', 'intro' => 'Der Leitfaden zeigt, wie eine Landingpage aufgebaut ist.', 'benefit_one' => 'Klarer Aufbau',
            'benefit_two' => 'Eine Seite zum Lesen', 'benefit_three' => 'Sofort anwendbar', 'button' => 'Leitfaden holen',
            'cover' => ['upload' => 'f0', 'alt' => 'Skizze einer Landingpage mit Überschrift und drei Textzeilen']],
        'variants' => [$hooks[1]['id'] => ['heading' => 'Besucher da, aber keine Anfragen?', 'button' => 'Woran liegt es?']]], ['f0' => $cover]);
    echo "Beispiel-Funnel mit eigener Vorlage: /landing.\n";
};
