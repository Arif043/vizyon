<?php

declare(strict_types=1);

/** A small funnel whose sign-up page is the funnel template "Landingpage" (/landing) with two hooks. Used by seed.php. */
return static function (Closure $request, Closure $offer, Closure $pdf): void {
    $id = $offer(['title' => 'Leitfaden Landingpage', 'description' => 'Wie eine Seite mit einem Ziel aufgebaut ist.'],
        $pdf('leitfaden-landingpage.pdf', 'Leitfaden Landingpage', ['1. Ein Ziel je Seite', '2. Eine Ueberschrift mit Nutzen', '3. Ein Formular']));
    $current = array_column($request('GET', '/api/v1/admin/funnels?days=30')['funnels'], null, 'id')[$id]
        ?? throw new RuntimeException('The funnel for the landing page is missing.');
    $hook = static fn (string $name, string $heading, string $intro, array $values): array => [
        'name' => $name, 'heading' => $heading, 'intro' => $intro, 'content' => ['landing' => $values]];
    // A drawn cover, so the repository needs no binary file.
    $cover = sys_get_temp_dir() . '/leitfaden-titelbild.png'; $image = imagecreatetruecolor(960, 540);
    imagefill($image, 0, 0, imagecolorallocate($image, 232, 240, 254));
    imagefilledrectangle($image, 120, 120, 840, 180, imagecolorallocate($image, 36, 87, 166));
    foreach ([240, 300, 360] as $top) imagefilledrectangle($image, 120, $top, 640, $top + 24, imagecolorallocate($image, 140, 160, 190));
    imagepng($image, $cover);
    $nodes = [];
    foreach ($current['nodes'] as $node) {
        if ($node['type'] === 'optin') {
            $node['settings'] = [...$node['settings'], 'page' => 'landing', 'hooks' => [
                [...$node['settings']['hooks'][0], ...$hook('Ein Ziel', 'Eine Seite, ein Ziel', 'Der Leitfaden zeigt, wie eine Landingpage aufgebaut ist.',
                    ['benefit_one' => 'Klarer Aufbau', 'benefit_two' => 'Eine Seite zum Lesen', 'benefit_three' => 'Sofort anwendbar', 'button' => 'Leitfaden holen', 'cover' => ['upload' => 'f0', 'alt' => 'Skizze einer Landingpage mit Überschrift und drei Textzeilen']])],
                $hook('Zu viele Wege', 'Besucher da, aber keine Anfragen?', '', ['button' => 'Woran liegt es?']),
            ]];
        }
        $nodes[] = array_diff_key($node, ['fixed' => true]);
    }
    $request('POST', "/api/v1/admin/funnels/$id?days=30", ['version' => $current['version'], 'nodes' => $nodes, 'edges' => $current['edges']], ['f0' => $cover]);
    echo "Beispiel-Funnel mit Funnel-Vorlage: /landing.\n";
};
