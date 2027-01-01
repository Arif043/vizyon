<?php

declare(strict_types=1);

// The newsletter part of seed.php: a sign-up without a file with its own page /newsletter and its funnel.

/** @param Closure $request the API client of seed.php; @param Closure $funnel its diagram builder */
return static function (Closure $request, Closure $funnel, Closure $page): void {
    $request('POST', '/api/v1/admin/funnels/settings', ['version' => 0, 'locale' => 'de-DE', 'newsletterOnly' => true, 'requiresEmail' => true, 'published' => true,
        'title' => 'Klarwerk Newsletter', 'description' => 'Alle zwei Wochen eine Idee, wie deine Website mehr Anfragen bringt.',
        'consentText' => 'Wir nutzen deine E-Mail-Adresse, um dir den Newsletter zu senden.',
        'newsletterText' => 'Ja, ich melde mich zum Newsletter an. Abmelden geht jederzeit.']);
    $id = null;
    foreach ($request('GET', '/api/v1/admin/funnels/settings')['funnels'] as $row) if ($row['newsletterOnly']) $id = $row['id'];
    $page($id ?? throw new RuntimeException('The newsletter sign-up is missing.'), 'optin', ['path' => '/newsletter', 'seoTitle' => 'Newsletter · Klarwerk', 'seoDescription' => 'Der Klarwerk Newsletter.',
        'values' => ['eyebrow' => 'Newsletter', 'heading' => 'Ideen für mehr Anfragen', 'intro' => 'Kurz, konkret und jederzeit abbestellbar.', 'facts' => 'Alle zwei Wochen']]);
    $funnel($id ?? throw new RuntimeException('The newsletter sign-up is missing.'), [['LinkedIn', 'link', 'linkedin']],
        ['heading' => 'Schön, dass du dabei bist', 'text' => 'Wenn du magst, sehen wir uns deine Website gemeinsam an.', 'label' => 'Erstgespräch buchen'],
        [[0, 'Willkommen', "Hallo,\n\nschön, dass du bei „{title}“ dabei bist. Die erste Idee: ein Angebot je Seite.\n\nViele Grüße\nKlarwerk"]],
        ['heading' => 'Noch zwei Minuten?', 'text' => 'Sieh dir solange unsere Checkliste zum Website-Start an.', 'label' => 'Zur Checkliste', 'url' => '/checkliste']);
    echo "Newsletter-Anmeldung ohne Datei mit eigener Seite: /newsletter.\n";
};
