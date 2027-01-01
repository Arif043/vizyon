<?php

declare(strict_types=1);

// The sales part of seed.php: "Website-Audit" as a small entry offer with order bump, upsell and downsell.

/** @param Closure $request the API client of seed.php; `$file` is the download buyers of the audit get */
return static function (Closure $request, string $file, Closure $page): void {
    $product = static fn (string $name, string $price, string $description, string $fileFunnel = ''): int => $request('POST', '/api/v1/admin/sales/products',
        ['name' => $name, 'price' => $price, 'description' => $description, 'taxNote' => 'inkl. 19 % MwSt.', 'fileFunnel' => $fileFunnel])['product']['id'];
    $audit = $product('Website-Audit', '49', 'Wir prüfen deine Website und schicken dir die fünf wichtigsten Punkte. Die Checkliste bekommst du sofort.', $file);
    $bump = $product('Audit deiner Angebotsseite', '19', 'Zusätzlich sehen wir uns die eine Seite an, die verkaufen soll.');
    $upsell = $product('Umsetzungs-Sprint', '390', 'Wir setzen die drei wichtigsten Punkte in einer Woche um.');
    $downsell = $product('Video-Durchgang', '99', '30 Minuten Video mit allen Punkten zum Selbermachen.');
    $request('POST', '/api/v1/admin/funnels/settings', ['version' => 0, 'locale' => 'de-DE', 'sale' => true, 'published' => true, 'requiresEmail' => true,
        'title' => 'Website-Audit', 'description' => 'In drei Werktagen weißt du, was deine Website Anfragen kostet.',
        'consentText' => 'Wir verwenden deine Angaben, um deine Bestellung abzuwickeln.',
        'newsletterText' => 'Ja, schickt mir Tipps zu meiner Website per E-Mail. Abmelden geht jederzeit.']);
    $current = null;
    foreach ($request('GET', '/api/v1/admin/funnels?days=30')['funnels'] as $row) if ($row['name'] === 'Website-Audit') $current = $row;
    if ($current === null) throw new RuntimeException('The sales funnel is missing.');
    $sale = [...array_diff_key($current['sale'], ['products' => 1, 'files' => 1, 'payment' => 1]),
        'product' => $audit, 'bumpProduct' => $bump, 'upsellProduct' => $upsell, 'downsellProduct' => $downsell,
        'bumpText' => 'Für die Seite, auf der Besucher sich entscheiden.', 'privacyUrl' => '/datenschutz'];
    $request('POST', "/api/v1/admin/funnels/{$current['id']}?days=30", ['version' => $current['version'], 'nodes' => array_map(static fn (array $node): array => array_diff_key($node, ['fixed' => true]), $current['nodes']),
        'edges' => $current['edges'], 'sale' => $sale]);
    $page($current['id'], 'sales', ['path' => '/audit', 'values' => ['heading' => 'Warum meldet sich niemand über deine Website?',
        'text' => "Meist fehlt ein klares Angebot oder der nächste Schritt.\n\nIm Website-Audit bekommst du die fünf Punkte, die zuerst zählen, mit Begründung und Reihenfolge."]]);
    $page($current['id'], 'upsell', ['values' => ['heading' => 'Sollen wir es gleich für dich umsetzen?', 'text' => 'Du sparst dir die Einarbeitung: Wir machen die drei wichtigsten Punkte.']]);
    $page($current['id'], 'downsell', ['values' => ['heading' => 'Lieber selbst umsetzen?', 'text' => 'Dann zeigen wir dir im Video, wie es geht.']]);
    echo "Verkaufs-Funnel \"Website-Audit\" mit Verkaufsseite /audit.\n";
};
